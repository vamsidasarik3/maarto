<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\EventRequest;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class ListMyEventRequestsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'list_my_event_requests';
    }

    public function description(): string
    {
        return 'List the signed-in verified customer’s own event performer enquiry requests and their exact statuses. Never claim an enquiry is confirmed unless status is literally "confirmed".';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'request_number' => [
                    'type' => 'STRING',
                    'description' => 'Optional exact request number (e.g. MRT-EVT-XXXXXXX).',
                ],
                'status' => [
                    'type' => 'STRING',
                    'description' => 'Optional event request status filter.',
                    'enum' => array_keys(EventRequest::STATUSES),
                ],
            ],
        ];
    }

    public function accessLevel(): string
    {
        return 'verified_customer';
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public function execute(array $args, ?User $user): array
    {
        if (! $user) {
            return ['data' => ['authorized' => false, 'error' => 'Customer login and verification required.'], 'cards' => []];
        }

        $allowedStatuses = implode(',', array_keys(EventRequest::STATUSES));
        $validator = Validator::make($args, [
            'request_number' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', "in:{$allowedStatuses}"],
        ]);
        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid event request filter.'], 'cards' => []];
        }

        $query = EventRequest::query()
            ->with(['category:id,name,slug', 'performers:id,name'])
            ->where('user_id', $user->id)
            ->latest();

        if (! empty($args['request_number'])) {
            $query->where('request_number', strtoupper(trim((string) $args['request_number'])));
        }
        if (! empty($args['status'])) {
            $query->where('status', (string) $args['status']);
        }

        $requests = $query->limit(6)->get();
        $results = [];
        $cards = [];

        foreach ($requests as $req) {
            $results[] = [
                'request_number' => $req->request_number,
                'category' => $req->category?->name,
                'performers' => $req->performers->pluck('name')->all(),
                'event_date' => $req->event_date?->toDateString(),
                'preferred_time' => $req->preferred_time,
                'city' => $req->city,
                'guest_count' => $req->guest_count,
                'budget_min_inr' => $req->budget_min !== null ? (float) $req->budget_min : null,
                'budget_max_inr' => $req->budget_max !== null ? (float) $req->budget_max : null,
                'status' => $req->status,
                'status_label' => $req->status_label,
                'is_confirmed' => $req->status === 'confirmed',
                'url' => '/my-events',
            ];

            if (count($cards) < 4) {
                $cards[] = [
                    'type' => 'event',
                    'title' => $req->request_number . ' · ' . ($req->category?->name ?? 'Event'),
                    'subtitle' => ($req->event_date?->toDateString() ?? '') . ($req->city ? ' · ' . $req->city : ''),
                    'meta' => $req->status_label,
                    'url' => '/my-events',
                ];
            }
        }

        return [
            'data' => [
                'found' => count($results) > 0,
                'event_requests' => $results,
                'confirmation_policy' => 'Only say an event request is confirmed if is_confirmed is true.',
            ],
            'cards' => $cards,
        ];
    }
}
