<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventPerformerController extends Controller
{
    public function index(): View
    {
        $performers = EventPerformer::query()->with('category')->orderBy('display_order')->paginate(15);

        return view('admin.events.performers.index', compact('performers'));
    }

    public function create(): View
    {
        $categories = EventCategory::query()->orderBy('display_order')->get();

        return view('admin.events.performers.form', [
            'performer' => new EventPerformer(['is_active' => true, 'display_order' => 0]),
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePerformer($request);
        $validated['slug'] = $validated['slug'] ?: Str::slug($validated['name']);
        $validated['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('events/performers', 'public');
        }

        EventPerformer::create($validated);

        return redirect()->route('admin.events.performers.index')->with('success', 'Event performer created.');
    }

    public function edit(EventPerformer $performer): View
    {
        $categories = EventCategory::query()->orderBy('display_order')->get();

        return view('admin.events.performers.form', compact('performer', 'categories'));
    }

    public function update(Request $request, EventPerformer $performer): RedirectResponse
    {
        $validated = $this->validatePerformer($request, $performer->id);
        $validated['slug'] = $validated['slug'] ?: Str::slug($validated['name']);
        $validated['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            if ($performer->image && Storage::disk('public')->exists($performer->image)) {
                Storage::disk('public')->delete($performer->image);
            }
            $validated['image'] = $request->file('image')->store('events/performers', 'public');
        }

        $performer->update($validated);

        return redirect()->route('admin.events.performers.index')->with('success', 'Event performer updated.');
    }

    public function destroy(EventPerformer $performer): RedirectResponse
    {
        $performer->delete();

        return redirect()->route('admin.events.performers.index')->with('success', 'Event performer deleted.');
    }

    private function validatePerformer(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'slug' => ['nullable', 'string', 'max:160', Rule::unique('event_performers', 'slug')->ignore($ignoreId)],
            'event_category_id' => ['nullable', 'integer', 'exists:event_categories,id'],
            'category_label' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1500'],
            'starting_price' => ['nullable', 'numeric', 'min:0'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
    }
}
