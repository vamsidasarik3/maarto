<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\ServiceBooking;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class ListMyBookingsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'list_my_bookings';
    }

    public function description(): string
    {
        return 'List the signed-in verified customer’s own Maarto service bookings with schedule, status, payment status, and amount. Never exposes private arrival verification PINs.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'status' => [
                    'type' => 'STRING',
                    'description' => 'Optional booking status filter.',
                    'enum' => ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'],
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

        $validator = Validator::make($args, [
            'status' => ['nullable', 'in:pending,confirmed,in_progress,completed,cancelled'],
        ]);
        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid booking status filter.'], 'cards' => []];
        }

        $query = ServiceBooking::query()
            ->with('service:id,title,slug')
            ->where('user_id', $user->id)
            ->latest();

        if (! empty($args['status'])) {
            $query->where('status', (string) $args['status']);
        }

        $bookings = $query->limit(6)->get();
        $results = [];
        $cards = [];

        foreach ($bookings as $booking) {
            $url = '/my-bookings/' . $booking->id;
            $results[] = [
                'booking_number' => $booking->booking_number,
                'service_title' => $booking->service?->title ?? 'Service',
                'scheduled_date' => $booking->scheduled_date?->toDateString(),
                'scheduled_slot' => $booking->scheduled_slot,
                'status' => $booking->status,
                'payment_status' => $booking->payment_status,
                'total_amount_inr' => (float) $booking->total_amount,
                'extra_parts_status' => $booking->extra_parts_status,
                'technician_assigned' => ! empty($booking->technician_name),
                'technician_name' => $booking->technician_name,
                'url' => $url,
            ];

            if (count($cards) < 4) {
                $cards[] = [
                    'type' => 'booking',
                    'title' => $booking->booking_number . ' · ' . ($booking->service?->title ?? 'Service'),
                    'subtitle' => ($booking->scheduled_date?->toDateString() ?? '') . ' ' . ($booking->scheduled_slot ?? ''),
                    'price' => '₹' . number_format((float) $booking->total_amount, 0),
                    'meta' => ucfirst(str_replace('_', ' ', (string) $booking->status)),
                    'url' => $url,
                ];
            }
        }

        return [
            'data' => [
                'found' => count($results) > 0,
                'bookings' => $results,
                'privacy_note' => 'Private verification PINs and technician phone numbers are intentionally omitted. Direct customers to My Bookings to view them.',
            ],
            'cards' => $cards,
        ];
    }
}
