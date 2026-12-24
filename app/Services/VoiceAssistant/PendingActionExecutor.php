<?php

namespace App\Services\VoiceAssistant;

use App\Models\AiPendingAction;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\Commerce\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PendingActionExecutor
{
    public function __construct(private readonly CartService $cartService)
    {
    }

    /**
     * Execute or cancel a confirmed AiPendingAction safely inside a DB transaction.
     *
     * @return array{http_status: int, body: array<string, mixed>}
     */
    public function handle(
        string $token,
        string $decision,
        ?User $user,
        string $sessionId,
        Request $request
    ): array {
        $pending = AiPendingAction::query()->where('token', $token)->first();

        if (! $pending || ! $pending->isOwnedBy($user, $sessionId)) {
            return [
                'http_status' => 404,
                'body' => ['ok' => false, 'message' => 'Pending confirmation was not found or belongs to another session.'],
            ];
        }

        if ($pending->status !== 'pending') {
            return [
                'http_status' => 409,
                'body' => ['ok' => false, 'message' => 'This action has already been processed.'],
            ];
        }

        if ($pending->expires_at && $pending->expires_at->isPast()) {
            $pending->forceFill(['status' => 'expired'])->save();

            return [
                'http_status' => 410,
                'body' => ['ok' => false, 'message' => 'This confirmation expired. Please ask again to create a fresh request.'],
            ];
        }

        if ($decision === 'cancel') {
            $pending->forceFill(['status' => 'cancelled', 'executed_at' => now()])->save();

            return [
                'http_status' => 200,
                'body' => ['ok' => true, 'status' => 'cancelled', 'message' => 'Okay, I cancelled that action. Nothing was changed.'],
            ];
        }

        // Consequential customer-account actions require verified customer
        if (in_array($pending->tool_name, ['prepare_service_booking', 'submit_support_ticket'], true)) {
            if (! $user || ! $user->isActive() || (! $user->hasVerifiedEmail() && ! $user->hasVerifiedPhone())) {
                return [
                    'http_status' => 403,
                    'body' => ['ok' => false, 'message' => 'Please sign in and verify your account before confirming this action.'],
                ];
            }
        }

        return DB::transaction(function () use ($pending, $user, $request) {
            /** @var AiPendingAction $locked */
            $locked = AiPendingAction::query()->where('id', $pending->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return [
                    'http_status' => 409,
                    'body' => ['ok' => false, 'message' => 'This action has already been processed.'],
                ];
            }

            $args = is_array($locked->arguments) ? $locked->arguments : [];

            $outcome = match ($locked->tool_name) {
                'add_to_cart' => $this->executeAddToCart($args, $request),
                'prepare_service_booking' => $this->executeServiceBooking($args, $user),
                'submit_support_ticket' => $this->executeSupportTicket($args, $user),
                default => ['ok' => false, 'http_status' => 422, 'message' => 'Unsupported confirmation action.'],
            };

            if ($outcome['ok']) {
                $locked->forceFill(['status' => 'executed', 'executed_at' => now()])->save();
            }

            return [
                'http_status' => $outcome['http_status'] ?? ($outcome['ok'] ? 200 : 422),
                'body' => $outcome,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function executeAddToCart(array $args, Request $request): array
    {
        $product = Product::active()->find((int) ($args['product_id'] ?? 0));
        $qty = max(1, min(20, (int) ($args['quantity'] ?? 1)));
        $variant = ! empty($args['variant']) ? (string) $args['variant'] : null;

        if (! $product || ! $product->isInStock()) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'This product is no longer available or is out of stock.'];
        }

        $cart = $this->cartService->resolve($request, true);
        $existing = $cart->items()->where('product_id', $product->id)->where('variant', $variant)->first();
        $desiredQty = ($existing?->quantity ?? 0) + $qty;

        if ($desiredQty > (int) $product->stock_qty) {
            return ['ok' => false, 'http_status' => 422, 'message' => "Only {$product->stock_qty} unit(s) available in stock."];
        }

        if ($existing) {
            $existing->update(['quantity' => $desiredQty, 'unit_price' => $product->price]);
        } else {
            $cart->items()->create([
                'product_id' => $product->id,
                'variant' => $variant,
                'quantity' => $qty,
                'unit_price' => $product->price,
            ]);
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'status' => 'executed',
            'message' => "Added {$qty} × {$product->title} to your cart.",
            'cards' => [
                ['type' => 'cart', 'title' => 'View Shopping Cart', 'subtitle' => "{$product->title} added", 'url' => '/cart'],
            ],
            'actions' => [
                ['type' => 'open_page', 'destination' => 'cart', 'url' => '/cart', 'label' => 'Open Cart', 'auto' => false],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function executeServiceBooking(array $args, User $user): array
    {
        $service = Service::active()->find((int) ($args['service_id'] ?? 0));
        if (! $service) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Selected service is no longer active.'];
        }

        $date = (string) ($args['scheduled_date'] ?? '');
        $slot = (string) ($args['scheduled_slot'] ?? '');

        $duplicate = ServiceBooking::query()
            ->where('user_id', $user->id)
            ->where('service_id', $service->id)
            ->whereDate('scheduled_date', $date)
            ->where('scheduled_slot', $slot)
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($duplicate) {
            return ['ok' => false, 'http_status' => 409, 'message' => 'You already have an active booking for that service, date, and slot.'];
        }

        $address = ! empty($args['address_id'])
            ? $user->addresses()->where('id', (int) $args['address_id'])->first()
            : $user->addresses()->where('is_default', true)->first();

        $booking = ServiceBooking::create([
            'booking_number' => 'MRT-' . strtoupper(Str::random(8)),
            'user_id' => $user->id,
            'service_id' => $service->id,
            'address_id' => $address?->id,
            'address_snapshot' => $address?->toSnapshot(),
            'scheduled_date' => $date,
            'scheduled_slot' => $slot,
            'selected_addons' => [],
            'requirements' => $args['requirements'] ?? null,
            'total_amount' => $service->starting_price,
            'status' => 'pending',
            'verification_pin' => (string) random_int(1000, 9999),
        ]);

        return [
            'ok' => true,
            'http_status' => 200,
            'status' => 'executed',
            'reference_number' => $booking->booking_number,
            'message' => "Service booking {$booking->booking_number} submitted for {$service->title} on {$date} ({$slot}). Status: Pending confirmation.",
            'cards' => [
                ['type' => 'booking', 'title' => $booking->booking_number, 'subtitle' => $service->title, 'price' => '₹' . number_format((float) $booking->total_amount, 0), 'url' => '/my-bookings/' . $booking->id],
            ],
            'actions' => [
                ['type' => 'open_page', 'destination' => 'bookings', 'url' => '/my-bookings', 'label' => 'View My Bookings', 'auto' => false],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function executeSupportTicket(array $args, User $user): array
    {
        $ticket = SupportTicket::create([
            'ticket_number' => 'MRT-TKT-' . strtoupper(Str::random(6)),
            'user_id' => $user->id,
            'category' => (string) ($args['category'] ?? 'general'),
            'priority' => (string) ($args['priority'] ?? 'normal'),
            'subject' => (string) ($args['subject'] ?? 'Customer support request'),
            'message' => (string) ($args['message'] ?? ''),
            'status' => 'open',
        ]);

        SupportTicketReply::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'sender_type' => 'customer',
            'message' => $ticket->message,
        ]);

        return [
            'ok' => true,
            'http_status' => 200,
            'status' => 'executed',
            'reference_number' => $ticket->ticket_number,
            'message' => "Support ticket {$ticket->ticket_number} created! Our team will respond shortly.",
            'cards' => [
                ['type' => 'support', 'title' => $ticket->ticket_number, 'subtitle' => $ticket->subject, 'meta' => 'Open', 'url' => '/support/' . $ticket->id],
            ],
            'actions' => [
                ['type' => 'open_page', 'destination' => 'support', 'url' => '/support', 'label' => 'Open Support', 'auto' => false],
            ],
        ];
    }
}
