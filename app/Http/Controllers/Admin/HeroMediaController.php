<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HeroMediaItem;
use App\Services\Admin\ActivityLogService;
use App\Services\HeroMediaSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HeroMediaController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(): View
    {
        $videos = HeroMediaItem::videos()->ordered()->get();
        $images = HeroMediaItem::images()->ordered()->get();
        $settings = HeroMediaSettings::get();
        $activeVideo = $videos->firstWhere('is_active', true);
        $activeImagesCount = $images->where('is_active', true)->count();

        return view('admin.hero-media.index', [
            'videos' => $videos,
            'images' => $images,
            'settings' => $settings,
            'activeVideo' => $activeVideo,
            'activeImagesCount' => $activeImagesCount,
            'transitionStyles' => HeroMediaSettings::TRANSITION_STYLES,
        ]);
    }

    public function storeVideo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:260'],
            'video' => ['required', 'file', 'mimes:mp4,webm', 'mimetypes:video/mp4,video/webm', 'max:51200'],
            'poster' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'video.mimes' => 'Only MP4 and WebM video formats are supported.',
            'video.max' => 'Video file size must not exceed 50 MB.',
        ]);

        $videoFile = $request->file('video');
        $videoPath = $videoFile->store('hero-media/videos', 'public');
        $posterPath = $request->hasFile('poster')
            ? $request->file('poster')->store('hero-media/posters', 'public')
            : null;

        $item = HeroMediaItem::create([
            'media_type' => 'video',
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'file_path' => $videoPath,
            'poster_path' => $posterPath,
            'mime_type' => $videoFile->getMimeType(),
            'file_size_bytes' => $videoFile->getSize(),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->activityLog->log('hero_media', "Uploaded hero video '{$item->title}'", $item, ['size' => $item->formatted_size], 'created');

        return redirect()->route('admin.hero-media.index')->with('success', "Hero video '{$item->title}' uploaded successfully.");
    }

    public function updateVideo(Request $request, HeroMediaItem $heroMedia): RedirectResponse
    {
        abort_if($heroMedia->media_type !== 'video', 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:260'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm', 'mimetypes:video/mp4,video/webm', 'max:51200'],
            'poster' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $oldVideoPath = null;
        $oldPosterPath = null;

        if ($request->hasFile('video')) {
            $oldVideoPath = $heroMedia->file_path;
            $newVideo = $request->file('video');
            $heroMedia->file_path = $newVideo->store('hero-media/videos', 'public');
            $heroMedia->mime_type = $newVideo->getMimeType();
            $heroMedia->file_size_bytes = $newVideo->getSize();
        }

        if ($request->hasFile('poster')) {
            $oldPosterPath = $heroMedia->poster_path;
            $heroMedia->poster_path = $request->file('poster')->store('hero-media/posters', 'public');
        }

        $heroMedia->title = $validated['title'];
        $heroMedia->subtitle = $validated['subtitle'] ?? null;
        $heroMedia->sort_order = (int) ($validated['sort_order'] ?? $heroMedia->sort_order);
        $heroMedia->is_active = $request->boolean('is_active');
        $heroMedia->save();

        if ($oldVideoPath && $oldVideoPath !== $heroMedia->file_path) {
            HeroMediaItem::deleteUploadIfOwned($oldVideoPath);
        }
        if ($oldPosterPath && $oldPosterPath !== $heroMedia->poster_path) {
            HeroMediaItem::deleteUploadIfOwned($oldPosterPath);
        }

        $this->activityLog->log('hero_media', "Updated hero video '{$heroMedia->title}'", $heroMedia, [], 'updated');

        return redirect()->route('admin.hero-media.index')->with('success', "Hero video '{$heroMedia->title}' updated.");
    }

    public function storeImages(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'title' => ['nullable', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:260'],
            'tag' => ['nullable', 'string', 'max:40'],
            'tag_color' => ['nullable', Rule::in(['orange', 'green'])],
            'link_url' => ['nullable', 'string', 'max:320'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'images.required' => 'Please select at least one image to upload.',
            'images.*.mimes' => 'Only JPG, PNG, and WebP images are supported.',
            'images.*.max' => 'Each image must not exceed 5 MB.',
        ]);

        $settings = HeroMediaSettings::get();
        $maxActive = (int) $settings['hero_gallery_max_active'];
        $currentActive = HeroMediaItem::images()->active()->count();
        $nextOrder = ((int) HeroMediaItem::images()->max('sort_order')) + 1;
        $wantsActive = $request->boolean('is_active', true);

        $safeLink = $this->sanitizeLinkUrl($validated['link_url'] ?? null);
        $uploaded = 0;
        $keptInactive = 0;

        DB::transaction(function () use ($request, $validated, $maxActive, &$currentActive, &$nextOrder, $wantsActive, $safeLink, &$uploaded, &$keptInactive) {
            foreach ($request->file('images') as $file) {
                $path = $file->store('hero-media/images', 'public');
                $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $fallbackTitle = ucwords(trim(str_replace(['-', '_'], ' ', $baseName))) ?: 'Featured Image';

                $activate = false;
                if ($wantsActive) {
                    if ($currentActive < $maxActive) {
                        $activate = true;
                        $currentActive++;
                    } else {
                        $keptInactive++;
                    }
                }

                HeroMediaItem::create([
                    'media_type' => 'image',
                    'title' => ($validated['title'] ?? '') !== '' ? $validated['title'] : mb_substr($fallbackTitle, 0, 160),
                    'subtitle' => $validated['subtitle'] ?? null,
                    'tag' => $validated['tag'] ?? null,
                    'tag_color' => $validated['tag_color'] ?? 'orange',
                    'link_url' => $safeLink,
                    'file_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'file_size_bytes' => $file->getSize(),
                    'sort_order' => $nextOrder++,
                    'is_active' => $activate,
                ]);
                $uploaded++;
            }
        });

        $this->activityLog->log('hero_media', "Uploaded {$uploaded} hero gallery image(s)", null, ['count' => $uploaded], 'created');

        $message = "{$uploaded} hero image(s) uploaded successfully.";
        if ($keptInactive > 0) {
            $message .= " {$keptInactive} saved as disabled because the active limit ({$maxActive}) is reached.";
        }

        return redirect()->route('admin.hero-media.index')->with('success', $message);
    }

    public function updateImage(Request $request, HeroMediaItem $heroMedia): RedirectResponse
    {
        abort_if($heroMedia->media_type !== 'image', 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:260'],
            'tag' => ['nullable', 'string', 'max:40'],
            'tag_color' => ['nullable', Rule::in(['orange', 'green'])],
            'link_url' => ['nullable', 'string', 'max:320'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $wantsActive = $request->boolean('is_active');
        if ($wantsActive && ! $heroMedia->is_active) {
            $maxActive = (int) HeroMediaSettings::get()['hero_gallery_max_active'];
            if (HeroMediaItem::images()->active()->count() >= $maxActive) {
                return back()->withErrors([
                    'is_active' => "Maximum {$maxActive} active gallery images allowed. Disable another image or raise the limit in Media Settings.",
                ]);
            }
        }

        $oldPath = null;
        if ($request->hasFile('image')) {
            $oldPath = $heroMedia->file_path;
            $newImg = $request->file('image');
            $heroMedia->file_path = $newImg->store('hero-media/images', 'public');
            $heroMedia->mime_type = $newImg->getMimeType();
            $heroMedia->file_size_bytes = $newImg->getSize();
        }

        $heroMedia->title = $validated['title'];
        $heroMedia->subtitle = $validated['subtitle'] ?? null;
        $heroMedia->tag = $validated['tag'] ?? null;
        $heroMedia->tag_color = $validated['tag_color'] ?? 'orange';
        $heroMedia->link_url = $this->sanitizeLinkUrl($validated['link_url'] ?? null);
        $heroMedia->sort_order = (int) ($validated['sort_order'] ?? $heroMedia->sort_order);
        $heroMedia->is_active = $wantsActive;
        $heroMedia->save();

        if ($oldPath && $oldPath !== $heroMedia->file_path) {
            HeroMediaItem::deleteUploadIfOwned($oldPath);
        }

        $this->activityLog->log('hero_media', "Updated hero image '{$heroMedia->title}'", $heroMedia, [], 'updated');

        return redirect()->route('admin.hero-media.index')->with('success', "Hero image '{$heroMedia->title}' updated.");
    }

    public function toggle(HeroMediaItem $heroMedia): RedirectResponse
    {
        $newState = ! $heroMedia->is_active;

        if ($newState && $heroMedia->media_type === 'image') {
            $maxActive = (int) HeroMediaSettings::get()['hero_gallery_max_active'];
            if (HeroMediaItem::images()->active()->count() >= $maxActive) {
                return back()->withErrors([
                    'hero_media' => "Maximum {$maxActive} active gallery images reached. Disable another image or increase the limit in Media Settings.",
                ]);
            }
        }

        $heroMedia->update(['is_active' => $newState]);

        $this->activityLog->log(
            'hero_media',
            ($newState ? 'Enabled' : 'Disabled') . " hero {$heroMedia->media_type} '{$heroMedia->title}'",
            $heroMedia,
            [],
            $newState ? 'enabled' : 'disabled'
        );

        return back()->with('success', "'{$heroMedia->title}' is now " . ($newState ? 'active.' : 'disabled.'));
    }

    public function destroy(HeroMediaItem $heroMedia): RedirectResponse
    {
        $title = $heroMedia->title;
        $type = $heroMedia->media_type;

        $heroMedia->deleteStoredFiles();
        $heroMedia->delete();

        $this->activityLog->log('hero_media', "Deleted hero {$type} '{$title}'", null, ['type' => $type], 'deleted');

        return back()->with('success', "Hero {$type} '{$title}' deleted.");
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'hero_gallery_max_active' => ['required', 'integer', 'min:1', 'max:12'],
            'hero_gallery_interval_ms' => ['required', 'integer', 'min:2000', 'max:15000'],
            'hero_gallery_transition_ms' => ['required', 'integer', 'min:300', 'max:2500'],
            'hero_gallery_transition_style' => ['required', Rule::in(array_keys(HeroMediaSettings::TRANSITION_STYLES))],
        ]);

        HeroMediaSettings::update([
            'hero_video_enabled' => $request->boolean('hero_video_enabled'),
            'hero_video_autoplay' => $request->boolean('hero_video_autoplay'),
            'hero_video_muted' => $request->boolean('hero_video_muted'),
            'hero_video_loop' => $request->boolean('hero_video_loop'),
            'hero_gallery_enabled' => $request->boolean('hero_gallery_enabled'),
            'hero_gallery_max_active' => (int) $validated['hero_gallery_max_active'],
            'hero_gallery_interval_ms' => (int) $validated['hero_gallery_interval_ms'],
            'hero_gallery_transition_ms' => (int) $validated['hero_gallery_transition_ms'],
            'hero_gallery_transition_style' => $validated['hero_gallery_transition_style'],
        ]);

        $this->activityLog->log('hero_media', 'Updated homepage hero media settings', null, $validated, 'settings_updated');

        return back()->with('success', 'Hero media settings saved. Homepage updated immediately.');
    }

    private function sanitizeLinkUrl(?string $url): ?string
    {
        $clean = trim((string) $url);
        if ($clean === '') {
            return null;
        }
        // Allow relative internal paths or http(s) URLs only (blocks javascript: URIs)
        if (str_starts_with($clean, '/') && ! str_starts_with($clean, '//')) {
            return $clean;
        }
        if (preg_match('/^https?:\/\//i', $clean)) {
            return $clean;
        }
        return null;
    }
}
