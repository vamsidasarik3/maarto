@extends('layouts.admin')

@section('title', 'Application Settings')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Settings']]])
@endsection

@section('content')
    <x-admin.page-title title="Application Settings" subtitle="Configure general, localization, and system preferences stored in the database." />

    @php
        $flat = collect($groupedSettings)->flatten(1)->keyBy('key');
        $val = fn (string $key, $default = '') => old($key, $flat->get($key)?->value ?? $default);
        $canEdit = auth('admin')->user()->can('settings.edit');
    @endphp

    <form action="{{ route('admin.settings.update') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="row g-3">
            {{-- General --}}
            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><i class="fa-solid fa-sliders me-2 text-primary"></i>General</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="app_name" class="form-label fw-medium">Application Name</label>
                            <input type="text" name="app_name" id="app_name" value="{{ $val('app_name', 'Maarto') }}"
                                   class="form-control @error('app_name') is-invalid @enderror" @disabled(! $canEdit)>
                            @error('app_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="app_url" class="form-label fw-medium">Application URL</label>
                            <input type="url" name="app_url" id="app_url" value="{{ $val('app_url') }}"
                                   class="form-control @error('app_url') is-invalid @enderror" @disabled(! $canEdit)>
                            @error('app_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="support_email" class="form-label fw-medium">Support Email</label>
                            <input type="email" name="support_email" id="support_email" value="{{ $val('support_email') }}"
                                   class="form-control @error('support_email') is-invalid @enderror" @disabled(! $canEdit)>
                            @error('support_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="support_phone" class="form-label fw-medium">Support Phone</label>
                            <input type="text" name="support_phone" id="support_phone" value="{{ $val('support_phone') }}"
                                   class="form-control @error('support_phone') is-invalid @enderror" @disabled(! $canEdit)>
                            @error('support_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-0">
                            <label for="default_timezone" class="form-label fw-medium">Default Timezone</label>
                            <select name="default_timezone" id="default_timezone" class="form-select @error('default_timezone') is-invalid @enderror" @disabled(! $canEdit)>
                                @foreach($timezones as $tz)
                                    <option value="{{ $tz }}" @selected($val('default_timezone', 'Asia/Kolkata') === $tz)>{{ $tz }}</option>
                                @endforeach
                            </select>
                            @error('default_timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- Localization & System --}}
            <div class="col-12 col-lg-6">
                <div class="card mb-3">
                    <div class="card-header"><i class="fa-solid fa-globe me-2 text-info"></i>Localization</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label for="default_language" class="form-label fw-medium">Default Language</label>
                                <select name="default_language" id="default_language" class="form-select" @disabled(! $canEdit)>
                                    <option value="en" @selected($val('default_language', 'en') === 'en')>English (en)</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="currency" class="form-label fw-medium">Currency</label>
                                <select name="currency" id="currency" class="form-select" @disabled(! $canEdit)>
                                    @foreach(['INR', 'USD', 'EUR', 'GBP'] as $cur)
                                        <option value="{{ $cur }}" @selected($val('currency', 'INR') === $cur)>{{ $cur }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="date_format" class="form-label fw-medium">Date Format</label>
                                <select name="date_format" id="date_format" class="form-select" @disabled(! $canEdit)>
                                    @foreach(['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'] as $df)
                                        <option value="{{ $df }}" @selected($val('date_format', 'd M Y') === $df)>{{ now()->format($df) }} ({{ $df }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="time_format" class="form-label fw-medium">Time Format</label>
                                <select name="time_format" id="time_format" class="form-select" @disabled(! $canEdit)>
                                    <option value="h:i A" @selected($val('time_format', 'h:i A') === 'h:i A')>12-hour (h:i A)</option>
                                    <option value="H:i" @selected($val('time_format') === 'H:i')>24-hour (H:i)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><i class="fa-solid fa-server me-2 text-warning"></i>System</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label for="default_pagination" class="form-label fw-medium">Default Pagination</label>
                                <input type="number" name="default_pagination" id="default_pagination" min="5" max="100"
                                       value="{{ $val('default_pagination', 15) }}"
                                       class="form-control @error('default_pagination') is-invalid @enderror" @disabled(! $canEdit)>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="file_upload_limit_mb" class="form-label fw-medium">File Upload Limit (MB)</label>
                                <input type="number" name="file_upload_limit_mb" id="file_upload_limit_mb" min="1" max="20"
                                       value="{{ $val('file_upload_limit_mb', 2) }}"
                                       class="form-control @error('file_upload_limit_mb') is-invalid @enderror" @disabled(! $canEdit)>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           name="maintenance_mode" id="maintenance_mode" value="1"
                                           @checked((string) $val('maintenance_mode', '0') === '1')
                                           @disabled(! $canEdit)>
                                    <label class="form-check-label fw-medium" for="maintenance_mode">
                                        Maintenance Mode Indicator
                                    </label>
                                </div>
                                <div class="form-text">Stores a database indicator flag without modifying the <code>.env</code> file.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @can('settings.edit')
            <div class="mt-4">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save Settings
                </button>
            </div>
        @endcan
    </form>
@endsection
