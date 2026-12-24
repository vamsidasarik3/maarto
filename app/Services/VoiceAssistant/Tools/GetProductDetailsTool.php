<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class GetProductDetailsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'get_product_details';
    }

    public function description(): string
    {
        return 'Retrieve full verified details for a specific Maarto product including price, tax, stock availability, variants, specifications, and latest approved customer reviews.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'slug' => [
                    'type' => 'STRING',
                    'description' => 'Exact product slug from search_products.',
                ],
                'title' => [
                    'type' => 'STRING',
                    'description' => 'Product title if slug is unknown.',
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
            'slug' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:160'],
        ]);

        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid product lookup parameters.'], 'cards' => []];
        }

        $slug = trim((string) ($args['slug'] ?? ''));
        $title = trim((string) ($args['title'] ?? ''));

        if ($slug === '' && $title === '') {
            return [
                'data' => ['found' => false, 'needs_clarification' => true, 'reason' => 'Please specify which product slug or title to inspect.'],
                'cards' => [],
            ];
        }

        $query = Product::active()->with([
            'category:id,name,slug',
            'subcategory:id,name,slug',
            'brand:id,name,slug',
        ]);

        if ($slug !== '') {
            $query->where('slug', $slug);
        } else {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $title) . '%';
            $query->where('title', 'like', $like);
        }

        $product = $query->first();
        if (! $product) {
            return ['data' => ['found' => false, 'reason' => 'No active product matched that slug or title.'], 'cards' => []];
        }

        $reviews = $product->approvedReviews()
            ->with('user:id,name')
            ->limit(5)
            ->get()
            ->map(function ($r) {
                $firstName = explode(' ', trim((string) ($r->user?->name ?? 'Customer')))[0] ?: 'Customer';

                return [
                    'author' => $firstName,
                    'rating' => (int) $r->rating,
                    'title' => $r->title,
                    'comment' => $r->comment ? mb_substr((string) $r->comment, 0, 200) : null,
                    'date' => $r->created_at?->toDateString(),
                ];
            })
            ->all();

        $url = '/products/' . $product->slug;

        return [
            'data' => [
                'found' => true,
                'product' => [
                    'title' => $product->title,
                    'slug' => $product->slug,
                    'sku' => $product->sku,
                    'brand' => $product->brand?->name,
                    'category' => $product->category?->name,
                    'subcategory' => $product->subcategory?->name,
                    'short_description' => $product->short_description,
                    'description' => $product->description ? mb_substr(strip_tags((string) $product->description), 0, 600) : null,
                    'price_inr' => (float) $product->price,
                    'compare_at_price_inr' => $product->compare_at_price !== null ? (float) $product->compare_at_price : null,
                    'tax_rate_percent' => $product->tax_rate !== null ? (float) $product->tax_rate : null,
                    'in_stock' => $product->isInStock(),
                    'stock_qty' => (int) $product->stock_qty,
                    'variants' => is_array($product->variants) ? $product->variants : [],
                    'specifications' => is_array($product->specifications) ? $product->specifications : [],
                    'rating_avg' => (float) $product->rating_avg,
                    'rating_count' => (int) $product->rating_count,
                    'url' => $url,
                ],
                'approved_reviews_count_returned' => count($reviews),
                'recent_approved_reviews' => $reviews,
                'reviews_note' => count($reviews) > 0
                    ? 'Only quote these verified approved reviews.'
                    : 'No approved customer reviews are available yet for this product.',
            ],
            'cards' => [
                [
                    'type' => 'product',
                    'title' => $product->title,
                    'subtitle' => $product->brand?->name ?? ($product->category?->name ?? 'Product'),
                    'price' => '₹' . number_format((float) $product->price, 0),
                    'meta' => $product->isInStock() ? "In stock ({$product->stock_qty})" : 'Out of stock',
                    'url' => $url,
                ],
            ],
        ];
    }
}
