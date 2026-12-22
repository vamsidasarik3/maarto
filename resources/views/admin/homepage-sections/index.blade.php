@extends('layouts.admin')

@section('title', 'Homepage Sections')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Homepage Sections']]])
@endsection

@section('content')
    <x-admin.page-title title="Homepage Sections" subtitle="Manage dynamic storefront sections, titles, ordering, and visibility." />

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header">Add Section</div>
                <div class="card-body">
                    <form action="{{ route('admin.homepage-sections.store') }}" method="POST">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small fw-medium">Section Title *</label>
                            <input type="text" name="title" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-medium">Section Type *</label>
                            <select name="type" class="form-select form-select-sm" required>
                                <option value="featured_categories">Featured Categories</option>
                                <option value="featured_services">Featured Services</option>
                                <option value="featured_products">Featured Products</option>
                                <option value="trending">Trending</option>
                                <option value="recommended">Recommended</option>
                                <option value="new_arrivals">New Arrivals</option>
                                <option value="reviews">Customer Reviews</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-medium">Subtitle</label>
                            <input type="text" name="subtitle" class="form-control form-control-sm">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Sort Order</label>
                            <input type="number" name="sort_order" value="0" min="0" class="form-control form-control-sm">
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="is_active" id="sec_active" value="1" checked>
                            <label class="form-check-label small" for="sec_active">Active</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100">Add Section</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($sections as $section)
                                <tr>
                                    <td class="small">{{ $section->sort_order }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $section->title }}</div>
                                        <div class="text-meta">{{ $section->subtitle }}</div>
                                    </td>
                                    <td><span class="badge badge-soft-info">{{ $section->type }}</span></td>
                                    <td>
                                        <span class="badge {{ $section->is_active ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                            {{ $section->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        @can('homepage_sections.delete')
                                            <form action="{{ route('admin.homepage-sections.destroy', $section) }}" method="POST" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-light btn-sm border text-danger"><i class="fa-regular fa-trash-can"></i></button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="empty-state">No custom homepage sections added yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
