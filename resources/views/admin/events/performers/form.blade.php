@extends('layouts.admin')

@section('title', $performer->exists ? 'Edit Performer' : 'Create Performer')

@section('content')
    <x-admin.page-title :title="$performer->exists ? 'Edit Performer' : 'Create Performer'" subtitle="Configure performer act details and image.">
        <x-slot:actions>
            <a href="{{ route('admin.events.performers.index') }}" class="btn btn-light border btn-sm">Back</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="card-body">
            <form action="{{ $performer->exists ? route('admin.events.performers.update', $performer) : route('admin.events.performers.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @if($performer->exists) @method('PUT') @endif

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Performer Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $performer->name) }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Act Type Label (e.g. Magician, Singer, DJ)</label>
                        <input type="text" name="category_label" value="{{ old('category_label', $performer->category_label) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Event Category</label>
                        <select name="event_category_id" class="form-select">
                            <option value="">All Categories</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('event_category_id', $performer->event_category_id) == $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Internal Reference Starting Price (₹)</label>
                        <input type="number" name="starting_price" value="{{ old('starting_price', $performer->starting_price) }}" min="0" step="0.01" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-medium">Description</label>
                        <textarea name="description" rows="3" class="form-control">{{ old('description', $performer->description) }}</textarea>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Performer Image</label>
                        <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-medium">Display Order</label>
                        <input type="number" name="display_order" value="{{ old('display_order', $performer->display_order) }}" min="0" class="form-control">
                    </div>
                    <div class="col-12 col-md-3 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" @checked(old('is_active', $performer->is_active))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">Save Performer</button>
                </div>
            </form>
        </div>
    </div>
@endsection
