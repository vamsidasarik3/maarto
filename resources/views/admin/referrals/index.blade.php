@extends('layouts.admin')

@section('title', 'Referral Programme')
@section('page_title', 'Referral Programme')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="h5 fw-bold mb-1">Referral Programme Overview</h2>
        <p class="text-muted small mb-0">
            Status: <span class="badge {{ $settings->is_enabled ? 'bg-success' : 'bg-secondary' }}">{{ $settings->is_enabled ? 'Enabled' : 'Disabled' }}</span>
            &middot; Max Levels: <strong>{{ $settings->maximum_levels }}</strong>
            &middot; Trigger: <strong>{{ ucfirst(str_replace('_', ' ', $settings->commission_trigger)) }}</strong>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.referrals.members') }}" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-users me-1"></i>Members</a>
        <a href="{{ route('admin.referrals.commissions') }}" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-coins me-1"></i>Commissions</a>
        @can('settings.view')
            <a href="{{ route('admin.referrals.settings') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-sliders me-1"></i>Settings &amp; Rules</a>
        @endcan
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Total Customers</div>
            <div class="h4 fw-bold mb-0">{{ $stats['total_customers'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">With Referral Code</div>
            <div class="h4 fw-bold mb-0">{{ $stats['customers_with_code'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Direct Referrals</div>
            <div class="h4 fw-bold mb-0">{{ $stats['total_direct_referrals'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Downline Links</div>
            <div class="h4 fw-bold mb-0">{{ $stats['total_downline_links'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Credited</div>
            <div class="h4 fw-bold text-success mb-0">&#8377;{{ number_format($stats['commissions_credited'], 2) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Pending / Reversed</div>
            <div class="small fw-bold mb-0 text-warning">&#8377;{{ number_format($stats['commissions_pending'], 2) }}</div>
            <div class="small fw-bold mb-0 text-danger">&#8377;{{ number_format($stats['commissions_reversed'], 2) }}</div>
        </div></div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <h3 class="h6 fw-bold mb-0">Recent Referral Commissions</h3>
        <a href="{{ route('admin.referrals.commissions') }}" class="btn btn-sm btn-link">View All</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Beneficiary</th>
                    <th>Referred Customer</th>
                    <th>Level</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Wallet Ref</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentCommissions as $c)
                    <tr>
                        <td class="small fw-semibold">{{ $c->beneficiary?->name }}</td>
                        <td class="small">{{ $c->referredUser?->name }}</td>
                        <td><span class="badge bg-light text-dark border">L{{ $c->level }}</span></td>
                        <td class="fw-semibold">&#8377;{{ number_format((float) $c->commission_amount, 2) }}</td>
                        <td><span class="badge {{ $c->status === 'credited' ? 'bg-success' : ($c->status === 'reversed' ? 'bg-danger' : 'bg-warning text-dark') }}">{{ ucfirst($c->status) }}</span></td>
                        <td class="small text-muted">{{ $c->walletTransaction?->reference ?? '—' }}</td>
                        <td class="small text-muted">{{ $c->created_at?->format('d M Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No commissions generated yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
