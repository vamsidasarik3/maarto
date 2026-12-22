<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Service;
use App\Services\Admin\ActivityLogService;
use App\Services\ImageCropService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly ImageCropService $imageCrop
    ) {
    }

    public function index(Request $request): View
    {
        $query = Service::query()->with(['category', 'subcategory']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where('title', 'like', "%{$search}%");
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->input('category_id'));
        }

        $services = $query->latest()->paginate(15)->withQueryString();
        $categories = Category::parents()->orderBy('name')->get();

        return view('admin.services.index', compact('services', 'categories'));
    }

    public function create(): View
    {
        $categories = Category::parents()->active()->orderBy('name')->get();
        $subcategories = Category::whereNotNull('parent_id')->active()->orderBy('name')->get();

        return view('admin.services.create', compact('categories', 'subcategories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:200', 'unique:services,slug'],
            'short_description' => ['nullable', 'string', 'max:320'],
            'description' => ['nullable', 'string'],
            'starting_price' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:1440'],
            'features_text' => ['nullable', 'string'],
            'addons_text' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'image_alt' => ['required_with:image', 'nullable', 'string', 'max:180'],
            'is_featured' => ['nullable', 'boolean'],
            'is_trending' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $slug = ($validated['slug'] ?? null) ?: Str::slug($validated['title']);
        if (Service::withTrashed()->where('slug', $slug)->exists()) {
            $slug .= '-' . Str::lower(Str::random(4));
        }

        $imagePath = $request->hasFile('image')
            ? $this->imageCrop->storeCroppedWebp($request->file('image'), 'services', 720, 440, false)
            : null;

        $service = Service::create([
            'category_id' => $validated['category_id'],
            'subcategory_id' => $validated['subcategory_id'] ?? null,
            'title' => $validated['title'],
            'slug' => $slug,
            'short_description' => $validated['short_description'] ?? null,
            'description' => $validated['description'] ?? null,
            'starting_price' => $validated['starting_price'],
            'duration_minutes' => $validated['duration_minutes'] ?? null,
            'included_features' => $this->linesToArray($validated['features_text'] ?? ''),
            'addons' => $this->linesToArray($validated['addons_text'] ?? ''),
            'image' => $imagePath,
            'image_alt' => $validated['image_alt'] ?? null,
            'is_featured' => $request->boolean('is_featured'),
            'is_trending' => $request->boolean('is_trending'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->activityLog->log('services', "Created service {$service->title}", $service, [], null, 'created');

        return redirect()->route('admin.services.index')->with('success', "Service '{$service->title}' created.");
    }

    public function edit(Service $service): View
    {
        $categories = Category::parents()->orderBy('name')->get();
        $subcategories = Category::whereNotNull('parent_id')->orderBy('name')->get();

        return view('admin.services.edit', compact('service', 'categories', 'subcategories'));
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:200', Rule::unique('services', 'slug')->ignore($service->id)],
            'short_description' => ['nullable', 'string', 'max:320'],
            'description' => ['nullable', 'string'],
            'starting_price' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:1440'],
            'features_text' => ['nullable', 'string'],
            'addons_text' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'image_alt' => ['required_with:image', 'nullable', 'string', 'max:180'],
            'is_featured' => ['nullable', 'boolean'],
            'is_trending' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('image')) {
            if ($service->image && Storage::disk('public')->exists($service->image)) {
                Storage::disk('public')->delete($service->image);
            }
            $service->image = $this->imageCrop->storeCroppedWebp($request->file('image'), 'services', 720, 440, false);
        }

        $service->fill([
            'category_id' => $validated['category_id'],
            'subcategory_id' => $validated['subcategory_id'] ?? null,
            'title' => $validated['title'],
            'slug' => ($validated['slug'] ?? null) ?: $service->slug,
            'short_description' => $validated['short_description'] ?? null,
            'description' => $validated['description'] ?? null,
            'starting_price' => $validated['starting_price'],
            'duration_minutes' => $validated['duration_minutes'] ?? null,
            'included_features' => $this->linesToArray($validated['features_text'] ?? ''),
            'addons' => $this->linesToArray($validated['addons_text'] ?? ''),
            'image_alt' => $validated['image_alt'] ?? $service->image_alt,
            'is_featured' => $request->boolean('is_featured'),
            'is_trending' => $request->boolean('is_trending'),
            'is_active' => $request->boolean('is_active'),
        ])->save();

        $this->activityLog->log('services', "Updated service {$service->title}", $service, [], null, 'updated');

        return redirect()->route('admin.services.index')->with('success', "Service '{$service->title}' updated.");
    }

    public function destroy(Service $service): RedirectResponse
    {
        $title = $service->title;
        $service->delete();
        $this->activityLog->log('services', "Deleted service {$title}", $service, [], null, 'deleted');

        return redirect()->route('admin.services.index')->with('success', "Service '{$title}' deleted.");
    }

    private function linesToArray(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text))));
    }
}
