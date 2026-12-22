<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomepageSection;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomepageSectionController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(): View
    {
        $sections = HomepageSection::query()->orderBy('sort_order')->paginate(20);

        return view('admin.homepage-sections.index', compact('sections'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', 'in:featured_categories,featured_services,featured_products,trending,recommended,new_arrivals,reviews'],
            'subtitle' => ['nullable', 'string', 'max:320'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $section = HomepageSection::create([
            'title' => $validated['title'],
            'type' => $validated['type'],
            'subtitle' => $validated['subtitle'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->activityLog->log('homepage', "Created homepage section {$section->title}", $section, [], null, 'created');

        return redirect()->route('admin.homepage-sections.index')->with('success', "Homepage section '{$section->title}' added.");
    }

    public function update(Request $request, HomepageSection $section): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:320'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $section->update([
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->activityLog->log('homepage', "Updated homepage section {$section->title}", $section, [], null, 'updated');

        return back()->with('success', "Homepage section '{$section->title}' updated.");
    }

    public function destroy(HomepageSection $section): RedirectResponse
    {
        $title = $section->title;
        $section->delete();
        $this->activityLog->log('homepage', "Deleted homepage section {$title}", null, [], null, 'deleted');

        return back()->with('success', "Section '{$title}' deleted.");
    }
}
