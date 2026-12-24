<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class SearchServicesTool implements VoiceToolInterface
{
    private const STANDARD_SLOTS = ['09:00-11:00', '11:00-13:00', '14:00-16:00', '16:00-18:00'];

    public function name(): string
    {
        return 'search_services';
    }

    public function description(): string
    {
        return 'Search active Maarto home services by keyword, category, subcategory, max price, or rating. Note: Maarto does not expose a separate public directory of individual service providers or live real-time technician slot counts.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Service name or description keyword (e.g. electrician, plumbing, AC repair, cleaning).',
                ],
                'category' => [
                    'type' => 'STRING',
                    'description' => 'Optional category name or slug.',
                ],
                'subcategory' => [
                    'type' => 'STRING',
                    'description' => 'Optional subcategory name or slug.',
                ],
                'city' => [
                    'type' => 'STRING',
                    'description' => 'Optional customer city/area if provided.',
                ],
                'max_price' => [
                    'type' => 'NUMBER',
                    'description' => 'Optional maximum starting price in INR.',
                ],
                'min_rating' => [
                    'type' => 'NUMBER',
                    'description' => 'Optional minimum average rating (0 to 5).',
                ],
                'sort' => [
                    'type' => 'STRING',
                    'description' => 'Sort order for results.',
                    'enum' => ['latest', 'price_asc', 'price_desc', 'rating_desc'],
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
            'city' => ['nullable', 'string', 'max:80'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'min_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'sort' => ['nullable', 'in:latest,price_asc,price_desc,rating_desc'],
        ]);

        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid service search parameters.'], 'cards' => []];
        }

        $v = $validator->validated();
        $q = trim((string) ($v['query'] ?? ''));
        $cat = trim((string) ($v['category'] ?? ''));
        $sub = trim((string) ($v['subcategory'] ?? ''));
        $city = trim((string) ($v['city'] ?? ($user?->default_city ?? '')));
        $maxPrice = isset($v['max_price']) ? (float) $v['max_price'] : null;
        $minRating = isset($v['min_rating']) ? (float) $v['min_rating'] : null;
        $sort = (string) ($v['sort'] ?? 'latest');

        $query = Service::active()->with(['category:id,name,slug', 'subcategory:id,name,slug']);

        if ($q !== '') {
            $like = '%' . $this->escapeLike($q) . '%';
            $query->where(function ($subQ) use ($like) {
                $subQ->where('title', 'like', $like)
                    ->orWhere('short_description', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like))
                    ->orWhereHas('subcategory', fn ($scq) => $scq->where('name', 'like', $like));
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

        if ($maxPrice !== null) {
            $query->where('starting_price', '<=', $maxPrice);
        }

        if ($minRating !== null) {
            $query->where('rating_avg', '>=', $minRating);
        }

        match ($sort) {
            'price_asc' => $query->orderBy('starting_price', 'asc'),
            'price_desc' => $query->orderBy('starting_price', 'desc'),
            'rating_desc' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            default => $query->orderByDesc('is_featured')->latest(),
        };

        $totalMatching = (clone $query)->count();
        $services = $query->limit(6)->get();

        $results = [];
        $cards = [];

        foreach ($services as $svc) {
            $url = '/services/' . $svc->slug;
            $results[] = [
                'id' => $svc->id,
                'title' => $svc->title,
                'slug' => $svc->slug,
                'category' => $svc->category?->name,
                'subcategory' => $svc->subcategory?->name,
                'short_description' => $svc->short_description,
                'starting_price_inr' => (float) $svc->starting_price,
                'duration_minutes' => $svc->duration_minutes,
                'rating_avg' => (float) $svc->rating_avg,
                'rating_count' => (int) $svc->rating_count,
                'url' => $url,
            ];

            $cards[] = [
                'type' => 'service',
                'title' => $svc->title,
                'subtitle' => $svc->category?->name ?? 'Home Service',
                'price' => 'From ₹' . number_format((float) $svc->starting_price, 0),
                'meta' => $svc->duration_minutes ? "{$svc->duration_minutes} mins" : null,
                'url' => $url,
            ];
        }

        $browseParams = array_filter([
            'type' => 'services',
            'q' => $q !== '' ? $q : null,
            'max_price' => $maxPrice,
            'min_rating' => $minRating,
            'sort' => $sort !== 'latest' ? $sort : null,
        ], fn ($val) => $val !== null && $val !== '');

        $browseUrl = route('browse', $browseParams, false);

        $actions = [];
        if (count($results) > 0) {
            $actions[] = [
                'type' => 'open_page',
                'destination' => 'services',
                'url' => $browseUrl,
                'label' => $q !== '' ? "Services: {$q}" : 'All Services',
                'auto' => true,
            ];
        }

        return [
            'data' => [
                'found' => count($results) > 0,
                'total_matching' => $totalMatching,
                'city_context' => $city !== '' ? $city : null,
                'location_missing' => $city === '',
                'results_page_url' => $browseUrl,
                'services' => $results,
                'standard_booking_slots' => self::STANDARD_SLOTS,
                'service_providers_module_available' => false,
                'availability_note' => 'Maarto currently does not maintain a separate live service-provider directory or per-slot capacity table. Services use standard booking slots and a verified technician is assigned after booking confirmation. Ask for the customer’s city/area if needed. When results are found, the filtered Services page opens automatically — do not tell them to click a link.',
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
