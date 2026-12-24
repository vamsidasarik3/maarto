<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class SearchCategoriesTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'search_categories';
    }

    public function description(): string
    {
        return 'Search Maarto parent categories and subcategories along with active service and product counts.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Optional category or subcategory name keyword.',
                ],
                'parent_slug' => [
                    'type' => 'STRING',
                    'description' => 'Optional parent category slug to list its subcategories.',
                ],
                'only_parents' => [
                    'type' => 'BOOLEAN',
                    'description' => 'Set true to return top-level categories only.',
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
            'query' => ['nullable', 'string', 'max:80'],
            'parent_slug' => ['nullable', 'string', 'max:100'],
            'only_parents' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid category search parameters.'], 'cards' => []];
        }

        $q = trim((string) ($args['query'] ?? ''));
        $parentSlug = trim((string) ($args['parent_slug'] ?? ''));
        $onlyParents = (bool) ($args['only_parents'] ?? false);

        $query = Category::active()
            ->with(['parent:id,name,slug', 'children' => fn ($cq) => $cq->active()->orderBy('sort_order')])
            ->withCount([
                'services as active_services_count' => fn ($sq) => $sq->active(),
                'products as active_products_count' => fn ($pq) => $pq->active(),
            ])
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($parentSlug !== '') {
            $parent = Category::active()->where('slug', $parentSlug)->first();
            if (! $parent) {
                return ['data' => ['found' => false, 'reason' => "Parent category '{$parentSlug}' was not found."], 'cards' => []];
            }
            $query->where('parent_id', $parent->id);
        } elseif ($onlyParents) {
            $query->parents();
        }

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('description', 'like', $like));
        }

        $categories = $query->limit(10)->get();
        $results = [];
        $cards = [];

        foreach ($categories as $cat) {
            $url = '/categories/' . $cat->slug;
            $results[] = [
                'name' => $cat->name,
                'slug' => $cat->slug,
                'is_subcategory' => $cat->parent_id !== null,
                'parent_name' => $cat->parent?->name,
                'subcategories' => $cat->children->map(fn ($ch) => ['name' => $ch->name, 'slug' => $ch->slug])->all(),
                'active_services_count' => (int) $cat->active_services_count,
                'active_products_count' => (int) $cat->active_products_count,
                'url' => $url,
            ];

            if (count($cards) < 4) {
                $cards[] = [
                    'type' => 'category',
                    'title' => $cat->name,
                    'subtitle' => $cat->parent ? 'Subcategory of ' . $cat->parent->name : 'Category',
                    'meta' => "{$cat->active_services_count} services · {$cat->active_products_count} products",
                    'url' => $url,
                ];
            }
        }

        return [
            'data' => [
                'found' => count($results) > 0,
                'categories' => $results,
            ],
            'cards' => $cards,
        ];
    }
}
