<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\AiKnowledgeEntry;
use App\Models\User;
use App\Services\Admin\SettingsService;
use Illuminate\Support\Facades\Validator;

class SearchKnowledgeBaseTool implements VoiceToolInterface
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function name(): string
    {
        return 'search_knowledge_base';
    }

    public function description(): string
    {
        return 'Search Maarto’s admin-managed knowledge base and live store settings for FAQs, how to place an order, how to book a service, payment methods, delivery charges, cancellation/refund policies, order tracking, privacy, terms, and customer support contact details.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'query' => [
                    'type' => 'STRING',
                    'description' => 'Question keywords (e.g. "payment methods", "cancel order", "refund", "delivery fee", "support").',
                ],
                'category' => [
                    'type' => 'STRING',
                    'description' => 'Optional category filter.',
                    'enum' => array_keys(AiKnowledgeEntry::CATEGORIES),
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
            'query' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'in:' . implode(',', array_keys(AiKnowledgeEntry::CATEGORIES))],
        ]);
        if ($validator->fails()) {
            return ['data' => ['found' => false, 'error' => 'Invalid knowledge base search parameters.'], 'cards' => []];
        }

        $q = mb_strtolower(trim((string) ($args['query'] ?? '')));
        $cat = (string) ($args['category'] ?? '');

        $entriesQuery = AiKnowledgeEntry::active()->orderBy('sort_order');
        if ($cat !== '') {
            $entriesQuery->where('category', $cat);
        }

        $entries = $entriesQuery->get();

        // Score entries by keyword/title/content match
        $terms = collect(preg_split('/\s+/', $q) ?: [])
            ->filter(fn ($t) => mb_strlen($t) >= 2)
            ->values();

        if ($terms->isNotEmpty()) {
            $scored = $entries->map(function (AiKnowledgeEntry $entry) use ($terms, $q) {
                $hayTitle = mb_strtolower($entry->title);
                $hayBody = mb_strtolower($entry->content);
                $hayKw = mb_strtolower(implode(' ', $entry->keywords ?? []));
                $score = 0;

                if ($q !== '' && str_contains($hayTitle, $q)) {
                    $score += 6;
                }
                foreach ($terms as $term) {
                    if (str_contains($hayTitle, $term)) {
                        $score += 3;
                    }
                    if (str_contains($hayKw, $term)) {
                        $score += 3;
                    }
                    if (str_contains($hayBody, $term)) {
                        $score += 1;
                    }
                }

                return ['entry' => $entry, 'score' => $score];
            })
                ->filter(fn ($row) => $row['score'] > 0)
                ->sortByDesc('score')
                ->take(4)
                ->pluck('entry');
        } else {
            $scored = $entries->take(4);
        }

        // Attach live DB settings so changing business values are NEVER hardcoded
        $liveSettings = [
            'support_email' => (string) $this->settings->get('support_email', ''),
            'support_phone' => (string) $this->settings->get('support_phone', ''),
            'currency' => (string) $this->settings->get('currency', 'INR'),
            'default_tax_rate_percent' => (float) $this->settings->get('default_tax_rate', 18),
            'default_delivery_charge_inr' => (float) $this->settings->get('default_delivery_charge', 49),
            'free_delivery_threshold_inr' => (float) $this->settings->get('free_delivery_threshold', 999),
            'delivery_mode' => (string) $this->settings->get('delivery_mode', 'flat_or_threshold'),
            'payment_methods_enabled' => array_values(array_filter([
                (bool) $this->settings->get('payment_cod_enabled', true) ? 'Cash on Delivery (COD)' : null,
                (bool) $this->settings->get('payment_wallet_enabled', true) ? 'Maarto Wallet' : null,
                (bool) $this->settings->get('payment_razorpay_enabled', false) ? 'Online Payment (Razorpay)' : null,
            ])),
        ];

        $cards = $scored->filter(fn ($e) => ! empty($e->source_url) && str_starts_with($e->source_url, '/'))
            ->take(3)
            ->map(fn ($e) => [
                'type' => 'policy',
                'title' => $e->title,
                'subtitle' => $e->category_label,
                'url' => $e->source_url,
            ])
            ->values()
            ->all();

        return [
            'data' => [
                'found' => $scored->isNotEmpty(),
                'entries' => $scored->map(fn ($e) => [
                    'category' => $e->category,
                    'title' => $e->title,
                    'content' => $e->content,
                    'source_url' => $e->source_url,
                ])->values()->all(),
                'live_store_settings' => $liveSettings,
                'note' => 'Quote exact live payment methods, delivery charges, free-delivery threshold, and support contact details from live_store_settings and knowledge entries.',
            ],
            'cards' => $cards,
        ];
    }
}
