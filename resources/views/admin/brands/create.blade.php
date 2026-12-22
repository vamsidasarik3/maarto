@extends('layouts.admin')

@section('title', isset($brand) ? 'Edit Brand' : 'Add Brand')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Brands', 'url' => route('admin.brands.index')],
        ['label' => isset($brand) ? 'Edit' : 'Create'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="isset($brand) ? 'Edit: ' . $brand->name : 'Add Brand'" subtitle="Configure brand details and status." />

    <form action="{{ isset($brand) ? route('admin.brands.update', $brand) : route('admin.brands.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if(isset($brand)) @method('PUT') @endif

        <div class="card card--narrow">
            <div class="card-body">
                <div class="mb-3">
                    <label for="name" class="form-label fw-medium">Brand Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="name" value="{{ old('name', $brand->name ?? '') }}" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label for="slug" class="form-label fw-medium">Slug</label>
                    <input type="text" name="slug" id="slug" value="{{ old('slug', $brand->slug ?? '') }}" class="form-control">
                </div>
                <div class="mb-3">
                    <label for="description" class="form-label fw-medium">Description</label>
                    <textarea name="description" id="description" rows="3" class="form-control">{{ old('description', $brand->description ?? '') }}</textarea>
                </div>
                <div class="mb-3">
                    <label for="logo" class="form-label fw-medium">Brand Logo</label>
                    <input type="file" name="logo" id="logo" class="form-control" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $brand->is_active ?? true))>
                    <label class="form-check-label" for="is_active">Active</label>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Save Brand</button>
                    <a href="{{ route('admin.brands.index') }}" class="btn btn-light border">Cancel</a>
                </div>
            </div>
        </div>
    </form>
@endsection
