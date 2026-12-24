<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;

class SearchCatalogTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'search_catalog';
    }

    public function description(): string
    {
        return 'Search live Maarto services, products, and categories from the database. ALWAYS call this before stating prices, availability, durations, or names of Maarto services or products.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Keywords to search for (e.g. AC repair, cleaning, mixer, electrical).',
                ],
                'type' => [
                    'type' => 'STRING',
                    'description' => 'Filter by item type: all, services, or products.',
                    'enum' => ['all', 'services', 'products'],
                ],
                'max_price' => [
                    'type' => 'NUMBER',
                    'description' => 'Optional maximum price in INR.',
                ],
            ],
            'required' => ['query'],
        ];
    }

    public function accessLevel(): string
    {
        return 'public';
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public function execute(array $args, ?User $user): array
    {
        $query = mb_substr(trim((string) ($args['query'] ?? '')), 0, 80);
        $type = in_array($args['type'] ?? 'all', ['all', 'services', 'products'], true)
            ? (string) $args['type']
            : 'all';
        $maxPrice = isset($args['max_price']) && is_numeric($args['max_price']) && (float) $args['max_price'] > 0
            ? (float) $args['max_price']
            : null;

        if ($query === '') {
            return [
                'data' => ['found' => false, 'reason' => 'Empty search query.', 'services' => [], 'products' => [], 'categories' => []],
                'cards' => [],
            ];
        }

        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $services = [];
        $products = [];
        $cards = [];

        if (in_array($type, ['all', 'services'], true)) {
            $sq = Service::active()
                ->with('category:id,name')
                ->where(function ($q) use ($like) {
                    $q->where('title', 'like', $like)
                        ->orWhere('short_description', 'like', $like)
                        ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
                });

            if ($maxPrice !== null) {
                $sq->where('starting_price', '<=', $maxPrice);
            }

            foreach ($sq->orderByDesc('is_featured')->limit(4)->get() as $svc) {
                $url = '/services/' . $svc->slug;
                $item = [
                    'title' => $svc->title,
                    'category' => $svc->category?->name,
                    'starting_price_inr' => (float) $svc->starting_price,
                    'duration_minutes' => $svc->duration_minutes,
                    'rating_avg' => (float) $svc->rating_avg,
                    'url' => $url,
                ];
                $services[] = $item;
                $cards[] = [
                    'type' => 'service',
                    'title' => $svc->title,
                    'subtitle' => $svc->category?->name ?? 'Home Service',
                    'price' => 'From ₹' . number_format((float) $svc->starting_price, 0),
                    'url' => $url,
                ];
            }
        }

        if (in_array($type, ['all', 'products'], true)) {
            $pq = Product::active()
                ->with(['category:id,name', 'brand:id,name'])
                ->where(function ($q) use ($like) {
                    $q->where('title', 'like', $like)
                        ->orWhere('short_description', 'like', $like)
                        ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like))
                        ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'like', $like));
                });

            if ($maxPrice !== null) {
                $pq->where('price', '<=', $maxPrice);
            }

            foreach ($pq->orderByDesc('is_featured')->limit(4)->get() as $prod) {
                $url = '/products/' . $prod->slug;
                $item = [
                    'title' => $prod->title,
                    'category' => $prod->category?->name,
                    'brand' => $prod->brand?->name,
                    'price_inr' => (float) $prod->price,
                    'in_stock' => $prod->isInStock(),
                    'url' => $url,
                ];
                $products[] = $item;
                $cards[] = [
                    'type' => 'product',
                    'title' => $prod->title,
                    'subtitle' => $prod->brand?->name ?? ($prod->category?->name ?? 'Product'),
                    'price' => '₹' . number_format((float) $prod->price, 0),
                    'meta' => $prod->isInStock() ? 'In stock' : 'Out of stock',
                    'url' => $url,
                ];
            }
        }

        $categories = Category::active()
            ->where('name', 'like', $like)
            ->limit(3)
            ->get(['name', 'slug'])
            ->map(fn (Category $cat) => [
                'name' => $cat->name,
                'url' => '/categories/' . $cat->slug,
            ])
            ->all();

        $found = ! empty($services) || ! empty($products) || ! empty($categories);

        return [
            'data' => [
                'found' => $found,
                'query' => $query,
                'services' => $services,
                'products' => $products,
                'categories' => $categories,
                'note' => $found
                    ? 'Only mention items returned above. Do not invent additional items or prices.'
                    : 'No matching Maarto items found in the catalog. Honestly tell the user nothing matched and suggest browsing or trying a broader keyword.',
            ],
            'cards' => array_slice($cards, 0, 4),
        ];
    }
}
