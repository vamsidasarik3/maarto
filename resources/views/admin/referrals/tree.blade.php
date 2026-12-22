@extends('layouts.admin')

@section('title', 'Customer Referral Tree')
@section('page_title', 'Customer Referral Tree')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="{{ route('admin.referrals.members') }}" class="btn btn-sm btn-outline-secondary">&larr; All Members</a>
    <div>
        <span class="badge bg-light text-dark border">Code: {{ $user->referral_code ?? 'None' }}</span>
        @if($user->referrer)
            <span class="badge bg-info text-white">Referred by: {{ $user->referrer->name }}</span>
        @endif
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-transparent">
        <h3 class="h6 fw-bold mb-0">{{ $user->name }} — Multi-Level Referral Tree (Max {{ max(3, $settings->maximum_levels) }} Levels)</h3>
    </div>
    <div class="card-body">
        @if(!empty($treeData))
            @include('customer.partials.referral-tree-branch', ['nodes' => $treeData])
        @else
            <p class="text-muted small mb-0">This customer has no downline referrals yet.</p>
        @endif
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent"><h3 class="h6 fw-bold mb-0">Commission Ledger for {{ $user->name }}</h3></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Referred Customer</th>
                    <th>Level</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Wallet Ref</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($commissions as $c)
                    <tr>
                        <td class="small fw-semibold">{{ $c->referredUser?->name }}</td>
                        <td><span class="badge bg-light text-dark border">Level {{ $c->level }}</span></td>
                        <td class="fw-semibold">&#8377;{{ number_format((float) $c->commission_amount, 2) }}</td>
                        <td><span class="badge {{ $c->status === 'credited' ? 'bg-success' : ($c->status === 'reversed' ? 'bg-danger' : 'bg-warning text-dark') }}">{{ ucfirst($c->status) }}</span></td>
                        <td class="small text-muted">{{ $c->walletTransaction?->reference ?? '—' }}</td>
                        <td class="small text-muted">{{ ($c->credited_at ?? $c->created_at)?->format('d M Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No commissions for this customer.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($commissions->hasPages())
        <div class="card-footer bg-transparent">{{ $commissions->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
