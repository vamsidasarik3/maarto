@extends('layouts.admin')

@section('title', 'Referral Members')
@section('page_title', 'Referral Members')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="{{ route('admin.referrals.index') }}" class="btn btn-sm btn-outline-secondary">&larr; Back to Overview</a>
    <form method="GET" class="d-flex flex-wrap gap-2">
        <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search name, email, code..." style="width: 240px;">
        <div class="form-check align-self-center">
            <input class="form-check-input" type="checkbox" name="has_referrals" value="1" id="hasRef" @checked($onlyWithReferrals)>
            <label class="form-check-label small" for="hasRef">With referrals only</label>
        </div>
        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
    </form>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Customer</th>
                    <th>Referral Code</th>
                    <th>Referrer</th>
                    <th>Direct</th>
                    <th>Downline</th>
                    <th>Earned</th>
                    <th>Joined</th>
                    <th class="text-end">Tree</th>
                </tr>
            </thead>
            <tbody>
                @forelse($members as $m)
                    <tr>
                        <td class="small text-muted">#{{ $m->id }}</td>
                        <td>
                            <div class="fw-semibold small">{{ $m->name }}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">{{ $m->email }}</div>
                        </td>
                        <td><code>{{ $m->referral_code ?? '—' }}</code></td>
                        <td class="small">{{ $m->referrer?->name ?? 'Direct Signup' }}</td>
                        <td class="small fw-semibold">{{ $m->direct_referral_relationships_count }}</td>
                        <td class="small fw-semibold">{{ $m->downline_tree_count }}</td>
                        <td class="small fw-semibold text-success">&#8377;{{ number_format((float) ($m->credited_commission_sum ?? 0), 2) }}</td>
                        <td class="small text-muted">{{ $m->created_at?->format('d M Y') }}</td>
                        <td class="text-end">
                            <a href="{{ route('admin.referrals.members.tree', $m) }}" class="btn btn-sm btn-outline-primary">
                                <i class="fa-solid fa-sitemap me-1"></i>View Tree
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No members matched.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($members->hasPages())
        <div class="card-footer bg-transparent">{{ $members->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
