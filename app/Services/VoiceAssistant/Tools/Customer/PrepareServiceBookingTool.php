<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\AiConversation;
use App\Models\AiPendingAction;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PrepareServiceBookingTool implements VoiceToolInterface
{
    public const VALID_SLOTS = ['09:00-11:00', '11:00-13:00', '14:00-16:00', '16:00-18:00'];

    public function name(): string
    {
        return 'prepare_service_booking';
    }

    public function description(): string
    {
        return 'Prepare a service booking draft for a signed-in verified customer. Requires service, date (today or future), and one valid slot (09:00-11:00, 11:00-13:00, 14:00-16:00, 16:00-18:00). Always requires explicit confirmation before creating the booking.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'service_slug' => ['type' => 'STRING', 'description' => 'Exact service slug from search_services.'],
                'service_title' => ['type' => 'STRING', 'description' => 'Service title if slug is unknown.'],
                'scheduled_date' => ['type' => 'STRING', 'description' => 'Date in YYYY-MM-DD format (today or future).'],
                'scheduled_slot' => [
                    'type' => 'STRING',
                    'description' => 'Preferred time slot.',
                    'enum' => self::VALID_SLOTS,
                ],
                'requirements' => ['type' => 'STRING', 'description' => 'Optional short notes for the technician.'],
            ],
            'required' => ['scheduled_date', 'scheduled_slot'],
        ];
    }

    public function accessLevel(): string
    {
        return 'verified_customer';
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public function execute(array $args, ?User $user): array
    {
        return $this->prepareDraft($args, $user, null, '');
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function prepareDraft(array $args, ?User $user, ?AiConversation $conversation, string $sessionId): array
    {
        if (! $user) {
            return ['data' => ['draft_created' => false, 'authorized' => false, 'error' => 'Please sign in and verify your account to book a service.']];
        }

        $slotsRule = implode(',', self::VALID_SLOTS);
        $validator = Validator::make($args, [
            'service_slug' => ['nullable', 'string', 'max:160'],
            'service_title' => ['nullable', 'string', 'max:160'],
            'scheduled_date' => ['required', 'date', 'after_or_equal:today'],
            'scheduled_slot' => ['required', "in:{$slotsRule}"],
            'requirements' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return [
                'data' => [
                    'draft_created' => false,
                    'needs_clarification' => true,
                    'valid_slots' => self::VALID_SLOTS,
                    'error' => implode(' ', $validator->errors()->all()),
                ],
            ];
        }

        $slug = trim((string) ($args['service_slug'] ?? ''));
        $title = trim((string) ($args['service_title'] ?? ''));
        if ($slug === '' && $title === '') {
            return ['data' => ['draft_created' => false, 'needs_clarification' => true, 'error' => 'Which Maarto service would you like to book?']];
        }

        $query = Service::active();
        if ($slug !== '') {
            $query->where('slug', $slug);
        } else {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $title) . '%';
            $query->where('title', 'like', $like);
        }

        $service = $query->first();
        if (! $service) {
            return ['data' => ['draft_created' => false, 'error' => 'That service was not found or is currently inactive.']];
        }

        $date = (string) $args['scheduled_date'];
        $slot = (string) $args['scheduled_slot'];

        $duplicate = ServiceBooking::query()
            ->where('user_id', $user->id)
            ->where('service_id', $service->id)
            ->whereDate('scheduled_date', $date)
            ->where('scheduled_slot', $slot)
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($duplicate) {
            return ['data' => ['draft_created' => false, 'error' => 'You already have an active booking for this service at that date and time slot.']];
        }

        $defaultAddress = $user->addresses()->where('is_default', true)->first();
        $addressNote = $defaultAddress ? " at {$defaultAddress->label} ({$defaultAddress->city})" : ' (add an address later in My Bookings)';
        $summary = "Book {$service->title} on {$date} ({$slot}){$addressNote} — Starting from ₹" . number_format((float) $service->starting_price, 0);

        $pending = $conversation ? AiPendingAction::create([
            'token' => (string) Str::uuid(),
            'ai_conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'session_id' => null,
            'tool_name' => $this->name(),
            'arguments' => [
                'service_id' => $service->id,
                'address_id' => $defaultAddress?->id,
                'scheduled_date' => $date,
                'scheduled_slot' => $slot,
                'requirements' => mb_substr(trim((string) ($args['requirements'] ?? '')), 0, 500) ?: null,
            ],
            'summary_text' => $summary,
            'status' => 'pending',
            'expires_at' => now()->addMinutes(5),
        ]) : null;

        return [
            'data' => [
                'draft_created' => $pending !== null,
                'requires_confirmation' => true,
                'status' => 'pending_customer_confirmation',
                'summary' => $summary,
                'note' => 'Do NOT claim the booking is created or confirmed yet. Ask the customer to tap Confirm Booking.',
            ],
            'pending_confirmation' => $pending ? [
                'action_token' => $pending->token,
                'tool_name' => $pending->tool_name,
                'title' => 'Confirm Service Booking',
                'summary' => $summary,
                'confirm_label' => 'Confirm Booking',
                'expires_at' => $pending->expires_at->toIso8601String(),
            ] : null,
        ];
    }
}
