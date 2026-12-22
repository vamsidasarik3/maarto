<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventCategoryController extends Controller
{
    public function index(): View
    {
        $categories = EventCategory::query()
            ->withCount(['performers', 'requests'])
            ->orderBy('display_order')
            ->paginate(15);

        return view('admin.events.categories.index', compact('categories'));
    }

    public function create(): View
    {
        return view('admin.events.categories.form', ['category' => new EventCategory(['is_active' => true, 'display_order' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateCategory($request);
        $validated['slug'] = $validated['slug'] ?: Str::slug($validated['name']);
        $validated['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('events/categories', 'public');
        }
        if ($request->hasFile('banner_image')) {
            $validated['banner_image'] = $request->file('banner_image')->store('events/categories', 'public');
        }

        EventCategory::create($validated);

        return redirect()->route('admin.events.categories.index')->with('success', 'Event category created.');
    }

    public function edit(EventCategory $category): View
    {
        return view('admin.events.categories.form', compact('category'));
    }

    public function update(Request $request, EventCategory $category): RedirectResponse
    {
        $validated = $this->validateCategory($request, $category->id);
        $validated['slug'] = $validated['slug'] ?: Str::slug($validated['name']);
        $validated['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            if ($category->image && Storage::disk('public')->exists($category->image)) {
                Storage::disk('public')->delete($category->image);
            }
            $validated['image'] = $request->file('image')->store('events/categories', 'public');
        }
        if ($request->hasFile('banner_image')) {
            if ($category->banner_image && Storage::disk('public')->exists($category->banner_image)) {
                Storage::disk('public')->delete($category->banner_image);
            }
            $validated['banner_image'] = $request->file('banner_image')->store('events/categories', 'public');
        }

        $category->update($validated);

        return redirect()->route('admin.events.categories.index')->with('success', 'Event category updated.');
    }

    public function destroy(EventCategory $category): RedirectResponse
    {
        if ($category->requests()->exists()) {
            return back()->with('error', 'Cannot delete a category with existing event requests. Disable it instead.');
        }

        $category->delete();

        return redirect()->route('admin.events.categories.index')->with('success', 'Event category deleted.');
    }

    private function validateCategory(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', Rule::unique('event_categories', 'slug')->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:1500'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'banner_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);
    }
}
