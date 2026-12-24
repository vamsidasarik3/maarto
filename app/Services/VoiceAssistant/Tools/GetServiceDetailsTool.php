<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class GetServiceDetailsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'get_service_details';
    }

    public function description(): string
    {
        return 'Retrieve verified details for a specific Maarto service including description, starting price, duration, included features, add-ons, standard time slots, and approved reviews.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'slug' => ['type' => 'STRING', 'description' => 'Exact service slug.'],
                'title' => ['type' => 'STRING', 'description' => 'Service title if slug is unknown.'],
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
            return ['data' => ['found' => false, 'error' => 'Invalid service lookup parameters.'], 'cards' => []];
        }

        $slug = trim((string) ($args['slug'] ?? ''));
        $title = trim((string) ($args['title'] ?? ''));

        if ($slug === '' && $title === '') {
            return ['data' => ['found' => false, 'needs_clarification' => true, 'reason' => 'Please specify a service slug or title.'], 'cards' => []];
        }

        $query = Service::active()->with(['category:id,name,slug', 'subcategory:id,name,slug']);
        if ($slug !== '') {
            $query->where('slug', $slug);
        } else {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $title) . '%';
            $query->where('title', 'like', $like);
        }

        $service = $query->first();
        if (! $service) {
            return ['data' => ['found' => false, 'reason' => 'No active service matched that slug or title.'], 'cards' => []];
        }

        $reviews = $service->approvedReviews()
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

        $url = '/services/' . $service->slug;

        return [
            'data' => [
                'found' => true,
                'service' => [
                    'title' => $service->title,
                    'slug' => $service->slug,
                    'category' => $service->category?->name,
                    'subcategory' => $service->subcategory?->name,
                    'short_description' => $service->short_description,
                    'description' => $service->description ? mb_substr(strip_tags((string) $service->description), 0, 600) : null,
                    'starting_price_inr' => (float) $service->starting_price,
                    'duration_minutes' => $service->duration_minutes,
                    'included_features' => is_array($service->included_features) ? $service->included_features : [],
                    'addons' => is_array($service->addons) ? $service->addons : [],
                    'rating_avg' => (float) $service->rating_avg,
                    'rating_count' => (int) $service->rating_count,
                    'standard_booking_slots' => ['09:00-11:00', '11:00-13:00', '14:00-16:00', '16:00-18:00'],
                    'url' => $url,
                ],
                'recent_approved_reviews' => $reviews,
                'service_providers_module_available' => false,
                'availability_note' => 'Live per-slot provider availability is not tracked publicly; a verified technician is assigned after booking confirmation. Extra spare parts require customer approval.',
            ],
            'cards' => [
                [
                    'type' => 'service',
                    'title' => $service->title,
                    'subtitle' => $service->category?->name ?? 'Home Service',
                    'price' => 'From ₹' . number_format((float) $service->starting_price, 0),
                    'meta' => $service->duration_minutes ? "{$service->duration_minutes} mins" : null,
                    'url' => $url,
                ],
            ],
        ];
    }
}
