<?php

namespace Tests\Unit;

use App\Support\DatabaseRetry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class DatabaseRetryTest extends TestCase
{
    private function makeDeadlockException(string $sqlState = '40001', int $driverCode = 1213): QueryException
    {
        $pdo = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock', 0);
        $pdo->errorInfo = [$sqlState, $driverCode, 'Deadlock found when trying to get lock; try restarting transaction'];

        return new QueryException('mysql', 'insert into test', [], $pdo);
    }

    private function makeNonDeadlockException(): QueryException
    {
        $pdo = new PDOException('SQLSTATE[42S22]: Column not found', 0);
        $pdo->errorInfo = ['42S22', 1054, 'Unknown column'];

        return new QueryException('mysql', 'select missing from test', [], $pdo);
    }

    public function test_deadlock_detection_matches_sqlstate_40001_and_mysql_1213_only(): void
    {
        $this->assertTrue(DatabaseRetry::isDeadlock($this->makeDeadlockException('40001', 1213)));
        $this->assertTrue(DatabaseRetry::isDeadlock($this->makeDeadlockException('40001', 0)));
        $this->assertTrue(DatabaseRetry::isDeadlock($this->makeDeadlockException('HY000', 1213)));
        $this->assertFalse(DatabaseRetry::isDeadlock($this->makeNonDeadlockException()));
        $this->assertFalse(DatabaseRetry::isDeadlock(new RuntimeException('unrelated')));
    }

    public function test_top_level_transaction_retries_transient_deadlock_and_stops_at_max_attempts(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        $attempts = 0;
        $result = DatabaseRetry::transaction(function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                throw $this->makeDeadlockException();
            }

            return 'recovered';
        }, maxAttempts: 3, baseDelayMs: 0);

        $this->assertSame('recovered', $result);
        $this->assertSame(2, $attempts);

        // Exhaustion throws after exact maxAttempts (3)
        $exhaustAttempts = 0;
        try {
            DatabaseRetry::transaction(function () use (&$exhaustAttempts) {
                $exhaustAttempts++;
                throw $this->makeDeadlockException();
            }, maxAttempts: 3, baseDelayMs: 0);
            $this->fail('Expected QueryException after retry exhaustion.');
        } catch (QueryException $e) {
            $this->assertTrue(DatabaseRetry::isDeadlock($e));
        }

        $this->assertSame(3, $exhaustAttempts);
    }

    public function test_does_not_retry_validation_or_unrelated_database_errors(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        $valAttempts = 0;
        try {
            DatabaseRetry::transaction(function () use (&$valAttempts) {
                $valAttempts++;
                throw ValidationException::withMessages(['code' => 'Invalid']);
            }, maxAttempts: 3, baseDelayMs: 0);
            $this->fail('Expected ValidationException');
        } catch (ValidationException) {
            $this->assertSame(1, $valAttempts);
        }

        $dbAttempts = 0;
        try {
            DatabaseRetry::transaction(function () use (&$dbAttempts) {
                $dbAttempts++;
                throw $this->makeNonDeadlockException();
            }, maxAttempts: 3, baseDelayMs: 0);
            $this->fail('Expected QueryException');
        } catch (QueryException) {
            $this->assertSame(1, $dbAttempts);
        }
    }

    public function test_run_top_level_rethrows_when_inside_outer_transaction(): void
    {
        $attempts = 0;
        try {
            DB::transaction(function () use (&$attempts) {
                DatabaseRetry::runTopLevel(function () use (&$attempts) {
                    $attempts++;
                    throw $this->makeDeadlockException();
                }, maxAttempts: 3, baseDelayMs: 0);
            });
            $this->fail('Expected deadlock to rethrow inside outer transaction.');
        } catch (QueryException $e) {
            $this->assertTrue(DatabaseRetry::isDeadlock($e));
        }

        $this->assertSame(1, $attempts);
    }
}
