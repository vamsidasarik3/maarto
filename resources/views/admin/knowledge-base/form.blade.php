@extends('layouts.admin')

@section('title', $entry->exists ? 'Edit Knowledge Entry' : 'Add Knowledge Entry')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 fw-bold mb-0">{{ $entry->exists ? 'Edit Knowledge Entry' : 'Add Knowledge Entry' }}</h1>
    <a href="{{ route('admin.knowledge-base.index') }}" class="btn btn-outline-secondary btn-sm">Back to List</a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ $entry->exists ? route('admin.knowledge-base.update', $entry) : route('admin.knowledge-base.store') }}">
            @csrf
            @if($entry->exists)
                @method('PUT')
            @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Category <span class="text-danger">*</span></label>
                    <select name="category" class="form-select @error('category') is-invalid @enderror" required>
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $entry->category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Language <span class="text-danger">*</span></label>
                    <select name="language" class="form-select" required>
                        <option value="en-IN" @selected(old('language', $entry->language) === 'en-IN')>English (en-IN)</option>
                        <option value="hi-IN" @selected(old('language', $entry->language) === 'hi-IN')>Hindi (hi-IN)</option>
                        <option value="te-IN" @selected(old('language', $entry->language) === 'te-IN')>Telugu (te-IN)</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Sort Order</label>
                    <input type="number" name="sort_order" value="{{ old('sort_order', $entry->sort_order ?? 0) }}" class="form-control" min="0">
                </div>

                <div class="col-md-7">
                    <label class="form-label">Title <span class="text-danger">*</span></label>
                    <input type="text" name="title" value="{{ old('title', $entry->title) }}" class="form-control @error('title') is-invalid @enderror" required maxlength="180">
                </div>

                <div class="col-md-5">
                    <label class="form-label">Slug (optional)</label>
                    <input type="text" name="slug" value="{{ old('slug', $entry->slug) }}" class="form-control" maxlength="180" placeholder="auto-generated from title">
                </div>

                <div class="col-12">
                    <label class="form-label">Answer / Policy Content <span class="text-danger">*</span></label>
                    <textarea name="content" rows="5" class="form-control @error('content') is-invalid @enderror" required maxlength="4000">{{ old('content', $entry->content) }}</textarea>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Keywords (comma separated)</label>
                    <input type="text" name="keywords_text" value="{{ old('keywords_text', implode(', ', $entry->keywords ?? [])) }}" class="form-control" placeholder="refund, cancel, payment">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Source Page URL (optional relative path)</label>
                    <input type="text" name="source_url" value="{{ old('source_url', $entry->source_url) }}" class="form-control" placeholder="/refund-policy">
                </div>

                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="kbActive" name="is_active" value="1" @checked(old('is_active', $entry->is_active))>
                        <label class="form-check-label" for="kbActive">Active (available to AI Assistant)</label>
                    </div>
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $entry->exists ? 'Save Changes' : 'Create Entry' }}</button>
                <a href="{{ route('admin.knowledge-base.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
