<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class ListMyOrdersTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'list_my_orders';
    }

    public function description(): string
    {
        return 'List the signed-in verified customer’s own Maarto product orders with exact order numbers, statuses, payment statuses, and totals.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'status' => [
                    'type' => 'STRING',
                    'description' => 'Optional order status filter.',
                    'enum' => ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'],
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
            'status' => ['nullable', 'in:pending,confirmed,processing,shipped,delivered,cancelled'],
        ]);
        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid order status filter.'], 'cards' => []];
        }

        $query = Order::query()
            ->withCount('items')
            ->where('user_id', $user->id)
            ->latest();

        if (! empty($args['status'])) {
            $query->where('status', (string) $args['status']);
        }

        $orders = $query->limit(6)->get();
        $results = [];
        $cards = [];

        foreach ($orders as $order) {
            $url = '/my-orders/' . $order->id;
            $results[] = [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'items_count' => (int) $order->items_count,
                'total_amount_inr' => (float) $order->total_amount,
                'payable_amount_inr' => (float) ($order->payable_amount ?? $order->total_amount),
                'placed_on' => $order->created_at?->toDateString(),
                'tracking_number' => $order->tracking_number,
                'url' => $url,
            ];

            if (count($cards) < 4) {
                $cards[] = [
                    'type' => 'order',
                    'title' => $order->order_number,
                    'subtitle' => ucfirst((string) $order->status) . ' · ' . $order->items_count . ' item(s)',
                    'price' => '₹' . number_format((float) $order->total_amount, 0),
                    'meta' => 'Payment: ' . ucfirst((string) $order->payment_status),
                    'url' => $url,
                ];
            }
        }

        return [
            'data' => [
                'found' => count($results) > 0,
                'orders' => $results,
                'note' => count($results) > 0
                    ? 'Only quote exact order numbers, statuses, and amounts returned above.'
                    : 'No orders matched for this customer account.',
            ],
            'cards' => $cards,
        ];
    }
}
