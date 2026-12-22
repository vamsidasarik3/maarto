@extends('layouts.admin')

@section('title', 'Products')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Products']]])
@endsection

@section('content')
    <x-admin.page-title title="Products" subtitle="Manage product listings, pricing, inventory, and visibility.">
        <x-slot:actions>
            @can('products.create')
                <a href="{{ route('admin.products.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i>Add Product</a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.products.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Search product title or SKU...">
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
                    <a href="{{ route('admin.products.index') }}" class="btn btn-light btn-sm border">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Rating</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $product)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $product->title }}</div>
                                <div class="text-meta">{{ $product->sku ?: $product->slug }}</div>
                            </td>
                            <td class="small">{{ $product->category?->name }}{{ $product->subcategory ? ' / ' . $product->subcategory->name : '' }}</td>
                            <td class="fw-semibold">₹{{ number_format((float) $product->price, 2) }}</td>
                            <td class="small">{{ $product->stock_qty }}</td>
                            <td class="small">{{ number_format((float) $product->rating_avg, 1) }} ({{ $product->rating_count }})</td>
                            <td>
                                <span class="badge {{ $product->is_active ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                    {{ $product->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @can('products.edit')
                                        <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-light border"><i class="fa-regular fa-pen-to-square"></i></a>
                                    @endcan
                                    @can('products.delete')
                                        <button type="button" class="btn btn-light border text-danger"
                                                data-confirm-action="{{ route('admin.products.destroy', $product) }}"
                                                data-confirm-method="DELETE"
                                                data-confirm-title="Delete Product"
                                                data-confirm-message="Delete '{{ $product->title }}'?"
                                                data-confirm-btn="Delete"
                                                data-confirm-btn-class="btn-danger">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No products found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($products->hasPages())
            <div class="card-footer">{{ $products->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
