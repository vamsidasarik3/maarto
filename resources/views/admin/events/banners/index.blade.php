@extends('layouts.admin')

@section('title', 'Event Banners')

@section('content')
    <x-admin.page-title title="Event Banners" subtitle="Manage promotional banners shown on /events.">
        <x-slot:actions>
            @can('events.manage')
                <a href="{{ route('admin.events.banners.create') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus me-1"></i>Add Banner
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Schedule</th>
                        <th>Order</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($banners as $banner)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $banner->title }}</div>
                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($banner->subtitle, 70) }}</div>
                            </td>
                            <td class="small text-muted">
                                {{ $banner->start_date?->format('d M Y') ?? 'Always' }} – {{ $banner->end_date?->format('d M Y') ?? 'Ongoing' }}
                            </td>
                            <td>{{ $banner->display_order }}</td>
                            <td>
                                <span class="badge {{ $banner->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $banner->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                @can('events.manage')
                                    <a href="{{ route('admin.events.banners.edit', $banner) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                    <form action="{{ route('admin.events.banners.destroy', $banner) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this event banner?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-state">No event banners found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($banners->hasPages())
            <div class="card-footer">{{ $banners->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
