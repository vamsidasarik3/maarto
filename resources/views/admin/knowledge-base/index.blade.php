@extends('layouts.admin')

@section('title', 'AI Knowledge Base')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">AI Assistant Knowledge Base</h1>
        <p class="text-muted small mb-0">Manage FAQs, policies, delivery rules, booking guidelines, and support details used by the Maarto Voice Assistant.</p>
    </div>
    @can('voice_assistant.manage')
        <a href="{{ route('admin.knowledge-base.create') }}" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i>Add Knowledge Entry
        </a>
    @endcan
</div>

<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('admin.knowledge-base.index') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search title or content...">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    @foreach($categories as $key => $label)
                        <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-success btn-sm flex-grow-1">Filter</button>
                <a href="{{ route('admin.knowledge-base.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Language</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $entry->title }}</div>
                            <div class="small text-muted text-truncate" style="max-width: 380px;">{{ $entry->content }}</div>
                        </td>
                        <td><span class="badge badge-maarto-green">{{ $entry->category_label }}</span></td>
                        <td class="small">{{ $entry->language }}</td>
                        <td>
                            @if($entry->is_active)
                                <span class="badge bg-success-subtle text-success">Active</span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                            @endif
                        </td>
                        <td class="small text-muted">{{ $entry->updated_at?->format('d M Y') }}</td>
                        <td class="text-end">
                            @can('voice_assistant.manage')
                                <a href="{{ route('admin.knowledge-base.edit', $entry) }}" class="btn btn-sm btn-outline-primary me-1">Edit</a>
                                <form method="POST" action="{{ route('admin.knowledge-base.destroy', $entry) }}" class="d-inline" onsubmit="return confirm('Delete this knowledge entry?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">No knowledge entries found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($entries->hasPages())
        <div class="card-footer">{{ $entries->links() }}</div>
    @endif
</div>
@endsection
