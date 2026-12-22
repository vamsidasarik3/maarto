<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ReferralCommission;
use App\Models\ReferralRelationship;
use App\Models\ReferralSetting;
use App\Models\ReferralTree;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReferralController extends Controller
{
    public function __construct(private readonly ReferralService $referralService)
    {
    }

    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $referralCode = $customer->ensureReferralCode();
        $referralLink = route('register', ['ref' => $referralCode]);
        $whatsappMessage = "Book verified home services on Maarto! Use my invite link to get started: {$referralLink}";
        $whatsappUrl = 'https://wa.me/?text=' . rawurlencode($whatsappMessage);

        $settings = ReferralSetting::current();

        $totalReferrals = $customer->referrals()->count();
        $completedReferrals = $customer->referrals()->where('status', 'completed')->count();

        $level1Count = ReferralTree::where('ancestor_id', $customer->id)->where('depth', 1)->count();
        $level2Count = ReferralTree::where('ancestor_id', $customer->id)->where('depth', 2)->count();
        $level3Count = ReferralTree::where('ancestor_id', $customer->id)->where('depth', 3)->count();
        $totalDownline = ReferralTree::where('ancestor_id', $customer->id)->count();
        $totalDirectReferrals = max($level1Count, ReferralRelationship::where('referrer_user_id', $customer->id)->count());

        $creditedCommission = (float) ReferralCommission::where('beneficiary_user_id', $customer->id)
            ->where('status', 'credited')
            ->sum('commission_amount');
        $pendingCommission = (float) ReferralCommission::where('beneficiary_user_id', $customer->id)
            ->whereIn('status', ['pending', 'eligible'])
            ->sum('commission_amount');
        $legacyEarnings = (float) $customer->referrals()->where('status', 'completed')->sum('reward_amount');
        $eligibleEarnings = $creditedCommission > 0 ? $creditedCommission : $legacyEarnings;
        $walletBalance = $customer->walletBalance();

        $treeData = $this->referralService->buildTreeForUser($customer, $settings->maximum_levels);

        $statusFilter = (string) $request->query('status', '');
        $levelFilter = $request->query('level');

        $commissionsQuery = ReferralCommission::query()
            ->with(['referredUser:id,name', 'walletTransaction:id,reference'])
            ->where('beneficiary_user_id', $customer->id)
            ->latest();

        if ($statusFilter !== '' && in_array($statusFilter, ['pending', 'eligible', 'credited', 'reversed', 'cancelled'], true)) {
            $commissionsQuery->where('status', $statusFilter);
        }
        if (is_numeric($levelFilter) && (int) $levelFilter >= 1) {
            $commissionsQuery->where('level', (int) $levelFilter);
        }

        $commissions = $commissionsQuery->paginate(10, ['*'], 'comm_page')->withQueryString();
        $referrals = $customer->referrals()->with('referred:id,name,created_at')->paginate(10)->withQueryString();

        return view('customer.referrals', compact(
            'customer',
            'referralCode',
            'referralLink',
            'whatsappUrl',
            'settings',
            'totalReferrals',
            'completedReferrals',
            'totalDirectReferrals',
            'level1Count',
            'level2Count',
            'level3Count',
            'totalDownline',
            'creditedCommission',
            'pendingCommission',
            'eligibleEarnings',
            'walletBalance',
            'treeData',
            'commissions',
            'statusFilter',
            'levelFilter',
            'referrals'
        ));
    }
}
