@extends('layouts.customer')

@section('title', 'My Referrals')

@section('portal_content')
    <div class="maarto-hero-banner-mini fade-up mb-4">
        <div class="row g-3 align-items-center">
            <div class="col-12 col-lg-7">
                <div class="small text-uppercase opacity-75 fw-semibold">Referral Programme</div>
                <h1 class="h4 fw-bold text-white mb-2">
                    Your Referral Code: <span style="color: var(--maarto-action);">{{ $referralCode }}</span>
                </h1>
                <p class="small mb-0 opacity-75">
                    Share your personal invite link with friends and earn rewards directly in your Maarto Wallet when they join.
                </p>
            </div>
            <div class="col-12 col-lg-5">
                <div class="d-grid gap-2">
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control border-0" value="{{ $referralLink }}" readonly aria-label="Referral sharing link">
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

    {{-- Consolidated Summary Cards (No level breakdown or internal calculation details) --}}
    <div class="row g-3 mb-4 stagger-children">
        <div class="col-12 col-md-4">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Total Referral Earnings</div>
                <div class="h3 fw-bold mb-0 text-success">&#8377;{{ number_format($totalReferralEarnings, 2) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Successful Referrals</div>
                <div class="h3 fw-bold mb-0">{{ $totalSuccessfulReferrals }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="maarto-stat-tile h-100">
                <div class="small text-muted mb-1">Available Wallet Balance</div>
                <div class="h3 fw-bold mb-0" style="color: var(--maarto-brand);">&#8377;{{ number_format($availableWalletBalance, 2) }}</div>
            </div>
        </div>
    </div>

    {{-- Simple Referral Transaction History --}}
    <div class="maarto-portal-card fade-up">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 fw-bold mb-0">Referral Transaction History</h2>
            <form method="GET" action="{{ route('referrals.index') }}" class="d-flex flex-wrap gap-2">
                <select name="status" class="form-select form-select-sm" style="width: auto;" aria-label="Filter by status">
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
                        <th>Description</th>
                        <th>Reference</th>
                        <th>Status</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($referralTransactions as $txn)
                        <tr>
                            <td class="small text-muted">{{ ($txn->credited_at ?? $txn->created_at)?->format('d M Y') }}</td>
                            <td class="small fw-semibold">Referral reward</td>
                            <td class="small text-muted">{{ $txn->walletTransaction?->reference ?? '—' }}</td>
                            <td>
                                <span class="badge rounded-pill {{ $txn->status === 'credited' ? 'text-bg-success' : ($txn->status === 'reversed' ? 'text-bg-danger' : 'text-bg-warning') }}">
                                    {{ ucfirst($txn->status) }}
                                </span>
                            </td>
                            <td class="text-end fw-semibold">&#8377;{{ number_format((float) $txn->commission_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4 small">No referral transactions yet. Share your link to start earning rewards!</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($referralTransactions->hasPages())
            <div class="mt-3">{{ $referralTransactions->links('pagination::bootstrap-5') }}</div>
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
