@extends('layouts.admin')

@section('title', 'Hero Media Management')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Homepage Management'],
        ['label' => 'Hero Media Management'],
    ]])
@endsection

@section('content')
    <x-admin.page-title title="Hero Media Management" subtitle="Manage homepage hero videos, rotating gallery images, and playback settings dynamically.">
        <x-slot:actions>
            <a href="{{ route('home') }}" target="_blank" class="btn btn-light border btn-sm">
                <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>View Homepage
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show small" role="alert">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Summary Strip --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small text-muted fw-semibold">Hero Video</div>
                        <div class="h5 fw-bold mb-0 mt-1">
                            @if($settings['hero_video_enabled'] && $activeVideo)
                                <span class="text-success">Active</span>
                            @elseif(! $settings['hero_video_enabled'])
                                <span class="text-muted">Disabled</span>
                            @else
                                <span class="text-warning">No Active Video</span>
                            @endif
                        </div>
                    </div>
                    <span class="badge badge-soft-primary p-3 rounded-3"><i class="fa-solid fa-video fs-5"></i></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small text-muted fw-semibold">Active Gallery Images</div>
                        <div class="h5 fw-bold mb-0 mt-1">{{ $activeImagesCount }} / {{ $settings['hero_gallery_max_active'] }}</div>
                    </div>
                    <span class="badge badge-soft-success p-3 rounded-3"><i class="fa-regular fa-images fs-5"></i></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small text-muted fw-semibold">Transition Style</div>
                        <div class="h6 fw-bold mb-0 mt-1">{{ $transitionStyles[$settings['hero_gallery_transition_style']] ?? 'Focus & Defocus Blur' }}</div>
                    </div>
                    <span class="badge badge-soft-info p-3 rounded-3"><i class="fa-solid fa-wand-magic-sparkles fs-5"></i></span>
                </div>
            </div>
        </div>
    </div>

    {{-- Section Tabs --}}
    <ul class="nav nav-tabs mb-3" id="heroMediaTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="tab-videos-btn" data-bs-toggle="tab" data-bs-target="#tab-videos" type="button" role="tab">
                <i class="fa-solid fa-film me-1"></i>Videos ({{ $videos->count() }})
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="tab-images-btn" data-bs-toggle="tab" data-bs-target="#tab-images" type="button" role="tab">
                <i class="fa-regular fa-images me-1"></i>Gallery Images ({{ $images->count() }})
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="tab-settings-btn" data-bs-toggle="tab" data-bs-target="#tab-settings" type="button" role="tab">
                <i class="fa-solid fa-sliders me-1"></i>Media Settings
            </button>
        </li>
    </ul>

    <div class="tab-content">
        {{-- ================================================================= --}}
        {{-- TAB 1: HERO VIDEOS                                                --}}
        {{-- ================================================================= --}}
        <div class="tab-pane fade show active" id="tab-videos" role="tabpanel">
            <div class="row g-3">
                @can('homepage_sections.create')
                    <div class="col-12 col-lg-4">
                        <div class="card">
                            <div class="card-header fw-semibold"><i class="fa-solid fa-upload me-1"></i>Upload New Video</div>
                            <div class="card-body">
                                <form action="{{ route('admin.hero-media.videos.store') }}" method="POST" enctype="multipart/form-data">
                                    @csrf
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Title *</label>
                                        <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Summer AC Care Video" required>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Description</label>
                                        <input type="text" name="subtitle" class="form-control form-control-sm" placeholder="Internal note">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Video File (MP4 / WebM, max 50MB) *</label>
                                        <input type="file" name="video" accept="video/mp4,video/webm,.mp4,.webm" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Poster Image (optional)</label>
                                        <input type="file" name="poster" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Display Priority (lower shows first)</label>
                                        <input type="number" name="sort_order" value="0" min="0" class="form-control form-control-sm">
                                    </div>
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="vidActiveNew" value="1" checked>
                                        <label class="form-check-label small" for="vidActiveNew">Set as Active</label>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm w-100">
                                        <i class="fa-solid fa-cloud-arrow-up me-1"></i>Upload Video
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endcan

                <div class="col-12 @can('homepage_sections.create') col-lg-8 @endcan">
                    @if($activeVideo && $activeVideo->media_url)
                        <div class="card mb-3 border-success">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span class="fw-semibold"><i class="fa-solid fa-circle-play text-success me-1"></i>Currently Active Hero Video</span>
                                <span class="badge badge-soft-success">LIVE ON HOMEPAGE</span>
                            </div>
                            <div class="card-body">
                                <div class="ratio ratio-16x9 rounded-3 overflow-hidden bg-dark mb-2" style="max-height: 290px;">
                                    <video src="{{ $activeVideo->media_url }}" poster="{{ $activeVideo->poster_url }}" controls muted playsinline preload="metadata" style="object-fit: cover;"></video>
                                </div>
                                <div class="d-flex justify-content-between align-items-center small text-muted">
                                    <span><strong>{{ $activeVideo->title }}</strong> ({{ $activeVideo->formatted_size }})</span>
                                    <span>Priority: {{ $activeVideo->sort_order }}</span>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="card">
                        <div class="card-header fw-semibold">All Uploaded Videos</div>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th>Priority</th>
                                        <th>Video</th>
                                        <th>Size</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($videos as $video)
                                        <tr>
                                            <td class="small fw-semibold">{{ $video->sort_order }}</td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    @if($video->poster_url)
                                                        <img src="{{ $video->poster_url }}" alt="{{ $video->title }}" class="rounded border object-fit-cover" style="width: 64px; height: 38px;">
                                                    @else
                                                        <span class="rounded border bg-dark text-white d-inline-flex align-items-center justify-content-center" style="width: 64px; height: 38px;">
                                                            <i class="fa-solid fa-play small"></i>
                                                        </span>
                                                    @endif
                                                    <div>
                                                        <div class="fw-semibold small">{{ $video->title }}</div>
                                                        <div class="text-meta">{{ $video->subtitle ?: $video->mime_type }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="small text-muted">{{ $video->formatted_size }}</td>
                                            <td>
                                                <span class="badge {{ $video->is_active ? 'badge-soft-success' : 'badge-soft-secondary' }}">
                                                    {{ $video->is_active ? 'Active' : 'Disabled' }}
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <div class="d-inline-flex gap-1">
                                                    @can('homepage_sections.edit')
                                                        <button type="button" class="btn btn-light btn-sm border" data-bs-toggle="modal" data-bs-target="#editVideoModal{{ $video->id }}" title="Edit / Replace">
                                                            <i class="fa-regular fa-pen-to-square"></i>
                                                        </button>
                                                        <form action="{{ route('admin.hero-media.toggle', $video) }}" method="POST">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="btn btn-light btn-sm border" title="{{ $video->is_active ? 'Disable' : 'Enable' }}">
                                                                <i class="fa-solid {{ $video->is_active ? 'fa-toggle-on text-success' : 'fa-toggle-off text-muted' }}"></i>
                                                            </button>
                                                        </form>
                                                    @endcan
                                                    @can('homepage_sections.delete')
                                                        <button type="button" class="btn btn-light btn-sm border text-danger"
                                                                data-confirm-action="{{ route('admin.hero-media.destroy', $video) }}"
                                                                data-confirm-method="DELETE"
                                                                data-confirm-title="Delete Hero Video"
                                                                data-confirm-message="{{ $video->is_active ? 'WARNING: This video is currently ACTIVE on the homepage! Delete ' . $video->title . '?' : 'Delete hero video ' . $video->title . '?' }}"
                                                                data-confirm-btn="Delete"
                                                                data-confirm-btn-class="btn-danger"
                                                                title="Delete">
                                                            <i class="fa-regular fa-trash-can"></i>
                                                        </button>
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>

                                        {{-- Edit / Replace Video Modal --}}
                                        <div class="modal fade" id="editVideoModal{{ $video->id }}" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content">
                                                    <form action="{{ route('admin.hero-media.videos.update', $video) }}" method="POST" enctype="multipart/form-data">
                                                        @csrf
                                                        @method('PUT')
                                                        <div class="modal-header">
                                                            <h5 class="modal-title h6 fw-bold">Edit / Replace Video</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="mb-2">
                                                                <label class="form-label small fw-medium">Title *</label>
                                                                <input type="text" name="title" value="{{ $video->title }}" class="form-control form-control-sm" required>
                                                            </div>
                                                            <div class="mb-2">
                                                                <label class="form-label small fw-medium">Description</label>
                                                                <input type="text" name="subtitle" value="{{ $video->subtitle }}" class="form-control form-control-sm">
                                                            </div>
                                                            <div class="mb-2">
                                                                <label class="form-label small fw-medium">Replace Video (optional, MP4/WebM)</label>
                                                                <input type="file" name="video" accept="video/mp4,video/webm,.mp4,.webm" class="form-control form-control-sm">
                                                            </div>
                                                            <div class="mb-2">
                                                                <label class="form-label small fw-medium">Replace Poster Image (optional)</label>
                                                                <input type="file" name="poster" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                                            </div>
                                                            <div class="mb-2">
                                                                <label class="form-label small fw-medium">Display Priority</label>
                                                                <input type="number" name="sort_order" value="{{ $video->sort_order }}" min="0" class="form-control form-control-sm">
                                                            </div>
                                                            <div class="form-check form-switch">
                                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editVidActive{{ $video->id }}" @checked($video->is_active)>
                                                                <label class="form-check-label small" for="editVidActive{{ $video->id }}">Active</label>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    @empty
                                        <tr><td colspan="5" class="empty-state">No hero videos uploaded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- TAB 2: HERO GALLERY IMAGES                                        --}}
        {{-- ================================================================= --}}
        <div class="tab-pane fade" id="tab-images" role="tabpanel">
            <div class="row g-3">
                @can('homepage_sections.create')
                    <div class="col-12 col-lg-4">
                        <div class="card">
                            <div class="card-header fw-semibold"><i class="fa-solid fa-images me-1"></i>Upload Gallery Images</div>
                            <div class="card-body">
                                <form action="{{ route('admin.hero-media.images.store') }}" method="POST" enctype="multipart/form-data">
                                    @csrf
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Images (Multiple allowed, JPG/PNG/WebP, max 5MB each) *</label>
                                        <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm" multiple required>
                                        <div class="form-text small">Active limit: {{ $activeImagesCount }} / {{ $settings['hero_gallery_max_active'] }}.</div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Caption Title (optional)</label>
                                        <input type="text" name="title" class="form-control form-control-sm" placeholder="Auto-generated from filename if blank">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Subtitle</label>
                                        <input type="text" name="subtitle" class="form-control form-control-sm" placeholder="Short description">
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-7">
                                            <label class="form-label small fw-medium">Badge Tag</label>
                                            <input type="text" name="tag" class="form-control form-control-sm" placeholder="e.g. Services">
                                        </div>
                                        <div class="col-5">
                                            <label class="form-label small fw-medium">Tag Color</label>
                                            <select name="tag_color" class="form-select form-select-sm">
                                                <option value="orange">Orange</option>
                                                <option value="green">Green</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Click Link URL (optional)</label>
                                        <input type="text" name="link_url" class="form-control form-control-sm" placeholder="/browse?type=services">
                                    </div>
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="imgActiveNew" value="1" checked>
                                        <label class="form-check-label small" for="imgActiveNew">Enable Immediately (within active limit)</label>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm w-100">
                                        <i class="fa-solid fa-cloud-arrow-up me-1"></i>Upload Image(s)
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endcan

                <div class="col-12 @can('homepage_sections.create') col-lg-8 @endcan">
                    <div class="row g-3">
                        @forelse($images as $img)
                            <div class="col-12 col-sm-6">
                                <div class="card h-100 {{ $img->is_active ? 'border-success' : '' }}">
                                    <div class="position-relative" style="aspect-ratio: 16 / 10; background: #F1F2F4; overflow: hidden; border-radius: 13px 13px 0 0;">
                                        @if($img->media_url)
                                            <img src="{{ $img->media_url }}" alt="{{ $img->title }}" class="w-100 h-100 object-fit-cover">
                                        @endif
                                        <span class="position-absolute top-0 start-0 m-2 badge {{ $img->is_active ? 'bg-success' : 'bg-secondary' }}">
                                            #{{ $img->sort_order }} · {{ $img->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                        @if($img->tag)
                                            <span class="position-absolute bottom-0 start-0 m-2 badge {{ $img->tag_color === 'green' ? 'bg-success' : 'bg-warning text-dark' }}">
                                                {{ $img->tag }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="card-body py-2 px-3">
                                        <div class="fw-semibold small text-truncate">{{ $img->title }}</div>
                                        <div class="text-meta text-truncate">{{ $img->subtitle ?: ($img->link_url ?: 'No link set') }}</div>
                                    </div>
                                    <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2 px-3">
                                        <span class="text-meta">{{ $img->formatted_size }}</span>
                                        <div class="d-inline-flex gap-1">
                                            @can('homepage_sections.edit')
                                                <button type="button" class="btn btn-light btn-sm border" data-bs-toggle="modal" data-bs-target="#editImgModal{{ $img->id }}" title="Edit / Replace">
                                                    <i class="fa-regular fa-pen-to-square"></i>
                                                </button>
                                                <form action="{{ route('admin.hero-media.toggle', $img) }}" method="POST">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-light btn-sm border" title="{{ $img->is_active ? 'Disable' : 'Enable' }}">
                                                        <i class="fa-solid {{ $img->is_active ? 'fa-toggle-on text-success' : 'fa-toggle-off text-muted' }}"></i>
                                                    </button>
                                                </form>
                                            @endcan
                                            @can('homepage_sections.delete')
                                                <button type="button" class="btn btn-light btn-sm border text-danger"
                                                        data-confirm-action="{{ route('admin.hero-media.destroy', $img) }}"
                                                        data-confirm-method="DELETE"
                                                        data-confirm-title="Delete Gallery Image"
                                                        data-confirm-message="{{ $img->is_active ? 'WARNING: This image is currently ACTIVE in the hero gallery! Delete ' . $img->title . '?' : 'Delete gallery image ' . $img->title . '?' }}"
                                                        data-confirm-btn="Delete"
                                                        data-confirm-btn-class="btn-danger"
                                                        title="Delete">
                                                    <i class="fa-regular fa-trash-can"></i>
                                                </button>
                                            @endcan
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Edit / Replace Image Modal --}}
                            <div class="modal fade" id="editImgModal{{ $img->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <form action="{{ route('admin.hero-media.images.update', $img) }}" method="POST" enctype="multipart/form-data">
                                            @csrf
                                            @method('PUT')
                                            <div class="modal-header">
                                                <h5 class="modal-title h6 fw-bold">Edit / Replace Gallery Image</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="mb-2">
                                                    <label class="form-label small fw-medium">Caption Title *</label>
                                                    <input type="text" name="title" value="{{ $img->title }}" class="form-control form-control-sm" required>
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label small fw-medium">Subtitle</label>
                                                    <input type="text" name="subtitle" value="{{ $img->subtitle }}" class="form-control form-control-sm">
                                                </div>
                                                <div class="row g-2 mb-2">
                                                    <div class="col-7">
                                                        <label class="form-label small fw-medium">Badge Tag</label>
                                                        <input type="text" name="tag" value="{{ $img->tag }}" class="form-control form-control-sm">
                                                    </div>
                                                    <div class="col-5">
                                                        <label class="form-label small fw-medium">Tag Color</label>
                                                        <select name="tag_color" class="form-select form-select-sm">
                                                            <option value="orange" @selected($img->tag_color === 'orange')>Orange</option>
                                                            <option value="green" @selected($img->tag_color === 'green')>Green</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label small fw-medium">Link URL</label>
                                                    <input type="text" name="link_url" value="{{ $img->link_url }}" class="form-control form-control-sm">
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label small fw-medium">Replace Image File (optional)</label>
                                                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label small fw-medium">Display Order / Priority</label>
                                                    <input type="number" name="sort_order" value="{{ $img->sort_order }}" min="0" class="form-control form-control-sm">
                                                </div>
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editImgActive{{ $img->id }}" @checked($img->is_active)>
                                                    <label class="form-check-label small" for="editImgActive{{ $img->id }}">Active</label>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="col-12">
                                <div class="card"><div class="card-body empty-state">No gallery images uploaded yet.</div></div>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- ================================================================= --}}
        {{-- TAB 3: MEDIA SETTINGS                                             --}}
        {{-- ================================================================= --}}
        <div class="tab-pane fade" id="tab-settings" role="tabpanel">
            <div class="card" style="max-width: 920px;">
                <div class="card-header fw-semibold"><i class="fa-solid fa-sliders me-1"></i>Hero Playback, Promotional Banner &amp; Statistics Settings</div>
                <div class="card-body">
                    <form action="{{ route('admin.hero-media.settings.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="hero_stats_present" value="1">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <div class="fw-semibold small mb-2">Hero Video Controls</div>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="hero_video_enabled" value="1" id="s_vid_en" @checked($settings['hero_video_enabled'])>
                                    <label class="form-check-label small" for="s_vid_en">Enable Hero Video</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="hero_video_autoplay" value="1" id="s_vid_auto" @checked($settings['hero_video_autoplay'])>
                                    <label class="form-check-label small" for="s_vid_auto">Autoplay Video</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="hero_video_muted" value="1" id="s_vid_mute" @checked($settings['hero_video_muted'])>
                                    <label class="form-check-label small" for="s_vid_mute">Play Muted by Default</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="hero_video_loop" value="1" id="s_vid_loop" @checked($settings['hero_video_loop'])>
                                    <label class="form-check-label small" for="s_vid_loop">Loop Continuously</label>
                                </div>
                            </div>

                            <div class="col-12 col-md-6">
                                <div class="fw-semibold small mb-2">Gallery / Secondary Image Settings</div>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="hero_gallery_enabled" value="1" id="s_gal_en" @checked($settings['hero_gallery_enabled'])>
                                    <label class="form-check-label small" for="s_gal_en">Enable Image Gallery</label>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-medium">Max Active Images</label>
                                    <input type="number" name="hero_gallery_max_active" min="1" max="12" value="{{ $settings['hero_gallery_max_active'] }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-medium">Rotation Interval (ms)</label>
                                    <input type="number" name="hero_gallery_interval_ms" min="2000" max="15000" step="100" value="{{ $settings['hero_gallery_interval_ms'] }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-medium">Transition Duration (ms)</label>
                                    <input type="number" name="hero_gallery_transition_ms" min="300" max="2500" step="50" value="{{ $settings['hero_gallery_transition_ms'] }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-medium">Transition Style</label>
                                    <select name="hero_gallery_transition_style" class="form-select form-select-sm" required>
                                        @foreach($transitionStyles as $val => $label)
                                            <option value="{{ $val }}" @selected($settings['hero_gallery_transition_style'] === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4">

                        {{-- Right Promotional Banner --}}
                        <div class="row g-3 align-items-start">
                            <div class="col-12 col-md-8">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <div class="fw-semibold small"><i class="fa-solid fa-bullhorn me-1 text-warning"></i>Right Promotional Banner (Hero Split Panel)</div>
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="hero_promo_enabled" value="1" id="s_promo_en" @checked($settings['hero_promo_enabled'])>
                                        <label class="form-check-label small" for="s_promo_en">Enabled</label>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-medium">Heading Line 1 (Orange)</label>
                                        <input type="text" name="hero_promo_heading_primary" value="{{ $settings['hero_promo_heading_primary'] }}" maxlength="60" class="form-control form-control-sm" placeholder="Maarto">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-medium">Heading Line 2 (Dark)</label>
                                        <input type="text" name="hero_promo_heading_secondary" value="{{ $settings['hero_promo_heading_secondary'] }}" maxlength="60" class="form-control form-control-sm" placeholder="Services">
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small fw-medium">Optional Subtitle</label>
                                        <input type="text" name="hero_promo_subtitle" value="{{ $settings['hero_promo_subtitle'] }}" maxlength="160" class="form-control form-control-sm" placeholder="Leave blank for clean minimal look">
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small fw-medium">Banner Link URL</label>
                                        <input type="text" name="hero_promo_link_url" value="{{ $settings['hero_promo_link_url'] }}" maxlength="320" class="form-control form-control-sm" placeholder="/browse?type=services">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small fw-medium">Upload Promotional Image (JPG/PNG/WebP, max 5MB)</label>
                                        <input type="file" name="hero_promo_image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                        <div class="form-text small">Leave empty to keep the current image (defaults to bundled Maarto technician uniform image).</div>
                                        @if(! empty($settings['hero_promo_image']))
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox" name="hero_promo_remove_image" value="1" id="s_promo_rm">
                                                <label class="form-check-label small text-danger" for="s_promo_rm">Reset to default bundled technician image</label>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="border rounded-3 p-2 bg-light text-center">
                                    <div class="small text-muted mb-1 fw-medium">Current Banner Preview</div>
                                    <img src="{{ $promoPreviewUrl }}" alt="Promo Banner Preview" class="img-fluid rounded-2 bg-white" style="max-height: 170px; object-fit: contain;">
                                </div>
                            </div>
                        </div>

                        <hr class="my-4">

                        {{-- Statistics Strip --}}
                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div>
                                    <div class="fw-semibold small"><i class="fa-solid fa-chart-simple me-1 text-success"></i>Homepage Statistics Strip</div>
                                    <div class="text-muted" style="font-size: 0.78rem;">Uses live database counts by default. Choose "Custom Value" only when you want to enter a verified business metric.</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="hero_stats_enabled" value="1" id="s_stats_en" @checked($settings['hero_stats_enabled'])>
                                    <label class="form-check-label small" for="s_stats_en">Show Strip</label>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr class="small text-muted">
                                            <th style="width: 56px;">Show</th>
                                            <th style="width: 72px;">Order</th>
                                            <th>Label</th>
                                            <th>Data Source</th>
                                            <th style="width: 140px;">Custom Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @for($i = 1; $i <= 5; $i++)
                                            <tr>
                                                <td>
                                                    <div class="form-check form-switch mb-0">
                                                        <input class="form-check-input" type="checkbox" name="hero_stat_{{ $i }}_enabled" value="1" @checked($settings["hero_stat_{$i}_enabled"]) aria-label="Show stat {{ $i }}">
                                                    </div>
                                                </td>
                                                <td>
                                                    <input type="number" name="hero_stat_{{ $i }}_sort_order" value="{{ $settings["hero_stat_{$i}_sort_order"] ?? $i }}" min="1" max="99" class="form-control form-control-sm" aria-label="Display order for stat {{ $i }}">
                                                </td>
                                                <td>
                                                    <input type="text" name="hero_stat_{{ $i }}_label" value="{{ $settings["hero_stat_{$i}_label"] }}" maxlength="40" class="form-control form-control-sm" placeholder="Metric label">
                                                </td>
                                                <td>
                                                    <select name="hero_stat_{{ $i }}_source" class="form-select form-select-sm">
                                                        @foreach($statSources as $srcKey => $srcLabel)
                                                            <option value="{{ $srcKey }}" @selected($settings["hero_stat_{$i}_source"] === $srcKey)>{{ $srcLabel }}</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                <td>
                                                    <input type="text" name="hero_stat_{{ $i }}_custom_value" value="{{ $settings["hero_stat_{$i}_custom_value"] }}" maxlength="24" class="form-control form-control-sm" placeholder="If Custom">
                                                </td>
                                            </tr>
                                        @endfor
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        @can('homepage_sections.edit')
                            <div class="mt-4 pt-3 border-top">
                                <button type="submit" class="btn btn-primary btn-sm px-4">
                                    <i class="fa-solid fa-floppy-disk me-1"></i>Save Media Settings
                                </button>
                            </div>
                        @endcan
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
