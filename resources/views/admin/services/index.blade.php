@extends('layouts.admin')

@section('title', 'Services')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Services']]])
@endsection

@section('content')
    <x-admin.page-title title="Services" subtitle="Manage home service offerings, pricing, features, and homepage visibility.">
        <x-slot:actions>
            @can('services.create')
                <a href="{{ route('admin.services.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i>Add Service</a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.services.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Search service title...">
                </div>
                <div class="col-6 col-md-4">
                    <select name="category_id" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        @foreach($categories as $c)
                            <option value="{{ $c->id }}" @selected((string) request('category_id') === (string) $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    <a href="{{ route('admin.services.index') }}" class="btn btn-light btn-sm border">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Category</th>
                        <th>Starting Price</th>
                        <th>Rating</th>
                        <th>Flags</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($services as $service)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $service->title }}</div>
                                <div class="text-meta">{{ $service->slug }}</div>
                            </td>
                            <td class="small">{{ $service->category?->name }}{{ $service->subcategory ? ' / ' . $service->subcategory->name : '' }}</td>
                            <td class="fw-semibold">₹{{ number_format((float) $service->starting_price, 2) }}</td>
                            <td class="small">{{ number_format((float) $service->rating_avg, 1) }} ({{ $service->rating_count }})</td>
                            <td class="small">
                                @if($service->is_featured)<span class="badge badge-soft-primary">Featured</span>@endif
                                @if($service->is_trending)<span class="badge badge-soft-warning">Trending</span>@endif
                            </td>
                            <td>
                                <span class="badge {{ $service->is_active ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                    {{ $service->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @can('services.edit')
                                        <a href="{{ route('admin.services.edit', $service) }}" class="btn btn-light border"><i class="fa-regular fa-pen-to-square"></i></a>
                                    @endcan
                                    @can('services.delete')
                                        <button type="button" class="btn btn-light border text-danger"
                                                data-confirm-action="{{ route('admin.services.destroy', $service) }}"
                                                data-confirm-method="DELETE"
                                                data-confirm-title="Delete Service"
                                                data-confirm-message="Delete '{{ $service->title }}'?"
                                                data-confirm-btn="Delete"
                                                data-confirm-btn-class="btn-danger">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No services found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($services->hasPages())
            <div class="card-footer">{{ $services->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
