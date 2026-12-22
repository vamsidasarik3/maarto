@extends('layouts.admin')

@section('title', $banner->exists ? 'Edit Event Banner' : 'Create Event Banner')

@section('content')
    <x-admin.page-title :title="$banner->exists ? 'Edit Event Banner' : 'Create Event Banner'" subtitle="Configure banner copy, images, links, and schedule.">
        <x-slot:actions>
            <a href="{{ route('admin.events.banners.index') }}" class="btn btn-light border btn-sm">Back</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="card-body">
            <form action="{{ $banner->exists ? route('admin.events.banners.update', $banner) : route('admin.events.banners.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @if($banner->exists) @method('PUT') @endif

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" value="{{ old('title', $banner->title) }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Subtitle</label>
                        <input type="text" name="subtitle" value="{{ old('subtitle', $banner->subtitle) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Button Text</label>
                        <input type="text" name="button_text" value="{{ old('button_text', $banner->button_text) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-8">
                        <label class="form-label fw-medium">Button Link</label>
                        <input type="text" name="button_link" value="{{ old('button_link', $banner->button_link) }}" class="form-control" placeholder="/events/birthday-party">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Desktop Image</label>
                        <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Mobile Image</label>
                        <input type="file" name="mobile_image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Display Order</label>
                        <input type="number" name="display_order" value="{{ old('display_order', $banner->display_order) }}" min="0" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Start Date</label>
                        <input type="date" name="start_date" value="{{ old('start_date', optional($banner->start_date)->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">End Date</label>
                        <input type="date" name="end_date" value="{{ old('end_date', optional($banner->end_date)->format('Y-m-d')) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" @checked(old('is_active', $banner->is_active))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">Save Banner</button>
                </div>
            </form>
        </div>
    </div>
@endsection
