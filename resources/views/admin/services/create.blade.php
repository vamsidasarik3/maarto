@extends('layouts.admin')

@section('title', isset($service) ? 'Edit Service' : 'Add Service')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Services', 'url' => route('admin.services.index')],
        ['label' => isset($service) ? 'Edit' : 'Create'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="isset($service) ? 'Edit: ' . $service->title : 'Add Service'" subtitle="Configure service details, category, pricing, included features, and add-ons." />

    <form action="{{ isset($service) ? route('admin.services.update', $service) : route('admin.services.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if(isset($service)) @method('PUT') @endif

        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="title" class="form-label fw-medium">Service Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="title" value="{{ old('title', $service->title ?? '') }}" class="form-control @error('title') is-invalid @enderror" required>
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="category_id" class="form-label fw-medium">Category <span class="text-danger">*</span></label>
                        <select name="category_id" id="category_id" class="form-select" required>
                            @foreach($categories as $c)
                                <option value="{{ $c->id }}" @selected((string) old('category_id', $service->category_id ?? '') === (string) $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="subcategory_id" class="form-label fw-medium">Subcategory</label>
                        <select name="subcategory_id" id="subcategory_id" class="form-select">
                            <option value="">None</option>
                            @foreach($subcategories as $sc)
                                <option value="{{ $sc->id }}" @selected((string) old('subcategory_id', $service->subcategory_id ?? '') === (string) $sc->id)>{{ $sc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="starting_price" class="form-label fw-medium">Starting Price (₹) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" name="starting_price" id="starting_price" value="{{ old('starting_price', $service->starting_price ?? '0') }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="duration_minutes" class="form-label fw-medium">Duration (minutes)</label>
                        <input type="number" min="10" name="duration_minutes" id="duration_minutes" value="{{ old('duration_minutes', $service->duration_minutes ?? '60') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="image" class="form-label fw-medium">Service Image <span class="text-muted small">(cropped 720&times;440 WebP)</span></label>
                        <input type="file" name="image" id="image" class="form-control @error('image') is-invalid @enderror" accept="image/jpeg,image/png,image/webp">
                        @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="image_alt" class="form-label fw-medium">Image Alt Text <span class="text-muted small">(required when uploading an image)</span></label>
                        <input type="text" name="image_alt" id="image_alt" value="{{ old('image_alt', $service->image_alt ?? '') }}" class="form-control @error('image_alt') is-invalid @enderror" placeholder="e.g. Technician servicing a split AC unit">
                        @error('image_alt')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="short_description" class="form-label fw-medium">Short Description</label>
                        <input type="text" name="short_description" id="short_description" value="{{ old('short_description', $service->short_description ?? '') }}" class="form-control">
                    </div>
                    <div class="col-12">
                        <label for="description" class="form-label fw-medium">Full Description</label>
                        <textarea name="description" id="description" rows="4" class="form-control">{{ old('description', $service->description ?? '') }}</textarea>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="features_text" class="form-label fw-medium">Included Features <span class="text-muted small">(one per line)</span></label>
                        <textarea name="features_text" id="features_text" rows="3" class="form-control">{{ old('features_text', isset($service) && is_array($service->included_features) ? implode("\n", $service->included_features) : '') }}</textarea>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="addons_text" class="form-label fw-medium">Optional Add-ons <span class="text-muted small">(one per line)</span></label>
                        <textarea name="addons_text" id="addons_text" rows="3" class="form-control">{{ old('addons_text', isset($service) && is_array($service->addons) ? implode("\n", $service->addons) : '') }}</textarea>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-4 pt-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $service->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_featured" id="is_featured" value="1" @checked(old('is_featured', $service->is_featured ?? false))>
                            <label class="form-check-label" for="is_featured">Featured</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_trending" id="is_trending" value="1" @checked(old('is_trending', $service->is_trending ?? false))>
                            <label class="form-check-label" for="is_trending">Trending</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Service</button>
            <a href="{{ route('admin.services.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
