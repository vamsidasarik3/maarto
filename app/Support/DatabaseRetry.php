<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

/**
 * Bounded retry helper for MySQL InnoDB deadlocks / serialization failures
 * (SQLSTATE 40001 / MySQL driver error code 1213).
 *
 * Never retries validation errors, unique-constraint collisions (handled via SAVEPOINTs),
 * or unrelated database exceptions. When already inside an outer transaction
 * (DB::transactionLevel() > 0), deadlocks are rethrown immediately so the outer
 * transaction boundary can retry atomically.
 */
final class DatabaseRetry
{
    public const MAX_ATTEMPTS = 3;

    public const BASE_DELAY_MS = 20;

    public static function isDeadlock(Throwable $e): bool
    {
        $sqlState = null;
        $driverCode = null;

        if ($e instanceof QueryException) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : null;
        } elseif ($e instanceof PDOException) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : null;
        }

        if ($sqlState === '40001' || $driverCode === 1213) {
            return true;
        }

        $previous = $e->getPrevious();
        if ($previous instanceof Throwable && $previous !== $e) {
            return self::isDeadlock($previous);
        }

        return false;
    }

    /**
     * Execute a database transaction with bounded deadlock retry.
     *
     * @template TReturn
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transaction(
        Closure $callback,
        int $maxAttempts = self::MAX_ATTEMPTS,
        int $baseDelayMs = self::BASE_DELAY_MS
    ): mixed {
        $maxAttempts = max(1, $maxAttempts);

        // Inside an outer transaction, a MySQL deadlock aborts the entire outer transaction
        // (not just the savepoint). Rethrow immediately so the outer retry wrapper owns recovery.
        if (DB::transactionLevel() > 0) {
            return DB::transaction($callback);
        }

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (Throwable $e) {
                if (! self::isDeadlock($e) || $attempt >= $maxAttempts) {
                    throw $e;
                }

                if ($baseDelayMs > 0) {
                    $delayMs = $baseDelayMs * $attempt;
                    usleep($delayMs * 1000);
                }
            }
        }

        throw new \LogicException('DatabaseRetry::transaction exited unexpectedly.');
    }

    /**
     * Run a callback that manages its own inner savepoint transaction(s), retrying
     * on transient deadlocks only when no outer transaction is active.
     *
     * @template TReturn
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function runTopLevel(
        Closure $callback,
        int $maxAttempts = self::MAX_ATTEMPTS,
        int $baseDelayMs = self::BASE_DELAY_MS
    ): mixed {
        $maxAttempts = max(1, $maxAttempts);

        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                return $callback();
            } catch (Throwable $e) {
                if (! self::isDeadlock($e) || $attempt >= $maxAttempts) {
                    throw $e;
                }

                if ($baseDelayMs > 0) {
                    $delayMs = $baseDelayMs * $attempt;
                    usleep($delayMs * 1000);
                }
            }
        }

        throw new \LogicException('DatabaseRetry::runTopLevel exited unexpectedly.');
    }
}
