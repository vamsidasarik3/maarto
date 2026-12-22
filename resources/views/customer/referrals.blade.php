@extends('layouts.customer')

@section('title', 'My Referrals')

@section('portal_content')
    <div class="maarto-hero-banner-mini fade-up mb-4">
        <div class="row g-3 align-items-center">
            <div class="col-12 col-lg-7">
                <div class="small text-uppercase opacity-75 fw-semibold">Multi-Level Referral Programme</div>
                <h1 class="h4 fw-bold text-white mb-2">
                    Your Referral Code: <span style="color: var(--maarto-action);">{{ $referralCode }}</span>
                </h1>
                <p class="small mb-0 opacity-75">
                    Invite friends with your personal link. Earn multi-level commissions directly in your Maarto Wallet across up to {{ $settings->maximum_levels }} level(s).
                </p>
            </div>
            <div class="col-12 col-lg-5">
                <div class="d-grid gap-2">
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control border-0" value="{{ $referralLink }}" readonly aria-label="Referral link">
                        <button type="button" class="btn btn-main-yellow fw-semibold maarto-copy-btn" data-copy-text="{{ $referralLink }}">
                            <i class="fa-regular fa-copy me-1"></i>Copy Link
                        </button>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-hero-outline btn-pill-sm maarto-copy-btn flex-grow-1" data-copy-text="{{ $referralCode }}">
                            <i class="fa-solid fa-hashtag me-1"></i>Copy Code
                        </button>
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn btn-hero-outline btn-pill-sm flex-grow-1">
                            <i class="fa-brands fa-whatsapp me-1"></i>WhatsApp
                        </a>
                        <button type="button" class="btn btn-hero-outline btn-pill-sm flex-grow-1" id="nativeShareBtn" data-share-url="{{ $referralLink }}" data-share-code="{{ $referralCode }}">
                            <i class="fa-solid fa-share-nodes me-1"></i>Share
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Summary Cards --}}
    <div class="row g-3 mb-4 stagger-children">
        <div class="col-6 col-md-3">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Direct Referrals</div>
                <div class="h4 fw-bold mb-0">{{ $totalDirectReferrals }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Total Downline</div>
                <div class="h4 fw-bold mb-0">{{ $totalDownline }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Credited Commission</div>
                <div class="h4 fw-bold mb-0 text-success">&#8377;{{ number_format($creditedCommission, 2) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Wallet Balance</div>
                <div class="h4 fw-bold mb-0" style="color: var(--maarto-brand);">&#8377;{{ number_format($walletBalance, 2) }}</div>
            </div>
        </div>
    </div>

    {{-- Level-wise Breakdown --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="maarto-portal-card py-3 text-center">
                <div class="small text-muted">Level 1 Members</div>
                <div class="h5 fw-bold mb-0">{{ $level1Count }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="maarto-portal-card py-3 text-center">
                <div class="small text-muted">Level 2 Members</div>
                <div class="h5 fw-bold mb-0">{{ $level2Count }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="maarto-portal-card py-3 text-center">
                <div class="small text-muted">Level 3 Members</div>
                <div class="h5 fw-bold mb-0">{{ $level3Count }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="maarto-portal-card py-3 text-center">
                <div class="small text-muted">Pending Commission</div>
                <div class="h5 fw-bold mb-0 text-warning">&#8377;{{ number_format($pendingCommission, 2) }}</div>
            </div>
        </div>
    </div>

    {{-- Interactive Referral Tree --}}
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h6 fw-bold mb-0">My Referral Network Tree</h2>
                <div class="small text-muted">Expand or collapse branches. Private contact details are hidden for member privacy.</div>
            </div>
            <span class="badge rounded-pill text-bg-light border">Up to {{ $settings->maximum_levels }} Levels</span>
        </div>

        @if(!empty($treeData))
            <div class="p-2 rounded-3 bg-white border">
                <div class="fw-bold small mb-2 px-2">
                    <i class="fa-solid fa-crown text-warning me-1"></i>{{ $customer->name }} (You)
                </div>
                @include('customer.partials.referral-tree-branch', ['nodes' => $treeData])
            </div>
        @else
            <p class="small text-muted mb-0">No referral network members yet. Share your link above to start building your tree!</p>
        @endif
    </div>

    {{-- Referral Commission Earnings History --}}
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 fw-bold mb-0">Commission Earnings History</h2>
            <form method="GET" action="{{ route('referrals.index') }}" class="d-flex flex-wrap gap-2">
                <select name="level" class="form-select form-select-sm" style="width: auto;">
                    <option value="">All Levels</option>
                    @for($l = 1; $l <= max(3, $settings->maximum_levels); $l++)
                        <option value="{{ $l }}" @selected((int)$levelFilter === $l)>Level {{ $l }}</option>
                    @endfor
                </select>
                <select name="status" class="form-select form-select-sm" style="width: auto;">
                    <option value="">All Statuses</option>
                    @foreach(['credited', 'pending', 'eligible', 'reversed', 'cancelled'] as $st)
                        <option value="{{ $st }}" @selected($statusFilter === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-brand-teal">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Referred Customer</th>
                        <th>Level</th>
                        <th>Status</th>
                        <th>Wallet Ref</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($commissions as $comm)
                        <tr>
                            <td class="small text-muted">{{ ($comm->credited_at ?? $comm->created_at)?->format('d M Y') }}</td>
                            <td class="small fw-semibold">{{ $comm->referredUser?->name ?? 'Customer' }}</td>
                            <td><span class="badge rounded-pill text-bg-light border">Level {{ $comm->level }}</span></td>
                            <td>
                                <span class="badge rounded-pill {{ $comm->status === 'credited' ? 'text-bg-success' : ($comm->status === 'reversed' ? 'text-bg-danger' : 'text-bg-warning') }}">
                                    {{ ucfirst($comm->status) }}
                                </span>
                            </td>
                            <td class="small text-muted">{{ $comm->walletTransaction?->reference ?? '—' }}</td>
                            <td class="text-end fw-semibold">&#8377;{{ number_format((float) $comm->commission_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4 small">No commission transactions recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($commissions->hasPages())
            <div class="mt-3">{{ $commissions->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>

    {{-- Legacy Direct Referral Invites Table (preserved) --}}
    <div class="maarto-portal-card fade-up">
        <h2 class="h6 fw-bold mb-3">Referral History</h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Invite Reference</th>
                        <th>Referred Customer</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Reward</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($referrals as $referral)
                        <tr>
                            <td class="small fw-semibold">{{ $referral->code }}</td>
                            <td class="small">{{ $referral->referred?->name ?? 'Invited Friend' }}</td>
                            <td>
                                <span class="maarto-status-pill {{ $referral->status === 'completed' ? 'maarto-status-pill--teal' : 'maarto-status-pill--yellow' }}">
                                    {{ ucfirst($referral->status) }}
                                </span>
                            </td>
                            <td class="small text-muted">{{ $referral->created_at?->format('d M Y') }}</td>
                            <td class="text-end fw-semibold">&#8377;{{ number_format((float) $referral->reward_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4 small">No referrals yet. Share your link to start earning!</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($referrals->hasPages())
            <div class="mt-3">{{ $referrals->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('nativeShareBtn')?.addEventListener('click', async function () {
    const url = this.dataset.shareUrl;
    const code = this.dataset.shareCode;
    if (navigator.share) {
        try {
            await navigator.share({
                title: 'Join Maarto with my invite',
                text: 'Book verified home services & shop on Maarto! Use my referral code: ' + code,
                url: url
            });
        } catch (e) {}
    } else if (navigator.clipboard) {
        await navigator.clipboard.writeText(url);
        this.innerHTML = '<i class="fa-solid fa-check me-1"></i>Copied';
    }
});
</script>
@endpush
