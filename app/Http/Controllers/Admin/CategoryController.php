<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Admin\ActivityLogService;
use App\Services\ImageCropService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly ImageCropService $imageCrop
    ) {
    }

    public function index(Request $request): View
    {
        $query = Category::query()->with('parent')->withCount(['children', 'services', 'products']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->filled('parent_id')) {
            if ($request->input('parent_id') === 'root') {
                $query->whereNull('parent_id');
            } else {
                $query->where('parent_id', (int) $request->input('parent_id'));
            }
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $categories = $query->orderBy('sort_order')->orderBy('name')->paginate(15)->withQueryString();
        $parentCategories = Category::parents()->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.categories.index', compact('categories', 'parentCategories'));
    }

    public function create(): View
    {
        $parentCategories = Category::parents()->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.categories.create', compact('parentCategories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'unique:categories,slug'],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'image_alt' => ['required_with:image', 'nullable', 'string', 'max:180'],
            'is_active' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
        ]);

        $slug = ($validated['slug'] ?? null) ?: Str::slug($validated['name']);
        if (Category::withTrashed()->where('slug', $slug)->exists()) {
            $slug .= '-' . Str::lower(Str::random(4));
        }

        $imagePath = $request->hasFile('image')
            ? $this->imageCrop->storeCroppedWebp($request->file('image'), 'categories', 720, 800, true)
            : null;

        $category = Category::create([
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'icon' => $validated['icon'] ?? 'fa-layer-group',
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'image' => $imagePath,
            'image_alt' => $validated['image_alt'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $this->activityLog->log('categories', "Created category {$category->name}", $category, ['slug' => $category->slug], null, 'created');

        return redirect()->route('admin.categories.index')->with('success', "Category '{$category->name}' created.");
    }

    public function edit(Category $category): View
    {
        $excludedIds = $this->descendantIds($category);
        $excludedIds[] = $category->id;

        $parentCategories = Category::parents()
            ->whereNotIn('id', $excludedIds)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.categories.edit', compact('category', 'parentCategories'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $excludedIds = $this->descendantIds($category);
        $excludedIds[] = $category->id;

        $validated = $request->validate([
            'parent_id' => ['nullable', Rule::exists('categories', 'id')->whereNotIn('id', $excludedIds)],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', Rule::unique('categories', 'slug')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'image_alt' => ['required_with:image', 'nullable', 'string', 'max:180'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('remove_image') && ! $request->hasFile('image')) {
            if ($category->image && Storage::disk('public')->exists($category->image)) {
                Storage::disk('public')->delete($category->image);
            }
            $category->image = null;
            $category->image_alt = null;
        }

        if ($request->hasFile('image')) {
            if ($category->image && Storage::disk('public')->exists($category->image)) {
                Storage::disk('public')->delete($category->image);
            }
            $category->image = $this->imageCrop->storeCroppedWebp($request->file('image'), 'categories', 720, 800, true);
        }

        $category->fill([
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => $validated['name'],
            'slug' => ($validated['slug'] ?? null) ?: $category->slug,
            'description' => $validated['description'] ?? null,
            'icon' => $validated['icon'] ?? $category->icon,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'image_alt' => $validated['image_alt'] ?? $category->image_alt,
            'is_active' => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
        ])->save();

        $this->activityLog->log('categories', "Updated category {$category->name}", $category, [], null, 'updated');

        return redirect()->route('admin.categories.index')->with('success', "Category '{$category->name}' updated.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->hasDependents()) {
            return back()->with('error', "Cannot delete '{$category->name}' because it has subcategories, services, or products.");
        }

        $name = $category->name;
        $category->delete();

        $this->activityLog->log('categories', "Deleted category {$name}", $category, [], null, 'deleted');

        return redirect()->route('admin.categories.index')->with('success', "Category '{$name}' deleted.");
    }

    private function descendantIds(Category $category): array
    {
        $ids = [];
        $children = $category->children()->get();
        foreach ($children as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $this->descendantIds($child));
        }

        return $ids;
    }
}
