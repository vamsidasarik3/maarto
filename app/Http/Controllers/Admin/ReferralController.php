<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\ReferralCommission;
use App\Models\ReferralCommissionRule;
use App\Models\ReferralRelationship;
use App\Models\ReferralSetting;
use App\Models\ReferralTree;
use App\Models\User;
use App\Services\Admin\ActivityLogService;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReferralController extends Controller
{
    public function __construct(
        private readonly ReferralService $referralService,
        private readonly ActivityLogService $activityLogger
    ) {
    }

    public function index(): View
    {
        $settings = ReferralSetting::current();
        $stats = [
            'total_customers' => User::count(),
            'customers_with_code' => User::whereNotNull('referral_code')->count(),
            'total_referral_registrations' => ReferralRelationship::count(),
            'total_direct_referrals' => ReferralRelationship::where('level', 1)->count(),
            'total_downline_links' => ReferralTree::count(),
            'commissions_generated' => (float) ReferralCommission::sum('commission_amount'),
            'commissions_credited' => (float) ReferralCommission::where('status', 'credited')->sum('commission_amount'),
            'commissions_pending' => (float) ReferralCommission::whereIn('status', ['pending', 'eligible'])->sum('commission_amount'),
            'commissions_reversed' => (float) ReferralCommission::where('status', 'reversed')->sum('commission_amount'),
        ];

        $recentCommissions = ReferralCommission::query()
            ->with(['beneficiary:id,name,email', 'referredUser:id,name,email', 'walletTransaction:id,reference'])
            ->latest()
            ->take(10)
            ->get();

        return view('admin.referrals.index', compact('settings', 'stats', 'recentCommissions'));
    }

    public function members(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $onlyWithReferrals = $request->boolean('has_referrals');

        $query = User::query()
            ->with('referrer:id,name,referral_code')
            ->withCount(['directReferralRelationships', 'downlineTree'])
            ->withSum(['referralCommissions as credited_commission_sum' => fn ($q) => $q->where('status', 'credited')], 'commission_amount')
            ->latest('id');

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('email', 'like', "%{$escaped}%")
                    ->orWhere('referral_code', 'like', "%{$escaped}%");
            });
        }

        if ($onlyWithReferrals) {
            $query->where(function ($q) {
                $q->has('directReferralRelationships')->orWhereNotNull('referred_by');
            });
        }

        $members = $query->paginate(20)->withQueryString();

        return view('admin.referrals.members', compact('members', 'search', 'onlyWithReferrals'));
    }

    public function memberTree(User $user): View
    {
        $settings = ReferralSetting::current();
        $user->load('referrer:id,name,referral_code');
        $treeData = $this->referralService->buildTreeForUser($user, max(3, $settings->maximum_levels));
        $commissions = ReferralCommission::query()
            ->with(['referredUser:id,name', 'walletTransaction:id,reference'])
            ->where('beneficiary_user_id', $user->id)
            ->latest()
            ->paginate(15);

        return view('admin.referrals.tree', compact('user', 'settings', 'treeData', 'commissions'));
    }

    public function commissions(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $level = $request->query('level');
        $search = trim((string) $request->query('search', ''));

        $query = ReferralCommission::query()
            ->with(['beneficiary:id,name,email,referral_code', 'referredUser:id,name,email', 'walletTransaction:id,reference', 'reversedByAdmin:id,name'])
            ->latest();

        if ($status !== '' && in_array($status, ['pending', 'eligible', 'credited', 'reversed', 'cancelled'], true)) {
            $query->where('status', $status);
        }
        if (is_numeric($level) && (int) $level >= 1) {
            $query->where('level', (int) $level);
        }
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->whereHas('beneficiary', fn ($b) => $b->where('name', 'like', "%{$escaped}%")->orWhere('email', 'like', "%{$escaped}%"))
                    ->orWhereHas('referredUser', fn ($r) => $r->where('name', 'like', "%{$escaped}%"));
            });
        }

        $commissions = $query->paginate(20)->withQueryString();

        return view('admin.referrals.commissions', compact('commissions', 'status', 'level', 'search'));
    }

    public function reverseCommission(Request $request, ReferralCommission $commission): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        try {
            $reversed = $this->referralService->reverseCommission($commission, $admin, $validated['reason']);
            $this->activityLogger->log(
                'referrals',
                "Reversed referral commission #{$reversed->id} (₹{$reversed->commission_amount}): {$validated['reason']}",
                $reversed,
                ['commission_id' => $reversed->id, 'amount' => $reversed->commission_amount],
                $admin,
                'commission_reversed'
            );

            return back()->with('success', "Commission #{$reversed->id} reversed and wallet debited safely.");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function settings(): View
    {
        $settings = ReferralSetting::current();
        ReferralCommissionRule::seedDefaults();
        $rules = ReferralCommissionRule::query()->orderBy('level')->get();

        return view('admin.referrals.settings', compact('settings', 'rules'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'referral_code_prefix' => ['required', 'string', 'alpha_num', 'min:2', 'max:10'],
            'maximum_levels' => ['required', 'integer', 'min:1', 'max:10'],
            'commission_trigger' => ['required', 'in:registration,first_order'],
            'allow_direct_commission' => ['nullable', 'boolean'],
            'allow_multilevel_commission' => ['nullable', 'boolean'],
            'allow_referral_checkout_benefit' => ['nullable', 'boolean'],
            'rules' => ['required', 'array'],
            'rules.*.level' => ['required', 'integer', 'min:1', 'max:10'],
            'rules.*.commission_type' => ['required', 'in:fixed,percent'],
            'rules.*.commission_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'rules.*.is_active' => ['nullable', 'boolean'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($request, $validated, $admin) {
            $settings = ReferralSetting::current();
            $settings->update([
                'is_enabled' => $request->boolean('is_enabled'),
                'referral_code_prefix' => strtoupper($validated['referral_code_prefix']),
                'maximum_levels' => (int) $validated['maximum_levels'],
                'commission_trigger' => $validated['commission_trigger'],
                'allow_direct_commission' => $request->boolean('allow_direct_commission'),
                'allow_multilevel_commission' => $request->boolean('allow_multilevel_commission'),
                'allow_referral_checkout_benefit' => $request->boolean('allow_referral_checkout_benefit'),
            ]);

            foreach ($validated['rules'] as $ruleInput) {
                ReferralCommissionRule::updateOrCreate(
                    ['level' => (int) $ruleInput['level']],
                    [
                        'commission_type' => $ruleInput['commission_type'],
                        'commission_value' => (float) $ruleInput['commission_value'],
                        'is_active' => ! empty($ruleInput['is_active']),
                    ]
                );
            }

            $this->activityLogger->log(
                'referrals',
                'Updated referral programme configuration and level commission rules (prospective).',
                $settings,
                ['maximum_levels' => $settings->maximum_levels, 'is_enabled' => $settings->is_enabled],
                $admin,
                'settings_updated'
            );
        });

        return back()->with('success', 'Referral programme settings and commission rules updated (applies prospectively to new registrations).');
    }
}
