<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ReferralCommission;
use App\Models\ReferralRelationship;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReferralController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $referralCode = $customer->ensureReferralCode();
        $referralLink = route('register', ['ref' => $referralCode]);
        $whatsappMessage = "Book verified home services on Maarto! Use my invite link to get started: {$referralLink}";
        $whatsappUrl = 'https://wa.me/?text=' . rawurlencode($whatsappMessage);

        // Consolidated customer-facing totals ONLY (no level breakdown, tree, or percentages exposed)
        $creditedEarnings = (float) ReferralCommission::where('beneficiary_user_id', $customer->id)
            ->where('status', 'credited')
            ->sum('commission_amount');
        $legacyEarnings = (float) $customer->referrals()
            ->where('status', 'completed')
            ->sum('reward_amount');
        $totalReferralEarnings = $creditedEarnings > 0 ? $creditedEarnings : $legacyEarnings;

        $directRelationshipCount = ReferralRelationship::where('referrer_user_id', $customer->id)->count();
        $completedLegacyCount = $customer->referrals()->where('status', 'completed')->count();
        $totalSuccessfulReferrals = max($directRelationshipCount, $completedLegacyCount);

        $availableWalletBalance = $customer->walletBalance();

        $statusFilter = (string) $request->query('status', '');

        $transactionsQuery = ReferralCommission::query()
            ->select(['id', 'commission_amount', 'status', 'wallet_transaction_id', 'credited_at', 'created_at'])
            ->with(['walletTransaction:id,reference'])
            ->where('beneficiary_user_id', $customer->id)
            ->latest();

        if ($statusFilter !== '' && in_array($statusFilter, ['pending', 'eligible', 'credited', 'reversed', 'cancelled'], true)) {
            $transactionsQuery->where('status', $statusFilter);
        }

        $referralTransactions = $transactionsQuery->paginate(10, ['*'], 'txn_page')->withQueryString();

        return view('customer.referrals', compact(
            'customer',
            'referralCode',
            'referralLink',
            'whatsappUrl',
            'totalReferralEarnings',
            'totalSuccessfulReferrals',
            'availableWalletBalance',
            'referralTransactions',
            'statusFilter'
        ));
    }
}
