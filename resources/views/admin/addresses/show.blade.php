@extends('layouts.admin')

@section('title', 'Address Details')

@section('content')
    <x-admin.page-title title="Customer Address Details" subtitle="Verified address record and map coordinates.">
        <x-slot:actions>
            <a href="{{ route('admin.addresses.index') }}" class="btn btn-light border btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Addresses
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">Address Metadata</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-4 text-muted">Customer</dt>
                        <dd class="col-8 fw-semibold">{{ $address->user?->name ?? '-' }} ({{ $address->user?->email ?? '-' }})</dd>

                        <dt class="col-4 text-muted">Type</dt>
                        <dd class="col-8">{{ $address->label }} @if($address->is_default)<span class="badge bg-success-subtle text-success ms-1">Default</span>@endif</dd>

                        <dt class="col-4 text-muted">Contact</dt>
                        <dd class="col-8">{{ $address->recipient_name }} &middot; {{ $address->phone }}</dd>

                        <dt class="col-4 text-muted">Address</dt>
                        <dd class="col-8">{{ $address->formatted_address }}</dd>

                        <dt class="col-4 text-muted">Landmark</dt>
                        <dd class="col-8">{{ $address->landmark ?: '-' }}</dd>

                        <dt class="col-4 text-muted">Locality</dt>
                        <dd class="col-8">{{ $address->locality ?: '-' }}</dd>

                        <dt class="col-4 text-muted">Coordinates</dt>
                        <dd class="col-8">{{ $address->latitude && $address->longitude ? "{$address->latitude}, {$address->longitude}" : 'Not captured' }}</dd>

                        <dt class="col-4 text-muted">Place ID</dt>
                        <dd class="col-8 mb-0">{{ $address->place_id ?: '-' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">Map Preview</div>
                <div class="card-body">
                    @if($googleMapsKey && $address->latitude && $address->longitude)
                        <x-location-picker
                            :apiKey="$googleMapsKey"
                            :readonly="true"
                            :showAddressFields="false"
                            :initialLat="$address->latitude"
                            :initialLng="$address->longitude"
                        />
                    @else
                        <div class="alert alert-light border small mb-0">
                            @if(! $address->latitude || ! $address->longitude)
                                No GPS coordinates stored for this address.
                            @else
                                Configure <code>GOOGLE_MAPS_API_KEY</code> in <code>.env</code> to render the interactive map preview.
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
