@extends('layouts.admin')

@section('title', isset($product) ? 'Edit Product' : 'Add Product')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Products', 'url' => route('admin.products.index')],
        ['label' => isset($product) ? 'Edit' : 'Create'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="isset($product) ? 'Edit: ' . $product->title : 'Add Product'" subtitle="Configure product details, category, pricing, stock, specifications, and variants." />

    <form action="{{ isset($product) ? route('admin.products.update', $product) : route('admin.products.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if(isset($product)) @method('PUT') @endif

        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="title" class="form-label fw-medium">Product Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="title" value="{{ old('title', $product->title ?? '') }}" class="form-control @error('title') is-invalid @enderror" required>
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="category_id" class="form-label fw-medium">Category <span class="text-danger">*</span></label>
                        <select name="category_id" id="category_id" class="form-select" required>
                            @foreach($categories as $c)
                                <option value="{{ $c->id }}" @selected((string) old('category_id', $product->category_id ?? '') === (string) $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="subcategory_id" class="form-label fw-medium">Subcategory</label>
                        <select name="subcategory_id" id="subcategory_id" class="form-select">
                            <option value="">None</option>
                            @foreach($subcategories as $sc)
                                <option value="{{ $sc->id }}" @selected((string) old('subcategory_id', $product->subcategory_id ?? '') === (string) $sc->id)>{{ $sc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="brand_id" class="form-label fw-medium">Brand</label>
                        <select name="brand_id" id="brand_id" class="form-select">
                            <option value="">None</option>
                            @foreach(($brands ?? []) as $brand)
                                <option value="{{ $brand->id }}" @selected((string) old('brand_id', $product->brand_id ?? '') === (string) $brand->id)>{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="sku" class="form-label fw-medium">SKU</label>
                        <input type="text" name="sku" id="sku" value="{{ old('sku', $product->sku ?? '') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="price" class="form-label fw-medium">Price (₹) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" name="price" id="price" value="{{ old('price', $product->price ?? '0') }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="compare_at_price" class="form-label fw-medium">Compare Price (₹)</label>
                        <input type="number" step="0.01" min="0" name="compare_at_price" id="compare_at_price" value="{{ old('compare_at_price', $product->compare_at_price ?? '') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="stock_qty" class="form-label fw-medium">Stock Qty <span class="text-danger">*</span></label>
                        <input type="number" min="0" name="stock_qty" id="stock_qty" value="{{ old('stock_qty', $product->stock_qty ?? 10) }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="short_description" class="form-label fw-medium">Short Description</label>
                        <input type="text" name="short_description" id="short_description" value="{{ old('short_description', $product->short_description ?? '') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="image" class="form-label fw-medium">Product Image</label>
                        <input type="file" name="image" id="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12">
                        <label for="description" class="form-label fw-medium">Full Description</label>
                        <textarea name="description" id="description" rows="4" class="form-control">{{ old('description', $product->description ?? '') }}</textarea>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="specifications_text" class="form-label fw-medium">Specifications <span class="text-muted small">(one per line)</span></label>
                        <textarea name="specifications_text" id="specifications_text" rows="3" class="form-control">{{ old('specifications_text', isset($product) && is_array($product->specifications) ? implode("\n", $product->specifications) : '') }}</textarea>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="variants_text" class="form-label fw-medium">Variants <span class="text-muted small">(one per line)</span></label>
                        <textarea name="variants_text" id="variants_text" rows="3" class="form-control">{{ old('variants_text', isset($product) && is_array($product->variants) ? implode("\n", $product->variants) : '') }}</textarea>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-4 pt-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $product->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_featured" id="is_featured" value="1" @checked(old('is_featured', $product->is_featured ?? false))>
                            <label class="form-check-label" for="is_featured">Featured</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_trending" id="is_trending" value="1" @checked(old('is_trending', $product->is_trending ?? false))>
                            <label class="form-check-label" for="is_trending">Trending</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_recommended" id="is_recommended" value="1" @checked(old('is_recommended', $product->is_recommended ?? false))>
                            <label class="form-check-label" for="is_recommended">Recommended</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_new_arrival" id="is_new_arrival" value="1" @checked(old('is_new_arrival', $product->is_new_arrival ?? false))>
                            <label class="form-check-label" for="is_new_arrival">New Arrival</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Product</button>
            <a href="{{ route('admin.products.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
