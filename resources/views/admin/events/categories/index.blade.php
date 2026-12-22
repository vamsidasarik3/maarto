@extends('layouts.admin')

@section('title', 'Event Categories')

@section('content')
    <x-admin.page-title title="Event Categories" subtitle="Manage event occasions displayed on /events.">
        <x-slot:actions>
            @can('events.manage')
                <a href="{{ route('admin.events.categories.create') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus me-1"></i>Add Category
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Slug</th>
                        <th>Performers</th>
                        <th>Requests</th>
                        <th>Order</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($categories as $category)
                        <tr>
                            <td class="fw-semibold">{{ $category->name }}</td>
                            <td class="small text-muted">{{ $category->slug }}</td>
                            <td>{{ $category->performers_count }}</td>
                            <td>{{ $category->requests_count }}</td>
                            <td>{{ $category->display_order }}</td>
                            <td>
                                <span class="badge {{ $category->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $category->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                @can('events.manage')
                                    <a href="{{ route('admin.events.categories.edit', $category) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                    <form action="{{ route('admin.events.categories.destroy', $category) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this event category?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No event categories found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($categories->hasPages())
            <div class="card-footer">{{ $categories->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
