@extends('layouts.admin')

@section('title', $category->exists ? 'Edit Event Category' : 'Create Event Category')

@section('content')
    <x-admin.page-title :title="$category->exists ? 'Edit Event Category' : 'Create Event Category'" subtitle="Configure category details and images.">
        <x-slot:actions>
            <a href="{{ route('admin.events.categories.index') }}" class="btn btn-light border btn-sm">Back</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="card-body">
            <form action="{{ $category->exists ? route('admin.events.categories.update', $category) : route('admin.events.categories.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @if($category->exists) @method('PUT') @endif

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Category Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $category->name) }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Slug (optional)</label>
                        <input type="text" name="slug" value="{{ old('slug', $category->slug) }}" class="form-control" placeholder="auto-generated if blank">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Description</label>
                        <textarea name="description" rows="3" class="form-control">{{ old('description', $category->description) }}</textarea>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Card Image</label>
                        <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Banner Image</label>
                        <input type="file" name="banner_image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label fw-medium">Display Order</label>
                        <input type="number" name="display_order" value="{{ old('display_order', $category->display_order) }}" min="0" class="form-control">
                    </div>
                    <div class="col-12 col-md-2 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" @checked(old('is_active', $category->is_active))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">Save Category</button>
                </div>
            </form>
        </div>
    </div>
@endsection
