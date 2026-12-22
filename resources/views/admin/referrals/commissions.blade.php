@extends('layouts.admin')

@section('title', 'Referral Commissions')
@section('page_title', 'Referral Commissions')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="{{ route('admin.referrals.index') }}" class="btn btn-sm btn-outline-secondary">&larr; Overview</a>
    <form method="GET" class="d-flex flex-wrap gap-2">
        <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search beneficiary or referred..." style="width: 220px;">
        <select name="level" class="form-select form-select-sm" style="width: auto;">
            <option value="">All Levels</option>
            @foreach([1,2,3,4,5] as $lvl)
                <option value="{{ $lvl }}" @selected((int)$level === $lvl)>Level {{ $lvl }}</option>
            @endforeach
        </select>
        <select name="status" class="form-select form-select-sm" style="width: auto;">
            <option value="">All Statuses</option>
            @foreach(['credited','pending','eligible','reversed','cancelled'] as $st)
                <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst($st) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
    </form>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Beneficiary</th>
                    <th>Referred Customer</th>
                    <th>Level</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Wallet Ref</th>
                    <th>Date</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($commissions as $c)
                    <tr>
                        <td class="small text-muted">#{{ $c->id }}</td>
                        <td class="small fw-semibold">{{ $c->beneficiary?->name }}</td>
                        <td class="small">{{ $c->referredUser?->name }}</td>
                        <td><span class="badge bg-light text-dark border">L{{ $c->level }}</span></td>
                        <td class="fw-semibold">&#8377;{{ number_format((float) $c->commission_amount, 2) }}</td>
                        <td>
                            <span class="badge {{ $c->status === 'credited' ? 'bg-success' : ($c->status === 'reversed' ? 'bg-danger' : 'bg-warning text-dark') }}">{{ ucfirst($c->status) }}</span>
                            @if($c->status === 'reversed' && $c->reversal_reason)
                                <div class="small text-muted mt-1">{{ $c->reversal_reason }}</div>
                            @endif
                        </td>
                        <td class="small text-muted">{{ $c->walletTransaction?->reference ?? '—' }}</td>
                        <td class="small text-muted">{{ ($c->credited_at ?? $c->created_at)?->format('d M Y') }}</td>
                        <td class="text-end">
                            @if($c->status === 'credited' && auth('admin')->user()?->can('settings.edit'))
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#reverseModal{{ $c->id }}">
                                    Reverse
                                </button>
                                <div class="modal fade text-start" id="reverseModal{{ $c->id }}" tabindex="-1">
                                    <div class="modal-dialog">
                                        <form method="POST" action="{{ route('admin.referrals.commissions.reverse', $c) }}" class="modal-content">
                                            @csrf
                                            <div class="modal-header">
                                                <h5 class="modal-title">Reverse Commission #{{ $c->id }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p class="small text-muted">
                                                    This creates an audited debit wallet transaction of <strong>&#8377;{{ number_format((float) $c->commission_amount, 2) }}</strong> for <strong>{{ $c->beneficiary?->name }}</strong>.
                                                </p>
                                                <label class="form-label small fw-semibold">Audit Reason *</label>
                                                <textarea name="reason" rows="3" class="form-control" required minlength="5" placeholder="Reason for commission reversal..."></textarea>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-danger btn-sm">Confirm Audited Reversal</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @else
                                <span class="small text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No commissions found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($commissions->hasPages())
        <div class="card-footer bg-transparent">{{ $commissions->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
