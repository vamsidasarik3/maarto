@extends('layouts.admin')

@section('title', 'Edit Customer')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Customers', 'url' => route('admin.customers.index')],
        ['label' => $customer->name, 'url' => route('admin.customers.show', $customer)],
        ['label' => 'Edit'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="'Edit: ' . $customer->name" subtitle="Update customer account details and status.">
        <x-slot:actions>
            <a href="{{ route('admin.customers.show', $customer) }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Details
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <form action="{{ route('admin.customers.update', $customer) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <div class="row g-3">
            <div class="col-12 col-lg-8">
                <div class="card">
                    <div class="card-header">Customer Account Details</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" value="{{ old('name', $customer->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email', $customer->email) }}"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                <div class="form-text">Changing the email resets verification and sends a new link.</div>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label fw-medium">Mobile Number</label>
                                <input type="text" name="phone" id="phone" value="{{ old('phone', $customer->phone) }}"
                                       class="form-control @error('phone') is-invalid @enderror">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="status" class="form-label fw-medium">Account Status <span class="text-danger">*</span></label>
                                <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
                                    <option value="active" @selected(old('status', $customer->status) === 'active')>Active</option>
                                    <option value="inactive" @selected(old('status', $customer->status) === 'inactive')>Inactive</option>
                                    <option value="suspended" @selected(old('status', $customer->status) === 'suspended')>Suspended</option>
                                </select>
                                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <p class="small text-muted mt-3 mb-0">
                            <i class="fa-solid fa-circle-info me-1"></i>
                            Registration Method: <strong>{{ $customer->auth_provider === 'google' ? 'Google' : 'Email & Password' }}</strong>.
                            OAuth credentials cannot be modified here.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="card">
                    <div class="card-header">Profile Image</div>
                    <div class="card-body text-center">
                        <img src="{{ $customer->avatar_url }}" id="customerEditPreview"
                             class="avatar-circle avatar-lg mb-3 border" alt="{{ $customer->name }}">
                        <input type="file" name="profile_image" id="profile_image"
                               class="form-control form-control-sm image-preview-input @error('profile_image') is-invalid @enderror"
                               accept="image/jpeg,image/png,image/webp" data-preview-target="#customerEditPreview">
                        <div class="form-text">Leave empty to keep the current image.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Changes
            </button>
            <a href="{{ route('admin.customers.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
