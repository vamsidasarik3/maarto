<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function index(Request $request): View
    {
        $q = mb_substr(trim((string) $request->input('q', '')), 0, 100);

        $services = collect();
        $products = collect();
        $categories = collect();

        if ($q !== '') {
            $like = '%' . $this->escapeLike($q) . '%';

            $services = Service::active()
                ->with('category')
                ->where(function ($query) use ($like) {
                    $query->where('title', 'like', $like)
                        ->orWhere('short_description', 'like', $like);
                })
                ->limit(12)
                ->get();

            $products = Product::active()
                ->with(['category', 'brand'])
                ->where(function ($query) use ($like) {
                    $query->where('title', 'like', $like)
                        ->orWhere('short_description', 'like', $like)
                        ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'like', $like));
                })
                ->limit(12)
                ->get();

            $categories = Category::active()
                ->where('name', 'like', $like)
                ->limit(8)
                ->get();
        }

        return view('public.search', compact('q', 'services', 'products', 'categories'));
    }

    public function autocomplete(Request $request): JsonResponse
    {
        $q = mb_substr(trim((string) $request->input('q', '')), 0, 100);

        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%' . $this->escapeLike($q) . '%';
        $results = [];

        $categories = Category::active()
            ->where('name', 'like', $like)
            ->limit(3)
            ->get(['name', 'slug']);

        foreach ($categories as $cat) {
            $results[] = [
                'type' => 'Category',
                'label' => $cat->name,
                'url' => route('categories.show', $cat->slug),
            ];
        }

        $services = Service::active()
            ->where('title', 'like', $like)
            ->limit(5)
            ->get(['title', 'slug', 'starting_price']);

        foreach ($services as $svc) {
            $results[] = [
                'type' => 'Service',
                'label' => $svc->title,
                'meta' => 'From ₹' . number_format((float) $svc->starting_price, 0),
                'url' => route('services.show', $svc->slug),
            ];
        }

        $products = Product::active()
            ->where('title', 'like', $like)
            ->limit(5)
            ->get(['title', 'slug', 'price']);

        foreach ($products as $prod) {
            $results[] = [
                'type' => 'Product',
                'label' => $prod->title,
                'meta' => '₹' . number_format((float) $prod->price, 0),
                'url' => route('products.show', $prod->slug),
            ];
        }

        $brands = Brand::active()
            ->where('name', 'like', $like)
            ->limit(3)
            ->get(['name', 'slug']);

        foreach ($brands as $brand) {
            $results[] = [
                'type' => 'Brand',
                'label' => $brand->name,
                'url' => route('browse', ['brand' => $brand->slug]),
            ];
        }

        return response()->json(['results' => $results]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
