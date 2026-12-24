<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\AiConversation;
use App\Models\AiPendingAction;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AddToCartTool implements VoiceToolInterface
{
    public function name(): string
    {
        return 'add_to_cart';
    }

    public function description(): string
    {
        return 'Draft adding an active, in-stock Maarto product to the customer’s shopping cart. Always asks the customer for explicit confirmation before modifying the cart — never claim the item is already added until confirmed.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'product_slug' => ['type' => 'STRING', 'description' => 'Exact product slug from search_products.'],
                'product_title' => ['type' => 'STRING', 'description' => 'Product title if slug is unknown.'],
                'quantity' => ['type' => 'INTEGER', 'description' => 'Quantity to add (1 to 20).'],
                'variant' => ['type' => 'STRING', 'description' => 'Optional variant name if the product has variants.'],
            ],
        ];
    }

    public function accessLevel(): string
    {
        return 'public';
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
        $validator = Validator::make($args, [
            'product_slug' => ['nullable', 'string', 'max:160'],
            'product_title' => ['nullable', 'string', 'max:160'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'variant' => ['nullable', 'string', 'max:120'],
        ]);
        if ($validator->fails()) {
            return ['data' => ['draft_created' => false, 'error' => 'Invalid add-to-cart parameters.']];
        }

        $slug = trim((string) ($args['product_slug'] ?? ''));
        $title = trim((string) ($args['product_title'] ?? ''));
        $qty = max(1, min(20, (int) ($args['quantity'] ?? 1)));
        $variant = trim((string) ($args['variant'] ?? ''));

        if ($slug === '' && $title === '') {
            return ['data' => ['draft_created' => false, 'needs_clarification' => true, 'error' => 'Please specify which product to add to your cart.']];
        }

        $query = Product::active();
        if ($slug !== '') {
            $query->where('slug', $slug);
        } else {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $title) . '%';
            $query->where('title', 'like', $like);
        }

        $product = $query->first();
        if (! $product) {
            return ['data' => ['draft_created' => false, 'error' => 'That product was not found or is currently unavailable.']];
        }
        if (! $product->isInStock() || (int) $product->stock_qty < $qty) {
            return ['data' => ['draft_created' => false, 'error' => "Only {$product->stock_qty} unit(s) of {$product->title} are in stock."]];
        }

        if (! empty($product->variants)) {
            if ($variant === '') {
                return [
                    'data' => [
                        'draft_created' => false,
                        'needs_clarification' => true,
                        'available_variants' => $product->variants,
                        'error' => "Please choose a variant for {$product->title}: " . implode(', ', $product->variants),
                    ],
                ];
            }
            if (! in_array($variant, $product->variants, true)) {
                return [
                    'data' => [
                        'draft_created' => false,
                        'available_variants' => $product->variants,
                        'error' => "Variant '{$variant}' is not valid. Available variants: " . implode(', ', $product->variants),
                    ],
                ];
            }
        }

        $lineTotal = round((float) $product->price * $qty, 2);
        $variantText = $variant !== '' ? " ({$variant})" : '';
        $summary = "Add {$qty} × {$product->title}{$variantText} to cart — ₹" . number_format($lineTotal, 2);

        $pending = $conversation ? AiPendingAction::create([
            'token' => (string) Str::uuid(),
            'ai_conversation_id' => $conversation->id,
            'user_id' => $user?->id,
            'session_id' => $user ? null : $sessionId,
            'tool_name' => $this->name(),
            'arguments' => [
                'product_id' => $product->id,
                'quantity' => $qty,
                'variant' => $variant !== '' ? $variant : null,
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
                'note' => 'Do NOT say the product has already been added. Read the summary clearly and ask the customer to say Yes to confirm or No to cancel.',
            ],
            'pending_confirmation' => $pending ? [
                'action_token' => $pending->token,
                'tool_name' => $pending->tool_name,
                'title' => 'Confirm Add to Cart',
                'summary' => $summary,
                'confirm_label' => 'Add to Cart',
                'expires_at' => $pending->expires_at->toIso8601String(),
            ] : null,
        ];
    }
}
