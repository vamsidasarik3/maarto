@extends('layouts.admin')

@section('title', 'Product Inventory')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Product Inventory']]])
@endsection

@section('content')
    <x-admin.page-title title="Product Inventory" subtitle="Monitor stock levels, low-stock alerts, and adjustment history." />

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.inventory.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Search product or SKU...">
                </div>
                <div class="col-6 col-md-4">
                    <select name="stock_status" class="form-select form-select-sm">
                        <option value="">All Stock Levels</option>
                        <option value="in" @selected(request('stock_status') === 'in')>In Stock (&gt;10)</option>
                        <option value="low" @selected(request('stock_status') === 'low')>Low Stock (1–10)</option>
                        <option value="out" @selected(request('stock_status') === 'out')>Out of Stock (0)</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    <a href="{{ route('admin.inventory.index') }}" class="btn btn-light btn-sm border">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Stock</th>
                                <th>Indicator</th>
                                <th class="text-end">Adjust Stock</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($products as $product)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $product->title }}</div>
                                        <div class="text-meta">{{ $product->sku ?: $product->slug }}</div>
                                    </td>
                                    <td class="fw-bold">{{ $product->stock_qty }}</td>
                                    <td>
                                        @if($product->stock_qty === 0)
                                            <span class="badge badge-soft-danger">Out of Stock</span>
                                        @elseif($product->stock_qty <= 10)
                                            <span class="badge badge-soft-warning">Low Stock</span>
                                        @else
                                            <span class="badge badge-soft-success">In Stock</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @can('inventory.adjust')
                                            <form action="{{ route('admin.inventory.adjust', $product) }}" method="POST" class="d-inline-flex gap-1 align-items-center">
                                                @csrf
                                                <input type="number" name="new_qty" value="{{ $product->stock_qty }}" min="0" class="form-control form-control-sm" style="width: 80px;" required>
                                                <input type="text" name="reason" placeholder="Reason" class="form-control form-control-sm" style="width: 120px;">
                                                <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty-state">No products found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($products->hasPages())
                    <div class="card-footer">{{ $products->links('pagination::bootstrap-5') }}</div>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header">Recent Stock Adjustments</div>
                <div class="p-0">
                    @forelse($adjustments as $adj)
                        <div class="activity-feed-item">
                            <div class="flex-grow-1">
                                <div class="small fw-semibold">{{ $adj->product?->title }}</div>
                                <div class="text-meta">
                                    {{ $adj->previous_qty }} &rarr; {{ $adj->new_qty }} ({{ $adj->change_qty >= 0 ? '+' . $adj->change_qty : $adj->change_qty }})
                                    &middot; {{ $adj->reason }}
                                </div>
                            </div>
                            <span class="text-meta">{{ $adj->created_at?->diffForHumans() }}</span>
                        </div>
                    @empty
                        <div class="empty-state small">No adjustments recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
