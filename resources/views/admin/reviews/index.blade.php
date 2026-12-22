@extends('layouts.admin')

@section('title', 'Reviews')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Reviews']]])
@endsection

@section('content')
    <x-admin.page-title title="Customer Reviews" subtitle="Approve, reject, hide, or delete customer reviews for services and products." />

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Item</th>
                        <th>Rating</th>
                        <th>Review</th>
                        <th>Status</th>
                        <th class="text-end">Moderation</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reviews as $review)
                        <tr>
                            <td class="small fw-semibold">{{ $review->user?->name ?? 'Customer' }}</td>
                            <td class="small">{{ $review->reviewable?->title ?? '-' }}</td>
                            <td class="small text-warning fw-bold">{{ $review->rating }} / 5</td>
                            <td class="small">{{ $review->title ? $review->title . ': ' : '' }}{{ \Illuminate\Support\Str::limit($review->comment, 90) }}</td>
                            <td>
                                <span class="badge {{ $review->is_approved ? 'badge-soft-success' : 'badge-soft-warning' }} text-capitalize">
                                    {{ $review->status ?? ($review->is_approved ? 'approved' : 'pending') }}
                                </span>
                            </td>
                            <td class="text-end">
                                @can('reviews.moderate')
                                    <div class="d-inline-flex gap-1">
                                        <form action="{{ route('admin.reviews.moderate', $review) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="approved">
                                            <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                        </form>
                                        <form action="{{ route('admin.reviews.moderate', $review) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="rejected">
                                            <button type="submit" class="btn btn-sm btn-outline-warning">Reject</button>
                                        </form>
                                        <form action="{{ route('admin.reviews.moderate', $review) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="hidden">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Hide</button>
                                        </form>
                                        <form action="{{ route('admin.reviews.destroy', $review) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-regular fa-trash-can"></i></button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No reviews found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($reviews->hasPages())
            <div class="card-footer">{{ $reviews->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
