<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BrandController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = Brand::query()->withCount('products');
        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }
        $brands = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.brands.index', compact('brands'));
    }

    public function create(): View
    {
        return view('admin.brands.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'unique:brands,slug'],
            'description' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $slug = ($validated['slug'] ?? null) ?: Str::slug($validated['name']);
        if (Brand::withTrashed()->where('slug', $slug)->exists()) {
            $slug .= '-' . Str::lower(Str::random(4));
        }

        $logoPath = $request->hasFile('logo') ? $request->file('logo')->store('brands', 'public') : null;

        $brand = Brand::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'logo' => $logoPath,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->activityLog->log('brands', "Created brand {$brand->name}", $brand, [], null, 'created');

        return redirect()->route('admin.brands.index')->with('success', "Brand '{$brand->name}' created.");
    }

    public function edit(Brand $brand): View
    {
        return view('admin.brands.edit', compact('brand'));
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', Rule::unique('brands', 'slug')->ignore($brand->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('logo')) {
            if ($brand->logo && Storage::disk('public')->exists($brand->logo)) {
                Storage::disk('public')->delete($brand->logo);
            }
            $brand->logo = $request->file('logo')->store('brands', 'public');
        }

        $brand->fill([
            'name' => $validated['name'],
            'slug' => ($validated['slug'] ?? null) ?: $brand->slug,
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ])->save();

        $this->activityLog->log('brands', "Updated brand {$brand->name}", $brand, [], null, 'updated');

        return redirect()->route('admin.brands.index')->with('success', "Brand '{$brand->name}' updated.");
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->products()->exists()) {
            return back()->with('error', "Cannot delete '{$brand->name}' because it is assigned to existing products.");
        }
        $name = $brand->name;
        $brand->delete();
        $this->activityLog->log('brands', "Deleted brand {$name}", $brand, [], null, 'deleted');

        return redirect()->route('admin.brands.index')->with('success', "Brand '{$name}' deleted.");
    }
}
