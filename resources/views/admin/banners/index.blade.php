@extends('layouts.admin')

@section('title', 'Banners')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Banners']]])
@endsection

@section('content')
    <x-admin.page-title title="Homepage Banners" subtitle="Control hero and promotional banners shown on the public homepage.">
        <x-slot:actions>
            @can('banners.create')
                <a href="{{ route('admin.banners.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i>Add Banner</a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Title</th>
                        <th>Placement</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($banners as $banner)
                        <tr>
                            <td class="small text-muted">{{ $banner->sort_order }}</td>
                            <td>
                                <div class="fw-semibold">{{ $banner->title }}</div>
                                <div class="text-meta">{{ $banner->subtitle }}</div>
                            </td>
                            <td><span class="badge badge-soft-info">{{ $banner->placement }}</span></td>
                            <td>
                                <span class="badge {{ $banner->is_active ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                    {{ $banner->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @can('banners.edit')
                                        <a href="{{ route('admin.banners.edit', $banner) }}" class="btn btn-light border"><i class="fa-regular fa-pen-to-square"></i></a>
                                    @endcan
                                    @can('banners.delete')
                                        <button type="button" class="btn btn-light border text-danger"
                                                data-confirm-action="{{ route('admin.banners.destroy', $banner) }}"
                                                data-confirm-method="DELETE"
                                                data-confirm-title="Delete Banner"
                                                data-confirm-message="Delete banner '{{ $banner->title }}'?"
                                                data-confirm-btn="Delete"
                                                data-confirm-btn-class="btn-danger">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-state">No banners found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($banners->hasPages())
            <div class="card-footer">{{ $banners->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
