@extends('layouts.admin')

@section('title', 'Notification Templates')

@section('content')
    <x-admin.page-title title="Notification Templates" subtitle="Enable, disable, or customize customer notification templates safely using literal placeholders.">
        <x-slot:actions>
            <a href="{{ route('admin.notifications.index') }}" class="btn btn-light border btn-sm">Back to Logs</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-3">
        @foreach($templates as $tpl)
            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span class="fw-semibold small font-monospace">{{ $tpl->event_type }}</span>
                        <span class="badge text-bg-light border text-uppercase">{{ $tpl->channel }}</span>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('admin.notifications.templates.update', $tpl) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Title</label>
                                <input type="text" name="title" value="{{ $tpl->title }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Message</label>
                                <textarea name="message" rows="2" class="form-control form-control-sm" required>{{ $tpl->message }}</textarea>
                                @if(!empty($tpl->placeholders))
                                    <div class="form-text">
                                        Placeholders:
                                        @foreach($tpl->placeholders as $ph)
                                            <code>{{ '{' . $ph . '}' }}</code>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="tpl_{{ $tpl->id }}" @checked($tpl->is_enabled)>
                                    <label class="form-check-label small" for="tpl_{{ $tpl->id }}">Enabled</label>
                                </div>
                                @can('settings.edit')
                                    <button type="submit" class="btn btn-primary btn-sm">Save Template</button>
                                @endcan
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
