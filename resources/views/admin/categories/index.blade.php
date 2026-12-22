@extends('layouts.admin')

@section('title', 'Categories')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Categories']]])
@endsection

@section('content')
    <x-admin.page-title title="Categories &amp; Subcategories" subtitle="Organize service and product categories, hierarchy, visibility, and ordering.">
        <x-slot:actions>
            @can('categories.create')
                <a href="{{ route('admin.categories.create') }}" class="btn btn-primary">
                    <i class="fa-solid fa-plus me-1"></i>Add Category
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.categories.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="search" class="form-label small fw-medium mb-1">Search</label>
                    <input type="text" name="search" id="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Category name...">
                </div>
                <div class="col-6 col-md-3">
                    <label for="parent_id" class="form-label small fw-medium mb-1">Level / Parent</label>
                    <select name="parent_id" id="parent_id" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        <option value="root" @selected(request('parent_id') === 'root')>Top-Level Only</option>
                        @foreach($parentCategories as $p)
                            <option value="{{ $p->id }}" @selected((string) request('parent_id') === (string) $p->id)>Under: {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="is_active" class="form-label small fw-medium mb-1">Status</label>
                    <select name="is_active" id="is_active" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="1" @selected(request('is_active') === '1')>Active</option>
                        <option value="0" @selected(request('is_active') === '0')>Disabled</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="fa-solid fa-filter me-1"></i>Apply</button>
                    <a href="{{ route('admin.categories.index') }}" class="btn btn-light btn-sm border">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Category</th>
                        <th>Parent</th>
                        <th>Items</th>
                        <th>Featured</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($categories as $category)
                        <tr>
                            <td class="small text-muted">{{ $category->sort_order }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if($category->image_url)
                                        <img src="{{ $category->image_url }}" class="avatar-circle" alt="{{ $category->name }}">
                                    @else
                                        <span class="avatar-circle bg-primary-subtle text-primary"><i class="fa-solid {{ $category->icon ?: 'fa-layer-group' }}"></i></span>
                                    @endif
                                    <div>
                                        <div class="fw-semibold">{{ $category->name }}</div>
                                        <div class="text-meta">{{ $category->slug }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="small">{{ $category->parent?->name ?? 'Top-Level' }}</td>
                            <td class="small">
                                <span class="badge badge-soft-secondary">{{ $category->children_count }} sub</span>
                                <span class="badge badge-soft-info">{{ $category->services_count }} svc</span>
                                <span class="badge badge-soft-primary">{{ $category->products_count }} prod</span>
                            </td>
                            <td>
                                @if($category->is_featured)
                                    <span class="badge badge-soft-warning">Featured</span>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $category->is_active ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                    {{ $category->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @can('categories.edit')
                                        <a href="{{ route('admin.categories.edit', $category) }}" class="btn btn-light border"><i class="fa-regular fa-pen-to-square"></i></a>
                                    @endcan
                                    @can('categories.delete')
                                        <button type="button" class="btn btn-light border text-danger"
                                                data-confirm-action="{{ route('admin.categories.destroy', $category) }}"
                                                data-confirm-method="DELETE"
                                                data-confirm-title="Delete Category"
                                                data-confirm-message="Delete '{{ $category->name }}'? Categories with subcategories, services, or products are protected."
                                                data-confirm-btn="Delete"
                                                data-confirm-btn-class="btn-danger">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No categories found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($categories->hasPages())
            <div class="card-footer">{{ $categories->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
