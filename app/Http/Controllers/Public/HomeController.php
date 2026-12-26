<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\HeroMediaItem;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Services\HeroMediaSettings;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $heroBanner = Banner::active()->where('placement', 'homepage_hero')->orderBy('sort_order')->first();
        $promoBanners = Banner::active()->where('placement', 'homepage_promo')->orderBy('sort_order')->limit(3)->get();

        $heroMediaSettings = HeroMediaSettings::get();
        $heroVideo = null;
        $heroGalleryImages = collect();
        if (Schema::hasTable('hero_media_items')) {
            if ($heroMediaSettings['hero_video_enabled']) {
                $heroVideo = HeroMediaItem::videos()->active()->ordered()->first();
            }
            if ($heroMediaSettings['hero_gallery_enabled']) {
                $heroGalleryImages = HeroMediaItem::images()
                    ->active()
                    ->ordered()
                    ->limit((int) $heroMediaSettings['hero_gallery_max_active'])
                    ->get();
            }
        }

        $categories = Category::active()
            ->parents()
            ->where(function ($q) {
                $q->whereHas('services', fn ($sq) => $sq->active())
                    ->orWhereHas('products', fn ($pq) => $pq->active());
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(8)
            ->get();

        $featuredServices = Service::active()
            ->with('category')
            ->where('is_featured', true)
            ->latest()
            ->limit(6)
            ->get();

        if ($featuredServices->isEmpty()) {
            $featuredServices = Service::active()->with('category')->latest()->limit(6)->get();
        }

        $trendingItems = Service::active()
            ->with('category')
            ->where('is_trending', true)
            ->latest()
            ->limit(4)
            ->get();

        $featuredProducts = Product::active()
            ->with('category')
            ->where('is_featured', true)
            ->latest()
            ->limit(4)
            ->get();

        if ($featuredProducts->isEmpty()) {
            $featuredProducts = Product::active()->with('category')->latest()->limit(4)->get();
        }

        $homepageSections = HomepageSection::active()->orderBy('sort_order')->get();

        $trendingProducts = Product::active()->with('category')->where('is_trending', true)->latest()->limit(4)->get();
        $recommendedProducts = Product::active()->with('category')->where('is_recommended', true)->latest()->limit(4)->get();
        $newArrivals = Product::active()->with('category')->where('is_new_arrival', true)->latest()->limit(4)->get();

        $approvedReviews = Review::approved()
            ->with(['user', 'reviewable'])
            ->latest()
            ->limit(3)
            ->get();

        $stats = [
            'categories_count' => Category::active()->parents()->count(),
            'services_count' => Service::active()->count(),
            'products_count' => Product::active()->count(),
            'reviews_count' => Review::approved()->count(),
        ];

        return view('welcome', compact(
            'heroBanner',
            'heroVideo',
            'heroGalleryImages',
            'heroMediaSettings',
            'promoBanners',
            'categories',
            'featuredServices',
            'trendingItems',
            'featuredProducts',
            'homepageSections',
            'trendingProducts',
            'recommendedProducts',
            'newArrivals',
            'approvedReviews',
            'stats'
        ));
    }
}
