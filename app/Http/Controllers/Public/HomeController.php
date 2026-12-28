<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\EventRequest;
use App\Models\HeroMediaItem;
use App\Models\HomepageSection;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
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
            'happy_clients_count' => User::query()->count(),
            'products_sold_count' => Schema::hasTable('order_items') && Schema::hasTable('orders')
                ? (int) OrderItem::query()
                    ->whereHas('order', fn ($oq) => $oq->where('status', '!=', 'cancelled'))
                    ->sum('quantity')
                : 0,
            'bookings_count' => Schema::hasTable('service_bookings')
                ? ServiceBooking::query()->where('status', '!=', 'cancelled')->count()
                : 0,
            'events_count' => Schema::hasTable('event_requests')
                ? EventRequest::query()->count()
                : 0,
        ];

        $statSourceMap = [
            'categories' => $stats['categories_count'],
            'happy_clients' => $stats['happy_clients_count'],
            'products_sold' => $stats['products_sold_count'],
            'services' => $stats['services_count'],
            'products' => $stats['products_count'],
            'bookings' => $stats['bookings_count'],
            'events' => $stats['events_count'],
            'reviews' => $stats['reviews_count'],
        ];

        $heroStatsStrip = [];
        if (! empty($heroMediaSettings['hero_stats_enabled'])) {
            for ($i = 1; $i <= 5; $i++) {
                if (empty($heroMediaSettings["hero_stat_{$i}_enabled"])) {
                    continue;
                }
                $label = trim((string) ($heroMediaSettings["hero_stat_{$i}_label"] ?? ''));
                $source = (string) ($heroMediaSettings["hero_stat_{$i}_source"] ?? 'categories');
                $sortOrder = (int) ($heroMediaSettings["hero_stat_{$i}_sort_order"] ?? $i);
                if ($label === '') {
                    continue;
                }
                if ($source === 'custom') {
                    $customVal = trim((string) ($heroMediaSettings["hero_stat_{$i}_custom_value"] ?? ''));
                    if ($customVal === '') {
                        continue; // Hide unavailable custom metrics rather than faking numbers
                    }
                    $displayVal = $customVal;
                    $numericTarget = null;
                    $prefix = '';
                    $suffix = '';
                    if (preg_match('/^([^\d\-]*)([\d,]+(?:\.\d+)?)(.*)$/', $customVal, $m)) {
                        $prefix = $m[1];
                        $numericTarget = (float) str_replace(',', '', $m[2]);
                        $suffix = $m[3];
                    }
                } else {
                    $rawCount = (int) ($statSourceMap[$source] ?? 0);
                    $displayVal = number_format($rawCount);
                    $numericTarget = $rawCount;
                    $prefix = '';
                    $suffix = '';
                }
                $heroStatsStrip[] = [
                    'value' => $displayVal,
                    'target' => $numericTarget,
                    'prefix' => $prefix,
                    'suffix' => $suffix,
                    'label' => $label,
                    'sort_order' => $sortOrder,
                    'slot' => $i,
                ];
            }
            usort($heroStatsStrip, fn (array $a, array $b) => [$a['sort_order'], $a['slot']] <=> [$b['sort_order'], $b['slot']]);
        }

        $heroPromoImageUrl = HeroMediaSettings::resolvePromoImageUrl($heroMediaSettings['hero_promo_image'] ?? '');

        return view('welcome', compact(
            'heroBanner',
            'heroVideo',
            'heroGalleryImages',
            'heroMediaSettings',
            'heroPromoImageUrl',
            'heroStatsStrip',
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
