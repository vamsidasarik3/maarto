<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\User;
use App\Services\Commerce\CartService;
use App\Services\Commerce\PricingService;

class GetCartSummaryTool implements VoiceToolInterface
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly PricingService $pricingService,
    ) {
    }

    public function name(): string
    {
        return 'get_cart_summary';
    }

    public function description(): string
    {
        return 'Read the customer’s actual Maarto shopping cart items, quantities, subtotal, discounts, tax, delivery charge, and payable total.';
    }

    public function parametersSchema(): array
    {
        return ['type' => 'OBJECT', 'properties' => new \stdClass()];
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
        $request = request();
        $cart = $this->cartService->resolve($request, false);

        if (! $cart || $cart->items()->count() === 0) {
            return [
                'data' => [
                    'empty' => true,
                    'items' => [],
                    'total_amount_inr' => 0.0,
                    'message' => 'Your Maarto shopping cart is currently empty.',
                ],
                'cards' => [['type' => 'cart', 'title' => 'Shopping Cart', 'subtitle' => 'Empty', 'url' => '/cart']],
            ];
        }

        $cart->load('items.product');
        $defaultPostal = $user?->addresses()->where('is_default', true)->value('postal_code');
        $pricing = $this->pricingService->calculate($cart, $defaultPostal, $user);

        $items = $cart->items->map(fn ($item) => [
            'title' => $item->product?->title ?? 'Product',
            'variant' => $item->variant,
            'quantity' => (int) $item->quantity,
            'unit_price_inr' => (float) ($pricing['item_breakdowns'][$item->id]['live_unit_price'] ?? $item->unit_price),
            'line_total_inr' => (float) ($pricing['item_breakdowns'][$item->id]['line_total'] ?? 0),
        ])->values()->all();

        return [
            'data' => [
                'empty' => false,
                'items_count' => count($items),
                'items' => $items,
                'subtotal_inr' => (float) $pricing['subtotal'],
                'coupon_code' => $pricing['applied_coupon']?->code,
                'coupon_discount_inr' => (float) $pricing['coupon_discount'],
                'tax_amount_inr' => (float) $pricing['tax_amount'],
                'delivery_charge_inr' => (float) $pricing['delivery_charge'],
                'total_amount_inr' => (float) $pricing['total_amount'],
                'payable_amount_inr' => (float) $pricing['payable_amount'],
                'warnings' => array_column($pricing['warnings'] ?? [], 'message'),
                'cart_url' => '/cart',
            ],
            'cards' => [
                [
                    'type' => 'cart',
                    'title' => 'Shopping Cart (' . count($items) . ' item(s))',
                    'subtitle' => 'Delivery: ₹' . number_format((float) $pricing['delivery_charge'], 0),
                    'price' => '₹' . number_format((float) $pricing['total_amount'], 0),
                    'url' => '/cart',
                ],
            ],
        ];
    }
}
