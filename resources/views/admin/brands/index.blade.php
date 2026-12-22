@extends('layouts.admin')

@section('title', 'Brands')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Brands']]])
@endsection

@section('content')
    <x-admin.page-title title="Brands" subtitle="Manage product brands and brand logos.">
        <x-slot:actions>
            @can('brands.create')
                <a href="{{ route('admin.brands.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i>Add Brand</a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Brand</th>
                        <th>Products</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($brands as $brand)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $brand->name }}</div>
                                <div class="text-meta">{{ $brand->slug }}</div>
                            </td>
                            <td class="small">{{ $brand->products_count }}</td>
                            <td>
                                <span class="badge {{ $brand->is_active ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                    {{ $brand->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @can('brands.edit')
                                        <a href="{{ route('admin.brands.edit', $brand) }}" class="btn btn-light border"><i class="fa-regular fa-pen-to-square"></i></a>
                                    @endcan
                                    @can('brands.delete')
                                        <button type="button" class="btn btn-light border text-danger"
                                                data-confirm-action="{{ route('admin.brands.destroy', $brand) }}"
                                                data-confirm-method="DELETE"
                                                data-confirm-title="Delete Brand"
                                                data-confirm-message="Delete brand '{{ $brand->name }}'?"
                                                data-confirm-btn="Delete"
                                                data-confirm-btn-class="btn-danger">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty-state">No brands found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($brands->hasPages())
            <div class="card-footer">{{ $brands->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
