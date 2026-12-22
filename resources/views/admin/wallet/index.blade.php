@extends('layouts.admin')

@section('title', 'Wallet Transactions')

@section('content')
    <x-admin.page-title title="Customer Wallet Transactions" subtitle="Audit credits, debits, and reserved wallet holds." />

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('admin.wallet.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label small fw-semibold">Search Customer / Reference</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Customer name, email, or order ref...">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="credit" @selected($type === 'credit')>Credit</option>
                        <option value="debit" @selected($type === 'debit')>Debit</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('admin.wallet.index') }}" class="btn btn-light border btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th class="text-end">Amount</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $txn)
                        <tr>
                            <td class="small">
                                <div class="fw-semibold">{{ $txn->user?->name ?? '-' }}</div>
                                <div class="text-muted">{{ $txn->user?->email ?? '' }}</div>
                            </td>
                            <td>
                                <span class="badge {{ $txn->type === 'credit' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                                    {{ ucfirst($txn->type) }}
                                </span>
                            </td>
                            <td class="small text-capitalize">{{ $txn->category ?? '-' }}</td>
                            <td class="small">
                                {{ $txn->description }}
                                @if($txn->reference)<div class="text-muted">Ref: {{ $txn->reference }}</div>@endif
                            </td>
                            <td class="small text-capitalize">{{ $txn->status }}</td>
                            <td class="text-end fw-semibold">₹{{ number_format((float) $txn->amount, 2) }}</td>
                            <td class="small text-muted">{{ $txn->created_at?->format('d M Y, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No wallet transactions found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
            <div class="card-footer">{{ $transactions->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
