<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class SearchEventsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'search_events';
    }

    public function description(): string
    {
        return 'Search Maarto event categories, performers/acts, descriptions, starting prices, and explain the event-booking enquiry process and requirements. Events are consultation enquiries — never confirmed instantly.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Optional keyword (e.g. wedding, birthday, DJ, magician, corporate).',
                ],
                'category_slug' => [
                    'type' => 'STRING',
                    'description' => 'Optional event category slug.',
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
            'category_slug' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid event search parameters.'], 'cards' => []];
        }

        $q = trim((string) ($args['query'] ?? ''));
        $catSlug = trim((string) ($args['category_slug'] ?? ''));
        $like = $q !== '' ? '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%' : null;

        $catQuery = EventCategory::active()->orderBy('display_order');
        if ($catSlug !== '') {
            $catQuery->where('slug', $catSlug);
        } elseif ($like) {
            $catQuery->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('description', 'like', $like));
        }
        $categories = $catQuery->limit(6)->get();

        $perfQuery = EventPerformer::active()->with('category:id,name,slug')->orderBy('display_order');
        if ($catSlug !== '') {
            $perfQuery->whereHas('category', fn ($cq) => $cq->where('slug', $catSlug));
        }
        if ($like) {
            $perfQuery->where(fn ($sub) => $sub->where('name', 'like', $like)
                ->orWhere('category_label', 'like', $like)
                ->orWhere('description', 'like', $like));
        }
        $performers = $perfQuery->limit(8)->get();

        $cards = [];
        foreach ($categories->take(3) as $cat) {
            $cards[] = [
                'type' => 'event',
                'title' => $cat->name,
                'subtitle' => 'Event Enquiry',
                'url' => '/events/' . $cat->slug,
            ];
        }
        if (count($cards) < 4) {
            foreach ($performers->take(4 - count($cards)) as $perf) {
                $cards[] = [
                    'type' => 'performer',
                    'title' => $perf->name,
                    'subtitle' => $perf->category_label ?? ($perf->category?->name ?? 'Performer'),
                    'price' => $perf->starting_price !== null ? 'From ₹' . number_format((float) $perf->starting_price, 0) : null,
                    'url' => $perf->category ? '/events/' . $perf->category->slug : '/events',
                ];
            }
        }

        $eventsUrl = ($categories->count() === 1 && $catSlug !== '')
            ? '/events/' . $categories->first()->slug
            : ($categories->count() === 1 && $q !== '' ? '/events/' . $categories->first()->slug : '/events');

        $actions = ($categories->isNotEmpty() || $performers->isNotEmpty())
            ? [[
                'type' => 'open_page',
                'destination' => 'events',
                'url' => $eventsUrl,
                'label' => 'Open Events',
                'auto' => true,
            ]]
            : [];

        return [
            'data' => [
                'found' => $categories->isNotEmpty() || $performers->isNotEmpty(),
                'workflow' => 'consultation_enquiry_only',
                'results_page_url' => $eventsUrl,
                'categories' => $categories->map(fn ($c) => [
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'description' => $c->description ? mb_substr(strip_tags((string) $c->description), 0, 220) : null,
                    'url' => '/events/' . $c->slug,
                ])->all(),
                'performers' => $performers->map(fn ($p) => [
                    'name' => $p->name,
                    'category' => $p->category?->name,
                    'category_label' => $p->category_label,
                    'description' => $p->description ? mb_substr(strip_tags((string) $p->description), 0, 200) : null,
                    'starting_price_inr' => $p->starting_price !== null ? (float) $p->starting_price : null,
                ])->all(),
                'booking_requirements' => [
                    'event_category',
                    'at_least_one_performer',
                    'customer_name',
                    'mobile_number',
                    'event_date (today or future)',
                    'venue_address_and_city',
                ],
                'booking_process' => 'Customers choose an event category, pick one or more performers, submit an enquiry form with date/venue/budget/guest count, receive a MRT-EVT reference number, and wait for the Maarto Events team to contact them with quotation and availability confirmation.',
                'confirmation_policy' => 'NEVER claim a performer or event is booked or confirmed — submissions are consultation enquiries only until confirmed by the Maarto Events team.',
            ],
            'cards' => $cards,
            'actions' => $actions,
        ];
    }
}
