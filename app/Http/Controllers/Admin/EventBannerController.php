<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventBanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class EventBannerController extends Controller
{
    public function index(): View
    {
        $banners = EventBanner::query()->orderBy('display_order')->paginate(15);

        return view('admin.events.banners.index', compact('banners'));
    }

    public function create(): View
    {
        return view('admin.events.banners.form', ['banner' => new EventBanner(['is_active' => true, 'display_order' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateBanner($request);
        $validated['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('events/banners', 'public');
        }
        if ($request->hasFile('mobile_image')) {
            $validated['mobile_image'] = $request->file('mobile_image')->store('events/banners', 'public');
        }

        EventBanner::create($validated);

        return redirect()->route('admin.events.banners.index')->with('success', 'Event banner created.');
    }

    public function edit(EventBanner $banner): View
    {
        return view('admin.events.banners.form', compact('banner'));
    }

    public function update(Request $request, EventBanner $banner): RedirectResponse
    {
        $validated = $this->validateBanner($request);
        $validated['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            if ($banner->image && Storage::disk('public')->exists($banner->image)) {
                Storage::disk('public')->delete($banner->image);
            }
            $validated['image'] = $request->file('image')->store('events/banners', 'public');
        }
        if ($request->hasFile('mobile_image')) {
            if ($banner->mobile_image && Storage::disk('public')->exists($banner->mobile_image)) {
                Storage::disk('public')->delete($banner->mobile_image);
            }
            $validated['mobile_image'] = $request->file('mobile_image')->store('events/banners', 'public');
        }

        $banner->update($validated);

        return redirect()->route('admin.events.banners.index')->with('success', 'Event banner updated.');
    }

    public function destroy(EventBanner $banner): RedirectResponse
    {
        foreach ([$banner->image, $banner->mobile_image] as $path) {
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
        $banner->delete();

        return redirect()->route('admin.events.banners.index')->with('success', 'Event banner deleted.');
    }

    private function validateBanner(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:320'],
            'button_text' => ['nullable', 'string', 'max:80'],
            'button_link' => ['nullable', 'string', 'max:255'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'mobile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if (! empty($validated['button_link'])) {
            $cleanLink = trim((string) $validated['button_link']);
            $isSafe = (str_starts_with($cleanLink, '/') && ! str_starts_with($cleanLink, '//'))
                || (bool) preg_match('/^https?:\/\//i', $cleanLink);
            $validated['button_link'] = $isSafe ? $cleanLink : null;
        }

        return $validated;
    }
}
