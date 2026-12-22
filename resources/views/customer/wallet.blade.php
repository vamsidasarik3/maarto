@extends('layouts.customer')

@section('title', 'My Wallet')

@section('portal_content')
    <div class="maarto-hero-banner-mini fade-up mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="small text-uppercase opacity-75 fw-semibold">Maarto Internal Credits</div>
                <div class="h2 fw-bold text-white mb-1">&#8377;{{ number_format($walletBalance, 2) }}</div>
                <p class="small mb-0 opacity-75">
                    Wallet balance reflects promotional, referral, and refund credits issued inside Maarto. It is separate from external payment gateway card/UPI transactions.
                </p>
            </div>
            <a href="{{ route('referrals.index') }}" class="btn btn-main-yellow btn-pill-sm flex-shrink-0">
                <i class="fa-solid fa-user-plus me-1"></i>Earn Referral Credits
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4 stagger-children">
        <div class="col-12 col-md-4">
            <div class="maarto-stat-tile">
                <div class="small text-muted mb-1">Referral Credits</div>
                <div class="h5 fw-bold mb-0 text-success">+&#8377;{{ number_format($referralCredits, 2) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="maarto-stat-tile">
                <div class="small text-muted mb-1">Refund Credits</div>
                <div class="h5 fw-bold mb-0" style="color: var(--maarto-brand);">+&#8377;{{ number_format($refundCredits, 2) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="maarto-stat-tile">
                <div class="small text-muted mb-1">Total Wallet Usage</div>
                <div class="h5 fw-bold mb-0">&#8377;{{ number_format($totalDebits, 2) }}</div>
            </div>
        </div>
    </div>

    <div class="maarto-portal-card fade-up">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 fw-bold mb-0">Credit &amp; Debit History</h2>
            <div class="d-flex gap-1">
                @foreach(['all' => 'All', 'credit' => 'Credits', 'debit' => 'Debits'] as $key => $label)
                    <a href="{{ route('wallet.index', $key === 'all' ? [] : ['type' => $key]) }}"
                       class="btn btn-sm rounded-pill {{ $type === $key ? 'btn-brand-teal' : 'btn-light border' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $txn)
                        <tr>
                            <td>
                                <div class="fw-semibold small">{{ $txn->description }}</div>
                                @if($txn->reference)<div class="small text-muted">Ref: {{ $txn->reference }}</div>@endif
                            </td>
                            <td class="small text-capitalize">{{ $txn->category ?? 'promo' }}</td>
                            <td><span class="maarto-status-pill maarto-status-pill--teal">{{ $txn->status ?? 'completed' }}</span></td>
                            <td class="small text-muted">{{ $txn->created_at?->format('d M Y, h:i A') }}</td>
                            <td class="text-end fw-bold {{ $txn->type === 'credit' ? 'text-success' : 'text-danger' }}">
                                {{ $txn->type === 'credit' ? '+' : '-' }}&#8377;{{ number_format((float) $txn->amount, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-4 text-muted small">No wallet transactions recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($transactions->hasPages())
            <div class="mt-3">{{ $transactions->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
