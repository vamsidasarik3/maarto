<?php

namespace App\Models;

use App\Support\DatabaseRetry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class WalletTransaction extends Model
{
    protected $fillable = [
        'user_id',
        'order_id',
        'type',
        'category',
        'amount',
        'description',
        'reference',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Atomically insert a wallet ledger entry with a required non-empty reference.
     * Uses a nested transaction (SAVEPOINT) so a concurrent unique-constraint collision
     * on (reference, type, category) rolls back only this INSERT and returns the
     * winning record after verifying that critical financial attributes match.
     */
    public static function createIdempotent(
        string $reference,
        string $type,
        string $category,
        array $attributes
    ): self {
        $ref = trim($reference);
        if ($ref === '') {
            throw new InvalidArgumentException('Wallet transaction reference must be non-empty for idempotent financial operations.');
        }

        return DatabaseRetry::runTopLevel(function () use ($ref, $type, $category, $attributes) {
            $existing = self::query()
                ->where('reference', $ref)
                ->where('type', $type)
                ->where('category', $category)
                ->first();

            if ($existing) {
                self::assertFinancialAttributesMatch($existing, $attributes, $ref, $type, $category);

                return $existing;
            }

            try {
                return DB::transaction(function () use ($ref, $type, $category, $attributes) {
                    return self::query()->create(array_merge($attributes, [
                        'reference' => $ref,
                        'type' => $type,
                        'category' => $category,
                    ]));
                });
            } catch (UniqueConstraintViolationException) {
                $winner = self::query()
                    ->where('reference', $ref)
                    ->where('type', $type)
                    ->where('category', $category)
                    ->lockForUpdate()
                    ->firstOrFail();

                self::assertFinancialAttributesMatch($winner, $attributes, $ref, $type, $category);

                return $winner;
            }
        });
    }

    private static function assertFinancialAttributesMatch(
        self $existing,
        array $attributes,
        string $ref,
        string $type,
        string $category
    ): void {
        if (array_key_exists('user_id', $attributes) && (int) $existing->user_id !== (int) $attributes['user_id']) {
            throw new RuntimeException("Wallet transaction idempotency conflict for ({$ref}, {$type}, {$category}): user_id mismatch.");
        }

        if (array_key_exists('amount', $attributes)) {
            $existingPaise = (int) round(((float) $existing->amount) * 100);
            $requestedPaise = (int) round(((float) $attributes['amount']) * 100);
            if ($existingPaise !== $requestedPaise) {
                throw new RuntimeException("Wallet transaction idempotency conflict for ({$ref}, {$type}, {$category}): amount mismatch.");
            }
        }

        if (array_key_exists('order_id', $attributes) && $attributes['order_id'] !== null && (int) $existing->order_id !== (int) $attributes['order_id']) {
            throw new RuntimeException("Wallet transaction idempotency conflict for ({$ref}, {$type}, {$category}): order_id mismatch.");
        }
    }
}
