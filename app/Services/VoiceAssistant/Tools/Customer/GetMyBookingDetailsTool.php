<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\ServiceBooking;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class GetMyBookingDetailsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'get_my_booking_details';
    }

    public function description(): string
    {
        return 'Retrieve verified details of a specific service booking belonging to the signed-in customer by booking number. Never exposes private verification PINs or phone numbers.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'booking_number' => [
                    'type' => 'STRING',
                    'description' => 'Exact Maarto booking number (e.g. MRT-XXXXXXXX).',
                ],
            ],
            'required' => ['booking_number'],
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
            'booking_number' => ['required', 'string', 'max:50'],
        ]);
        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Please provide a valid booking number.'], 'cards' => []];
        }

        $bookingNumber = strtoupper(trim((string) $args['booking_number']));

        $booking = ServiceBooking::query()
            ->with('service:id,title,slug,duration_minutes')
            ->where('user_id', $user->id)
            ->where('booking_number', $bookingNumber)
            ->first();

        if (! $booking) {
            return [
                'data' => ['found' => false, 'reason' => "Booking '{$bookingNumber}' was not found under your account."],
                'cards' => [],
            ];
        }

        $snapshot = is_array($booking->address_snapshot) ? $booking->address_snapshot : [];
        $url = '/my-bookings/' . $booking->id;

        return [
            'data' => [
                'found' => true,
                'booking' => [
                    'booking_number' => $booking->booking_number,
                    'service_title' => $booking->service?->title ?? 'Service',
                    'scheduled_date' => $booking->scheduled_date?->toDateString(),
                    'scheduled_slot' => $booking->scheduled_slot,
                    'status' => $booking->status,
                    'payment_status' => $booking->payment_status,
                    'payment_method' => $booking->payment_method,
                    'selected_addons' => is_array($booking->selected_addons) ? $booking->selected_addons : [],
                    'extra_parts_status' => $booking->extra_parts_status,
                    'extra_parts_total_inr' => (float) $booking->extra_parts_total,
                    'extra_parts' => is_array($booking->extra_parts) ? $booking->extra_parts : [],
                    'total_amount_inr' => (float) $booking->total_amount,
                    'technician_assigned' => ! empty($booking->technician_name),
                    'technician_name' => $booking->technician_name,
                    'pin_verified' => $booking->pin_verified_at !== null,
                    'service_city' => $snapshot['city'] ?? null,
                    'url' => $url,
                ],
                'privacy_note' => 'For security, verification PINs and technician phone numbers are hidden in voice replies; view them directly on the booking page.',
            ],
            'cards' => [
                [
                    'type' => 'booking',
                    'title' => $booking->booking_number,
                    'subtitle' => $booking->service?->title ?? 'Service',
                    'price' => '₹' . number_format((float) $booking->total_amount, 0),
                    'meta' => ucfirst(str_replace('_', ' ', (string) $booking->status)),
                    'url' => $url,
                ],
            ],
        ];
    }
}
