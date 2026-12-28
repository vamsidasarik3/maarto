<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Referral;
use App\Models\ReferralCommission;
use App\Models\ReferralCommissionRule;
use App\Models\ReferralRelationship;
use App\Models\ReferralSetting;
use App\Models\ReferralTree;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\DatabaseRetry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ReferralService
{
    public const SESSION_KEY = 'maarto_referral_code';

    public function captureReferralCode(Request $request, ?string $rawCode = null): ?string
    {
        $code = strtoupper(trim((string) ($rawCode ?? $request->query('ref', ''))));
        if ($code !== '' && preg_match('/^[A-Z0-9]{4,24}$/', $code)) {
            $request->session()->put(self::SESSION_KEY, $code);

            return $code;
        }

        return $request->session()->get(self::SESSION_KEY);
    }

    public function clearCapturedCode(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    public function generateUniqueCodeForUser(User $user): string
    {
        if (! empty($user->referral_code)) {
            return $user->referral_code;
        }

        $prefix = 'MAARTO';
        if (Schema::hasTable('referral_settings')) {
            $configured = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ReferralSetting::current()->referral_code_prefix));
            if ($configured !== '') {
                $prefix = substr($configured, 0, 8);
            }
        }

        do {
            $code = $prefix . strtoupper(Str::random(5));
        } while (User::withTrashed()->where('referral_code', $code)->exists());

        $user->forceFill(['referral_code' => $code])->saveQuietly();

        return $code;
    }

    public function resolveValidReferrer(?string $code, ?User $candidateUser = null): ?User
    {
        $normalized = strtoupper(trim((string) $code));
        if ($normalized === '') {
            return null;
        }

        if (Schema::hasTable('referral_settings') && ! ReferralSetting::current()->is_enabled) {
            return null;
        }

        if ($candidateUser && ($candidateUser->referred_by !== null || ReferralRelationship::where('referred_user_id', $candidateUser->id)->exists())) {
            return null;
        }

        $referrer = User::query()
            ->where('referral_code', $normalized)
            ->where('status', 'active')
            ->first();

        if (! $referrer) {
            return null;
        }

        if ($candidateUser && $referrer->id === $candidateUser->id) {
            return null;
        }

        return $referrer;
    }

    /**
     * Permanently attribute a newly registered user to a referrer, populate closure tree,
     * and process multi-level registration commissions atomically.
     */
    public function attributeAndProcessRegistration(User $newUser, ?string $rawCode): array
    {
        if (! Schema::hasTable('referral_settings') || ! Schema::hasTable('referral_relationships')) {
            return ['attributed' => false, 'commissions_created' => 0];
        }

        $settings = ReferralSetting::current();
        if (! $settings->is_enabled) {
            return ['attributed' => false, 'commissions_created' => 0];
        }

        return DB::transaction(function () use ($newUser, $rawCode, $settings) {
            /** @var User $lockedUser */
            $lockedUser = User::query()->where('id', $newUser->id)->lockForUpdate()->firstOrFail();

            $referrer = $this->resolveValidReferrer($rawCode, $lockedUser);
            if (! $referrer) {
                return ['attributed' => false, 'commissions_created' => 0];
            }

            $now = now();
            $lockedUser->forceFill([
                'referred_by' => $referrer->id,
                'referral_registered_at' => $lockedUser->referral_registered_at ?? $now,
            ])->saveQuietly();

            $relationship = ReferralRelationship::query()->firstOrCreate(
                ['referred_user_id' => $lockedUser->id],
                [
                    'referrer_user_id' => $referrer->id,
                    'level' => 1,
                    'created_at' => $now,
                ]
            );

            // Populate closure table: direct parent (depth 1) + all existing ancestors of referrer
            ReferralTree::query()->firstOrCreate(
                ['ancestor_id' => $referrer->id, 'descendant_id' => $lockedUser->id],
                ['depth' => 1, 'created_at' => $now]
            );

            $ancestors = ReferralTree::query()
                ->where('descendant_id', $referrer->id)
                ->where('depth', '<', max(10, $settings->maximum_levels))
                ->get();

            foreach ($ancestors as $ancestorRow) {
                if ((int) $ancestorRow->ancestor_id === (int) $lockedUser->id) {
                    continue;
                }
                ReferralTree::query()->firstOrCreate(
                    ['ancestor_id' => $ancestorRow->ancestor_id, 'descendant_id' => $lockedUser->id],
                    ['depth' => (int) $ancestorRow->depth + 1, 'created_at' => $now]
                );
            }

            // Compatibility record in legacy `referrals` table for checkout referral benefit
            $level1Rule = ReferralCommissionRule::query()->where('level', 1)->where('is_active', true)->first();
            $l1Amount = ($level1Rule && $level1Rule->commission_type === 'fixed') ? (float) $level1Rule->commission_value : 100.00;

            Referral::query()->firstOrCreate(
                ['referred_id' => $lockedUser->id],
                [
                    'referrer_id' => $referrer->id,
                    'code' => strtoupper(trim((string) $referrer->referral_code)) . '-' . $lockedUser->id,
                    'status' => 'completed',
                    'reward_amount' => $l1Amount,
                    'credited_at' => $now,
                ]
            );

            $commissionsCreated = 0;
            if ($settings->commission_trigger === 'registration') {
                $commissionsCreated = $this->processRegistrationCommissions($lockedUser, $relationship);
            }

            $this->recordDatabaseNotifications($lockedUser, $referrer, $commissionsCreated);

            return [
                'attributed' => true,
                'referrer_id' => $referrer->id,
                'commissions_created' => $commissionsCreated,
            ];
        });
    }

    public function processRegistrationCommissions(User $referredUser, ?ReferralRelationship $relationship = null, ?float $baseAmount = null): int
    {
        $settings = ReferralSetting::current();
        if (! $settings->is_enabled) {
            return 0;
        }

        $maxLevels = $settings->allow_multilevel_commission
            ? max(1, (int) $settings->maximum_levels)
            : ($settings->allow_direct_commission ? 1 : 0);

        if ($maxLevels === 0) {
            return 0;
        }

        $rules = ReferralCommissionRule::query()
            ->where('is_active', true)
            ->where('level', '<=', $maxLevels)
            ->get()
            ->keyBy('level');

        $ancestors = ReferralTree::query()
            ->where('descendant_id', $referredUser->id)
            ->whereBetween('depth', [1, $maxLevels])
            ->orderBy('depth')
            ->get();

        $created = 0;

        foreach ($ancestors as $treeRow) {
            $level = (int) $treeRow->depth;

            if ($level === 1 && ! $settings->allow_direct_commission) {
                continue;
            }
            if ($level > 1 && ! $settings->allow_multilevel_commission) {
                continue;
            }

            /** @var ReferralCommissionRule|null $rule */
            $rule = $rules->get($level);
            if (! $rule) {
                // Missing or inactive rule: do not silently redistribute to another level.
                continue;
            }

            /** @var User|null $beneficiary */
            $beneficiary = User::query()
                ->where('id', $treeRow->ancestor_id)
                ->lockForUpdate()
                ->first();

            if (! $beneficiary || $beneficiary->trashed() || ! $beneficiary->isActive()) {
                continue;
            }

            $alreadyExists = ReferralCommission::query()
                ->where('beneficiary_user_id', $beneficiary->id)
                ->where('referred_user_id', $referredUser->id)
                ->where('level', $level)
                ->exists();

            if ($alreadyExists) {
                continue;
            }

            $amount = $rule->commission_type === 'percent'
                ? round(((float) ($baseAmount ?? 0)) * ((float) $rule->commission_value / 100), 2)
                : round((float) $rule->commission_value, 2);

            if ($amount <= 0) {
                continue;
            }

            $commission = ReferralCommission::query()->create([
                'beneficiary_user_id' => $beneficiary->id,
                'referred_user_id' => $referredUser->id,
                'referral_relationship_id' => $relationship?->id,
                'level' => $level,
                'commission_type' => $rule->commission_type,
                'commission_amount' => $amount,
                'status' => 'eligible',
            ]);

            $reference = 'REF-COMM-' . $commission->id;

            $walletTxn = WalletTransaction::createIdempotent(
                reference: $reference,
                type: 'credit',
                category: 'referral',
                attributes: [
                    'user_id' => $beneficiary->id,
                    'order_id' => null,
                    'amount' => $amount,
                    'description' => "Level {$level} referral commission from {$referredUser->name}",
                    'status' => 'completed',
                ]
            );

            $commission->forceFill([
                'status' => 'credited',
                'wallet_transaction_id' => $walletTxn->id,
                'credited_at' => now(),
            ])->save();

            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $beneficiary,
                'referral_commission_credited',
                [
                    'amount' => number_format((float) $amount, 2),
                    'reference' => $reference,
                ],
                $commission,
                route('wallet.index', [], false),
                "ref_comm:{$commission->id}"
            );

            $created++;
        }

        return $created;
    }

    public function reverseCommission(ReferralCommission $commission, AdminUser $admin, string $reason): ReferralCommission
    {
        return DatabaseRetry::transaction(function () use ($commission, $admin, $reason) {
            /** @var ReferralCommission $locked */
            $locked = ReferralCommission::query()->where('id', $commission->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'credited') {
                throw new \RuntimeException('Only credited commissions can be reversed.');
            }

            /** @var User $beneficiary */
            $beneficiary = User::query()->where('id', $locked->beneficiary_user_id)->lockForUpdate()->firstOrFail();
            $amount = (float) $locked->commission_amount;

            if ($beneficiary->walletBalance() < $amount) {
                throw new \RuntimeException('Beneficiary wallet balance is insufficient to reverse this commission without creating a negative balance.');
            }

            $revReference = 'REF-REV-' . $locked->id;
            WalletTransaction::createIdempotent(
                reference: $revReference,
                type: 'debit',
                category: 'adjustment',
                attributes: [
                    'user_id' => $beneficiary->id,
                    'order_id' => null,
                    'amount' => $amount,
                    'description' => "Referral commission reversal (#{$locked->id}): {$reason}",
                    'status' => 'completed',
                ]
            );

            $locked->forceFill([
                'status' => 'reversed',
                'reversed_at' => now(),
                'reversal_reason' => $reason,
                'reversed_by_admin_id' => $admin->id,
            ])->save();

            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $beneficiary,
                'wallet_debit',
                [
                    'amount' => number_format((float) $amount, 2),
                    'reference' => $revReference,
                ],
                $locked,
                route('wallet.index', [], false),
                "ref_rev:{$locked->id}"
            );

            return $locked->fresh(['beneficiary', 'referredUser', 'reversedByAdmin']);
        });
    }

    public function buildTreeForUser(User $rootUser, int $maxDepth = 3): array
    {
        $maxDepth = max(1, min(10, $maxDepth));
        $directEdges = ReferralRelationship::query()
            ->with(['referred:id,name,status,referral_registered_at,created_at'])
            ->whereIn('referrer_user_id', function ($q) use ($rootUser, $maxDepth) {
                $q->select('descendant_id')
                    ->from('referral_tree')
                    ->where('ancestor_id', $rootUser->id)
                    ->where('depth', '<', $maxDepth);
            })
            ->orWhere('referrer_user_id', $rootUser->id)
            ->orderBy('id')
            ->get()
            ->groupBy('referrer_user_id');

        $build = function (int $parentId, int $level) use (&$build, $directEdges, $maxDepth): array {
            if ($level > $maxDepth) {
                return [];
            }

            $children = [];
            foreach ($directEdges->get($parentId, collect()) as $edge) {
                $u = $edge->referred;
                if (! $u) {
                    continue;
                }
                $children[] = [
                    'id' => $u->id,
                    'name' => $u->name,
                    'level' => $level,
                    'status' => $u->status,
                    'registered_at' => ($u->referral_registered_at ?? $u->created_at)?->format('d M Y'),
                    'children' => $build($u->id, $level + 1),
                ];
            }

            return $children;
        };

        return $build($rootUser->id, 1);
    }

    private function recordDatabaseNotifications(User $newUser, User $referrer, int $commissionsCreated): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $dispatcher = app(\App\Services\Notifications\NotificationDispatcher::class);

        $dispatcher->dispatch(
            $referrer,
            'referral_registered',
            ['referred_name' => $newUser->name],
            $newUser,
            '/account/referrals',
            "referral_reg:{$referrer->id}:{$newUser->id}",
            [
                'message' => "{$newUser->name} joined Maarto using your referral code" . ($commissionsCreated > 0 ? ' and your commission has been credited.' : '.'),
            ]
        );

        $dispatcher->dispatch(
            $newUser,
            'referral_welcome',
            ['referrer_name' => $referrer->name],
            $referrer,
            '/account/referrals',
            "referral_welcome:{$newUser->id}"
        );
    }
}
