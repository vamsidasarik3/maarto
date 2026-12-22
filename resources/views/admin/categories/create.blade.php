@extends('layouts.admin')

@section('title', isset($category) ? 'Edit Category' : 'Add Category')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Categories', 'url' => route('admin.categories.index')],
        ['label' => isset($category) ? 'Edit' : 'Create'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="isset($category) ? 'Edit: ' . $category->name : 'Add Category'" subtitle="Configure category details, parent subcategory relationship, ordering, and image." />

    <form action="{{ isset($category) ? route('admin.categories.update', $category) : route('admin.categories.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if(isset($category)) @method('PUT') @endif

        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="name" class="form-label fw-medium">Category Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="name" value="{{ old('name', $category->name ?? '') }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="parent_id" class="form-label fw-medium">Parent Category <span class="text-muted small">(optional for subcategory)</span></label>
                        <select name="parent_id" id="parent_id" class="form-select @error('parent_id') is-invalid @enderror">
                            <option value="">None (Top-Level Category)</option>
                            @foreach($parentCategories as $p)
                                <option value="{{ $p->id }}" @selected((string) old('parent_id', $category->parent_id ?? '') === (string) $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                        @error('parent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="slug" class="form-label fw-medium">Slug</label>
                        <input type="text" name="slug" id="slug" value="{{ old('slug', $category->slug ?? '') }}" class="form-control @error('slug') is-invalid @enderror" placeholder="auto-generated-if-empty">
                        @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="icon" class="form-label fw-medium">Font Awesome Icon</label>
                        <input type="text" name="icon" id="icon" value="{{ old('icon', $category->icon ?? 'fa-layer-group') }}" class="form-control" placeholder="fa-broom">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="sort_order" class="form-label fw-medium">Sort Order</label>
                        <input type="number" name="sort_order" id="sort_order" min="0" value="{{ old('sort_order', $category->sort_order ?? 0) }}" class="form-control">
                    </div>
                    <div class="col-12">
                        <label for="description" class="form-label fw-medium">Description</label>
                        <textarea name="description" id="description" rows="3" class="form-control">{{ old('description', $category->description ?? '') }}</textarea>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="image" class="form-label fw-medium">Category Image <span class="text-muted small">(auto-cropped to 720&times;800 WebP cut-out)</span></label>
                        <input type="file" name="image" id="image" class="form-control @error('image') is-invalid @enderror" accept="image/jpeg,image/png,image/webp">
                        @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="mt-2">
                            <label for="image_alt" class="form-label small fw-medium mb-1">Image Alt Text <span class="text-muted">(required when uploading an image)</span></label>
                            <input type="text" name="image_alt" id="image_alt" value="{{ old('image_alt', $category->image_alt ?? '') }}" class="form-control form-control-sm @error('image_alt') is-invalid @enderror" placeholder="e.g. Home cleaning technician with vacuum">
                            @error('image_alt')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        @if(isset($category) && $category->image_url)
                            <div class="d-flex align-items-center gap-3 mt-2">
                                <img src="{{ $category->image_url }}" alt="{{ $category->name }}" class="rounded border" style="width:48px;height:48px;object-fit:cover;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="remove_image" id="remove_image" value="1">
                                    <label class="form-check-label small text-danger" for="remove_image">Remove current image</label>
                                </div>
                            </div>
                        @endif
                    </div>
                    <div class="col-12 col-md-6 d-flex align-items-end gap-4 pb-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $category->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_featured" id="is_featured" value="1" @checked(old('is_featured', $category->is_featured ?? false))>
                            <label class="form-check-label" for="is_featured">Featured on Homepage</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Category</button>
            <a href="{{ route('admin.categories.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
