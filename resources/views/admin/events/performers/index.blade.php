@extends('layouts.admin')

@section('title', 'Event Performers')

@section('content')
    <x-admin.page-title title="Event Performers" subtitle="Manage artists and acts available for customer event enquiries.">
        <x-slot:actions>
            @can('events.manage')
                <a href="{{ route('admin.events.performers.create') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus me-1"></i>Add Performer
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Performer</th>
                        <th>Type</th>
                        <th>Event Category</th>
                        <th>Order</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($performers as $performer)
                        <tr>
                            <td class="fw-semibold">{{ $performer->name }}</td>
                            <td class="small">{{ $performer->category_label ?: '-' }}</td>
                            <td class="small text-muted">{{ $performer->category?->name ?? 'All Events' }}</td>
                            <td>{{ $performer->display_order }}</td>
                            <td>
                                <span class="badge {{ $performer->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $performer->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                @can('events.manage')
                                    <a href="{{ route('admin.events.performers.edit', $performer) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                    <form action="{{ route('admin.events.performers.destroy', $performer) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this performer?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No event performers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($performers->hasPages())
            <div class="card-footer">{{ $performers->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
