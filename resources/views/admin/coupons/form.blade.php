@extends('layouts.admin')

@section('title', $coupon->exists ? 'Edit Coupon' : 'Create Coupon')

@section('content')
    <x-admin.page-title :title="$coupon->exists ? 'Edit Coupon ' . $coupon->code : 'Create Coupon'" subtitle="Configure discount value, usage limits, and eligibility restrictions.">
        <x-slot:actions>
            <a href="{{ route('admin.coupons.index') }}" class="btn btn-light border btn-sm">Back</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="card-body">
            <form action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" method="POST">
                @csrf
                @if($coupon->exists) @method('PUT') @endif

                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Coupon Code <span class="text-danger">*</span></label>
                        <input type="text" name="code" value="{{ old('code', $coupon->code) }}" class="form-control text-uppercase" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Discount Type</label>
                        <select name="type" class="form-select" required>
                            <option value="percent" @selected(old('type', $coupon->type) === 'percent')>Percentage (%)</option>
                            <option value="fixed" @selected(old('type', $coupon->type) === 'fixed')>Fixed Amount (₹)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Discount Value <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" name="value" value="{{ old('value', $coupon->value) }}" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-medium">Minimum Order (₹)</label>
                        <input type="number" step="0.01" min="0" name="min_order_amount" value="{{ old('min_order_amount', $coupon->min_order_amount ?? 0) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-medium">Max Discount Cap (₹)</label>
                        <input type="number" step="0.01" min="0" name="max_discount_amount" value="{{ old('max_discount_amount', $coupon->max_discount_amount) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-medium">Total Usage Limit</label>
                        <input type="number" min="1" name="usage_limit" value="{{ old('usage_limit', $coupon->usage_limit) }}" class="form-control" placeholder="Unlimited">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-medium">Per-Customer Limit</label>
                        <input type="number" min="1" name="per_user_limit" value="{{ old('per_user_limit', $coupon->per_user_limit) }}" class="form-control" placeholder="Unlimited">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Start Date</label>
                        <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $coupon->starts_at?->format('Y-m-d\TH:i')) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-medium">Expiry Date</label>
                        <input type="datetime-local" name="expires_at" value="{{ old('expires_at', $coupon->expires_at?->format('Y-m-d\TH:i')) }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" @checked(old('is_active', $coupon->is_active))>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Restrict to Categories (optional)</label>
                        <select name="applicable_category_ids[]" class="form-select" multiple size="4">
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(in_array($cat->id, old('applicable_category_ids', $coupon->applicable_category_ids ?? [])))>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-medium">Restrict to Products (optional)</label>
                        <select name="applicable_product_ids[]" class="form-select" multiple size="4">
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}" @selected(in_array($prod->id, old('applicable_product_ids', $coupon->applicable_product_ids ?? [])))>{{ $prod->title }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">Save Coupon</button>
                </div>
            </form>
        </div>
    </div>
@endsection
