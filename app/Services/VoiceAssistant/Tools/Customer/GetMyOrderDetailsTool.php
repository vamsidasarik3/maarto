<?php

namespace App\Services\VoiceAssistant\Tools\Customer;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class GetMyOrderDetailsTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'get_my_order_details';
    }

    public function description(): string
    {
        return 'Retrieve verified details of a specific order belonging to the signed-in customer by order number (items, pricing breakdown, delivery tracking, status).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'order_number' => [
                    'type' => 'STRING',
                    'description' => 'Exact Maarto order number (e.g. MRT-ORD-XXXXXXX).',
                ],
            ],
            'required' => ['order_number'],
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
            'order_number' => ['required', 'string', 'max:50'],
        ]);
        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Please provide a valid order number.'], 'cards' => []];
        }

        $orderNumber = strtoupper(trim((string) $args['order_number']));

        // Strictly scoped to authenticated owner — never reveals whether another user owns an order
        $order = Order::query()
            ->with('items')
            ->where('user_id', $user->id)
            ->where('order_number', $orderNumber)
            ->first();

        if (! $order) {
            return [
                'data' => ['found' => false, 'reason' => "Order '{$orderNumber}' was not found under your account."],
                'cards' => [],
            ];
        }

        $snapshot = is_array($order->address_snapshot) ? $order->address_snapshot : [];
        $url = '/my-orders/' . $order->id;

        return [
            'data' => [
                'found' => true,
                'order' => [
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'payment_method' => $order->payment_method,
                    'placed_on' => $order->created_at?->toDateString(),
                    'delivered_at' => $order->delivered_at?->toDateString(),
                    'tracking_number' => $order->tracking_number,
                    'shipping_carrier' => $order->shipping_carrier,
                    'delivery_city' => $snapshot['city'] ?? null,
                    'delivery_label' => $snapshot['label'] ?? null,
                    'coupon_code' => $order->coupon_code,
                    'subtotal_inr' => (float) $order->subtotal,
                    'discount_amount_inr' => (float) $order->discount_amount,
                    'tax_amount_inr' => (float) $order->tax_amount,
                    'delivery_charge_inr' => (float) $order->delivery_charge,
                    'wallet_applied_inr' => (float) $order->wallet_applied,
                    'total_amount_inr' => (float) $order->total_amount,
                    'payable_amount_inr' => (float) ($order->payable_amount ?? $order->total_amount),
                    'items' => $order->items->map(fn ($item) => [
                        'title' => $item->product_title,
                        'variant' => $item->variant,
                        'quantity' => (int) $item->quantity,
                        'unit_price_inr' => (float) $item->unit_price,
                        'line_total_inr' => (float) $item->line_total,
                    ])->all(),
                    'url' => $url,
                ],
            ],
            'cards' => [
                [
                    'type' => 'order',
                    'title' => $order->order_number,
                    'subtitle' => ucfirst((string) $order->status),
                    'price' => '₹' . number_format((float) $order->total_amount, 0),
                    'meta' => 'Payment: ' . ucfirst((string) $order->payment_status),
                    'url' => $url,
                ],
            ],
        ];
    }
}
