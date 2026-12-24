<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class SearchProductsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return 'Search active Maarto products in the database by name, natural-language keywords, category, subcategory, brand, price range, stock status, or rating. Always use this tool for product shopping questions like "washing machine under 20000".';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Product name or natural-language description keywords (e.g. "washing machine", "water filter").',
                ],
                'category' => [
                    'type' => 'STRING',
                    'description' => 'Optional category name or slug.',
                ],
                'subcategory' => [
                    'type' => 'STRING',
                    'description' => 'Optional subcategory name or slug.',
                ],
                'brand' => [
                    'type' => 'STRING',
                    'description' => 'Optional brand name or slug.',
                ],
                'min_price' => [
                    'type' => 'NUMBER',
                    'description' => 'Optional minimum price in INR.',
                ],
                'max_price' => [
                    'type' => 'NUMBER',
                    'description' => 'Optional maximum price in INR.',
                ],
                'in_stock_only' => [
                    'type' => 'BOOLEAN',
                    'description' => 'If true, only return products currently in stock.',
                ],
                'min_rating' => [
                    'type' => 'NUMBER',
                    'description' => 'Optional minimum average rating (0 to 5).',
                ],
                'sort' => [
                    'type' => 'STRING',
                    'description' => 'Sort order for results.',
                    'enum' => ['relevance', 'price_asc', 'price_desc', 'rating_desc', 'latest'],
                ],
            ],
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
        $validator = Validator::make($args, [
            'query' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
            'subcategory' => ['nullable', 'string', 'max:80'],
            'brand' => ['nullable', 'string', 'max:80'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'in_stock_only' => ['nullable', 'boolean'],
            'min_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'sort' => ['nullable', 'in:relevance,price_asc,price_desc,rating_desc,latest'],
        ]);

        if ($validator->fails()) {
            return [
                'data' => ['found' => false, 'error' => 'Invalid product search parameters.', 'details' => $validator->errors()->all()],
                'cards' => [],
            ];
        }

        $v = $validator->validated();
        $q = trim((string) ($v['query'] ?? ''));
        $cat = trim((string) ($v['category'] ?? ''));
        $sub = trim((string) ($v['subcategory'] ?? ''));
        $brand = trim((string) ($v['brand'] ?? ''));
        $minPrice = isset($v['min_price']) ? (float) $v['min_price'] : null;
        $maxPrice = isset($v['max_price']) ? (float) $v['max_price'] : null;
        $inStockOnly = (bool) ($v['in_stock_only'] ?? false);
        $minRating = isset($v['min_rating']) ? (float) $v['min_rating'] : null;
        $sort = (string) ($v['sort'] ?? 'latest');

        $query = Product::active()->with(['category:id,name,slug', 'subcategory:id,name,slug', 'brand:id,name,slug']);

        if ($q !== '') {
            $like = '%' . $this->escapeLike($q) . '%';
            $terms = collect(preg_split('/\s+/', mb_strtolower($q)) ?: [])
                ->filter(fn ($t) => mb_strlen($t) >= 2 && ! in_array($t, ['in', 'for', 'the', 'and', 'with', 'under', 'below', 'above', 'best', 'good', 'need', 'want', 'show', 'find', 'me', 'a', 'an'], true))
                ->take(5)
                ->values();

            $query->where(function ($outer) use ($like, $terms) {
                $outer->where('title', 'like', $like)
                    ->orWhere('short_description', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like))
                    ->orWhereHas('subcategory', fn ($sq) => $sq->where('name', 'like', $like))
                    ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'like', $like));

                if ($terms->count() > 1) {
                    $outer->orWhere(function ($allTerms) use ($terms) {
                        foreach ($terms as $term) {
                            $tLike = '%' . $this->escapeLike($term) . '%';
                            $allTerms->where(function ($match) use ($tLike) {
                                $match->where('title', 'like', $tLike)
                                    ->orWhere('short_description', 'like', $tLike)
                                    ->orWhere('description', 'like', $tLike)
                                    ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'like', $tLike));
                            });
                        }
                    });
                }
            });
        }

        if ($cat !== '') {
            $catLike = '%' . $this->escapeLike($cat) . '%';
            $query->whereHas('category', fn ($cq) => $cq->where('slug', $cat)->orWhere('name', 'like', $catLike));
        }

        if ($sub !== '') {
            $subLike = '%' . $this->escapeLike($sub) . '%';
            $query->whereHas('subcategory', fn ($sq) => $sq->where('slug', $sub)->orWhere('name', 'like', $subLike));
        }

        if ($brand !== '') {
            $brandLike = '%' . $this->escapeLike($brand) . '%';
            $query->whereHas('brand', fn ($bq) => $bq->where('slug', $brand)->orWhere('name', 'like', $brandLike));
        }

        if ($minPrice !== null) {
            $query->where('price', '>=', $minPrice);
        }

        if ($maxPrice !== null) {
            $query->where('price', '<=', $maxPrice);
        }

        if ($inStockOnly) {
            $query->where('stock_qty', '>', 0);
        }

        if ($minRating !== null) {
            $query->where('rating_avg', '>=', $minRating);
        }

        match ($sort) {
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'rating_desc' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            default => $query->orderByDesc('is_featured')->latest(),
        };

        $totalMatching = (clone $query)->count();
        $products = $query->limit(6)->get();

        $results = [];
        $cards = [];

        foreach ($products as $prod) {
            $url = '/products/' . $prod->slug;
            $results[] = [
                'id' => $prod->id,
                'title' => $prod->title,
                'slug' => $prod->slug,
                'brand' => $prod->brand?->name,
                'category' => $prod->category?->name,
                'subcategory' => $prod->subcategory?->name,
                'price_inr' => (float) $prod->price,
                'compare_at_price_inr' => $prod->compare_at_price !== null ? (float) $prod->compare_at_price : null,
                'in_stock' => $prod->isInStock(),
                'stock_qty' => (int) $prod->stock_qty,
                'variants' => is_array($prod->variants) ? $prod->variants : [],
                'rating_avg' => (float) $prod->rating_avg,
                'rating_count' => (int) $prod->rating_count,
                'url' => $url,
            ];

            $cards[] = [
                'type' => 'product',
                'title' => $prod->title,
                'subtitle' => $prod->brand?->name ?? ($prod->category?->name ?? 'Product'),
                'price' => '₹' . number_format((float) $prod->price, 0),
                'meta' => $prod->isInStock() ? "In stock ({$prod->stock_qty})" : 'Out of stock',
                'url' => $url,
            ];
        }

        $browseParams = array_filter([
            'type' => 'products',
            'q' => $q !== '' ? $q : null,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'in_stock' => $inStockOnly ? 1 : null,
            'min_rating' => $minRating,
            'sort' => $sort !== 'latest' ? $sort : null,
        ], fn ($val) => $val !== null && $val !== '');

        $browseUrl = route('browse', $browseParams, false);

        $actions = [];
        if (count($results) > 0) {
            $actions[] = [
                'type' => 'open_page',
                'destination' => 'products',
                'url' => $browseUrl,
                'label' => $q !== '' ? "Products: {$q}" : 'All Products',
                'auto' => true,
            ];
        }

        return [
            'data' => [
                'found' => count($results) > 0,
                'total_matching' => $totalMatching,
                'returned_count' => count($results),
                'results_page_url' => $browseUrl,
                'filters_applied' => array_filter([
                    'query' => $q ?: null,
                    'category' => $cat ?: null,
                    'subcategory' => $sub ?: null,
                    'brand' => $brand ?: null,
                    'min_price_inr' => $minPrice,
                    'max_price_inr' => $maxPrice,
                    'in_stock_only' => $inStockOnly ?: null,
                    'min_rating' => $minRating,
                ], fn ($val) => $val !== null),
                'products' => $results,
                'accuracy_rule' => count($results) > 0
                    ? 'Quote ONLY exact prices, stock, variants, and ratings from these records. The filtered Products page is being opened automatically for the customer — do not tell them to click a link.'
                    : 'Zero matching products exist in the Maarto database for these filters. State that honestly and suggest loosening price/brand filters.',
            ],
            'cards' => array_slice($cards, 0, 4),
            'actions' => $actions,
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
