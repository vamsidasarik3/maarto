@extends('layouts.admin')

@section('title', isset($banner) ? 'Edit Banner' : 'Add Banner')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Banners', 'url' => route('admin.banners.index')],
        ['label' => isset($banner) ? 'Edit' : 'Create'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="isset($banner) ? 'Edit Banner' : 'Add Banner'" subtitle="Configure banner copy, placement, and CTA link." />

    <form action="{{ isset($banner) ? route('admin.banners.update', $banner) : route('admin.banners.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if(isset($banner)) @method('PUT') @endif
        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="title" class="form-label fw-medium">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="title" value="{{ old('title', $banner->title ?? '') }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="placement" class="form-label fw-medium">Placement</label>
                        <select name="placement" id="placement" class="form-select">
                            <option value="homepage_hero" @selected(old('placement', $banner->placement ?? '') === 'homepage_hero')>Homepage Hero</option>
                            <option value="homepage_promo" @selected(old('placement', $banner->placement ?? '') === 'homepage_promo')>Homepage Promo</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="sort_order" class="form-label fw-medium">Sort Order</label>
                        <input type="number" name="sort_order" id="sort_order" value="{{ old('sort_order', $banner->sort_order ?? 0) }}" class="form-control">
                    </div>
                    <div class="col-12">
                        <label for="subtitle" class="form-label fw-medium">Subtitle</label>
                        <input type="text" name="subtitle" id="subtitle" value="{{ old('subtitle', $banner->subtitle ?? '') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="cta_text" class="form-label fw-medium">CTA Button Text</label>
                        <input type="text" name="cta_text" id="cta_text" value="{{ old('cta_text', $banner->cta_text ?? '') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="cta_url" class="form-label fw-medium">CTA URL</label>
                        <input type="text" name="cta_url" id="cta_url" value="{{ old('cta_url', $banner->cta_url ?? '/browse') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="image" class="form-label fw-medium">Banner Image</label>
                        <input type="file" name="image" id="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $banner->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save Banner</button>
            <a href="{{ route('admin.banners.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
