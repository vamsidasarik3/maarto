<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function browse(Request $request): View
    {
        $type = $request->input('type', 'all'); // all | services | products
        $search = trim((string) $request->input('q', ''));
        $categorySlug = $request->input('category');
        $subcategorySlug = $request->input('subcategory');
        $brandSlug = $request->input('brand');
        $inStockOnly = $request->boolean('in_stock');
        $minPrice = $request->filled('min_price') ? (float) $request->input('min_price') : null;
        $maxPrice = $request->filled('max_price') ? (float) $request->input('max_price') : null;
        $minRating = $request->filled('min_rating') ? (float) $request->input('min_rating') : null;
        $sort = $request->input('sort', 'latest');

        $categories = Category::active()->parents()->with(['children' => fn ($q) => $q->active()])->orderBy('sort_order')->orderBy('name')->get();
        $brands = Brand::active()->orderBy('name')->get();
        $selectedCategory = $categorySlug ? Category::active()->where('slug', $categorySlug)->first() : null;
        $selectedSubcategory = $subcategorySlug ? Category::active()->where('slug', $subcategorySlug)->first() : null;
        $selectedBrand = $brandSlug ? Brand::active()->where('slug', $brandSlug)->first() : null;

        $services = null;
        $products = null;

        if (in_array($type, ['all', 'services'], true)) {
            $sq = Service::active()->with(['category', 'subcategory']);

            if ($search !== '') {
                $sq->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('short_description', 'like', "%{$search}%"));
            }
            if ($selectedCategory) {
                $sq->where('category_id', $selectedCategory->id);
            }
            if ($selectedSubcategory) {
                $sq->where('subcategory_id', $selectedSubcategory->id);
            }
            if ($minPrice !== null) {
                $sq->where('starting_price', '>=', $minPrice);
            }
            if ($maxPrice !== null) {
                $sq->where('starting_price', '<=', $maxPrice);
            }
            if ($minRating !== null) {
                $sq->where('rating_avg', '>=', $minRating);
            }

            match ($sort) {
                'price_asc' => $sq->orderBy('starting_price', 'asc'),
                'price_desc' => $sq->orderBy('starting_price', 'desc'),
                'rating_desc' => $sq->orderBy('rating_avg', 'desc'),
                default => $sq->latest(),
            };

            $services = $sq->paginate(9, ['*'], 'services_page')->withQueryString();
        }

        if (in_array($type, ['all', 'products'], true)) {
            $pq = Product::active()->with(['category', 'subcategory', 'brand']);

            if ($search !== '') {
                $pq->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('short_description', 'like', "%{$search}%"));
            }
            if ($selectedCategory) {
                $pq->where('category_id', $selectedCategory->id);
            }
            if ($selectedSubcategory) {
                $pq->where('subcategory_id', $selectedSubcategory->id);
            }
            if ($selectedBrand) {
                $pq->where('brand_id', $selectedBrand->id);
            }
            if ($inStockOnly) {
                $pq->where('stock_qty', '>', 0);
            }
            if ($minPrice !== null) {
                $pq->where('price', '>=', $minPrice);
            }
            if ($maxPrice !== null) {
                $pq->where('price', '<=', $maxPrice);
            }
            if ($minRating !== null) {
                $pq->where('rating_avg', '>=', $minRating);
            }

            match ($sort) {
                'price_asc' => $pq->orderBy('price', 'asc'),
                'price_desc' => $pq->orderBy('price', 'desc'),
                'rating_desc', 'popular' => $pq->orderBy('rating_avg', 'desc')->orderBy('rating_count', 'desc'),
                'recommended' => $pq->orderByDesc('is_recommended')->latest(),
                default => $pq->latest(),
            };

            $products = $pq->paginate(9, ['*'], 'products_page')->withQueryString();
        }

        return view('public.browse', compact(
            'type',
            'categories',
            'brands',
            'selectedCategory',
            'selectedSubcategory',
            'selectedBrand',
            'services',
            'products',
            'sort'
        ));
    }

    public function category(string $slug): View
    {
        $category = Category::active()
            ->with(['children' => fn ($q) => $q->active(), 'parent'])
            ->where('slug', $slug)
            ->firstOrFail();

        $services = Service::active()
            ->with(['category', 'subcategory'])
            ->where(function ($q) use ($category) {
                $q->where('category_id', $category->id)
                    ->orWhere('subcategory_id', $category->id);
            })
            ->latest()
            ->paginate(12, ['*'], 'services_page')
            ->withQueryString();

        $products = Product::active()
            ->with(['category', 'subcategory', 'brand'])
            ->where(function ($q) use ($category) {
                $q->where('category_id', $category->id)
                    ->orWhere('subcategory_id', $category->id);
            })
            ->latest()
            ->paginate(12, ['*'], 'products_page')
            ->withQueryString();

        return view('public.category', compact('category', 'services', 'products'));
    }

    public function service(string $slug): View
    {
        $service = Service::active()
            ->with(['category', 'subcategory'])
            ->where('slug', $slug)
            ->firstOrFail();

        $reviews = $service->approvedReviews()->with('user')->paginate(10);

        $relatedServices = Service::active()
            ->where('category_id', $service->category_id)
            ->where('id', '!=', $service->id)
            ->limit(3)
            ->get();

        return view('public.service-detail', compact('service', 'reviews', 'relatedServices'));
    }

    public function product(string $slug): View
    {
        $product = Product::active()
            ->with(['category', 'subcategory'])
            ->where('slug', $slug)
            ->firstOrFail();

        $reviews = $product->approvedReviews()->with('user')->paginate(10);

        $relatedProducts = Product::active()
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->limit(3)
            ->get();

        return view('public.product-detail', compact('product', 'reviews', 'relatedProducts'));
    }
}
