<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class OpenPageTool implements VoiceToolInterface
{
    /**
     * Authoritative map of approved Maarto destinations verified against routes/web.php.
     * Never invent routes outside this map.
     */
    public const DESTINATIONS = [
        'home' => [
            'route' => 'home',
            'label' => 'Maarto Home',
            'requires_auth' => false,
            'requires_verification' => false,
        ],
        'products' => [
            'route' => 'browse',
            'params' => ['type' => 'products'],
            'label' => 'All Products',
            'requires_auth' => false,
            'requires_verification' => false,
        ],
        'services' => [
            'route' => 'browse',
            'params' => ['type' => 'services'],
            'label' => 'All Services',
            'requires_auth' => false,
            'requires_verification' => false,
        ],
        'events' => [
            'route' => 'events.landing',
            'label' => 'Maarto Events',
            'requires_auth' => false,
            'requires_verification' => false,
        ],
        'cart' => [
            'route' => 'cart.index',
            'label' => 'Shopping Cart',
            'requires_auth' => false,
            'requires_verification' => false,
        ],
        'orders' => [
            'route' => 'orders.index',
            'label' => 'My Orders',
            'requires_auth' => true,
            'requires_verification' => true,
        ],
        'bookings' => [
            'route' => 'bookings.index',
            'label' => 'My Bookings',
            'requires_auth' => true,
            'requires_verification' => true,
        ],
        'wallet' => [
            'route' => 'wallet.index',
            'label' => 'My Wallet',
            'requires_auth' => true,
            'requires_verification' => true,
        ],
        'support' => [
            'route' => 'support.index',
            'label' => 'Customer Support',
            'requires_auth' => true,
            'requires_verification' => true,
        ],
    ];

    public function name(): string
    {
        return 'open_page';
    }

    public function description(): string
    {
        return 'Navigate the customer to an approved Maarto destination (home, products, services, events, cart, orders, bookings, support), go back to the previous page ("back"), or open a numbered item from the previous search results ("result_item" with 1-based result_index like 2 for "the second one"). Understands English, Hindi, Telugu, and Tamil navigation commands (including Romanized and mixed-language input).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'destination' => [
                    'type' => 'STRING',
                    'description' => 'Approved destination identifier.',
                    'enum' => array_merge(array_keys(self::DESTINATIONS), ['back', 'result_item']),
                ],
                'result_index' => [
                    'type' => 'INTEGER',
                    'description' => '1-based position (e.g. 1 for first, 2 for second) when destination is "result_item".',
                ],
            ],
            'required' => ['destination'],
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

    /**
     * Standard interface execution (no conversation context).
     */
    public function execute(array $args, ?User $user): array
    {
        return $this->executeWithContext($args, $user, null);
    }

    /**
     * Context-aware execution supporting "result_item" from recent conversation cards.
     *
     * @param  array<string, mixed>  $args
     * @return array{data: array<string, mixed>, cards?: array<int, array<string, mixed>>, actions: array<int, array<string, mixed>>}
     */
    public function executeWithContext(array $args, ?User $user, ?AiConversation $conversation): array
    {
        $allowedEnum = implode(',', array_merge(array_keys(self::DESTINATIONS), ['back', 'result_item']));
        $validator = Validator::make($args, [
            'destination' => ['required', 'string', "in:{$allowedEnum}"],
            'result_index' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        if ($validator->fails()) {
            return [
                'data' => [
                    'navigated' => false,
                    'error' => 'That destination is not an approved Maarto page.',
                    'approved_destinations' => array_keys(self::DESTINATIONS),
                ],
                'actions' => [],
            ];
        }

        $destination = (string) $args['destination'];

        // 1. Contextual "Go back"
        if ($destination === 'back') {
            return [
                'data' => [
                    'navigated' => true,
                    'destination' => 'back',
                    'label' => 'Previous page',
                ],
                'actions' => [
                    [
                        'type' => 'go_back',
                        'label' => 'Go back',
                        'auto' => true,
                    ],
                ],
            ];
        }

        // 2. Contextual "Show me the second one" (1-based index into latest conversation results)
        if ($destination === 'result_item') {
            $index = (int) ($args['result_index'] ?? 1);
            $lastResults = $this->getLastShownResults($conversation);

            if (empty($lastResults)) {
                return [
                    'data' => [
                        'navigated' => false,
                        'reason' => 'no_previous_results',
                        'message' => 'There are no recent search results to open yet. Ask the user what product, service, or event they would like to search for.',
                    ],
                    'actions' => [],
                ];
            }

            $item = $lastResults[$index - 1] ?? null;
            if (! $item || empty($item['url'])) {
                return [
                    'data' => [
                        'navigated' => false,
                        'reason' => 'index_out_of_range',
                        'available_count' => count($lastResults),
                        'message' => 'Only ' . count($lastResults) . ' recent result(s) are available. Ask which item number to open.',
                    ],
                    'actions' => [],
                ];
            }

            return [
                'data' => [
                    'navigated' => true,
                    'destination' => 'result_item',
                    'result_index' => $index,
                    'title' => $item['title'] ?? 'Selected item',
                    'url' => $item['url'],
                ],
                'actions' => [
                    [
                        'type' => 'open_page',
                        'destination' => 'result_item',
                        'url' => $item['url'],
                        'label' => 'Open ' . ($item['title'] ?? 'item'),
                        'auto' => true,
                    ],
                ],
            ];
        }

        // 3. Approved named destination
        $target = self::DESTINATIONS[$destination];
        $url = route($target['route'], $target['params'] ?? [], false);

        if ($target['requires_auth'] && ! $user) {
            return [
                'data' => [
                    'navigated' => false,
                    'destination' => $destination,
                    'requires_login' => true,
                    'login_url' => route('login', [], false),
                    'alternative' => ['destination' => 'services', 'url' => route('browse', ['type' => 'services'], false), 'label' => 'Browse Services'],
                    'message' => "Accessing {$target['label']} requires signing in first. Do not claim navigation succeeded; invite the user to log in or offer an alternative like browsing services/products.",
                ],
                'actions' => [
                    [
                        'type' => 'navigate',
                        'url' => route('login', [], false),
                        'label' => 'Sign in to open ' . $target['label'],
                        'auto' => false,
                    ],
                    [
                        'type' => 'navigate',
                        'url' => route('browse', ['type' => 'products'], false),
                        'label' => 'Browse Products instead',
                        'auto' => false,
                    ],
                ],
            ];
        }

        if ($target['requires_verification'] && $user && ! $user->hasVerifiedEmail() && ! $user->hasVerifiedPhone()) {
            return [
                'data' => [
                    'navigated' => false,
                    'destination' => $destination,
                    'requires_verification' => true,
                    'verify_url' => route('verification.notice', [], false),
                    'message' => "Accessing {$target['label']} requires verifying your email or phone number first.",
                ],
                'actions' => [
                    [
                        'type' => 'navigate',
                        'url' => route('verification.notice', [], false),
                        'label' => 'Verify account',
                        'auto' => false,
                    ],
                ],
            ];
        }

        return [
            'data' => [
                'navigated' => true,
                'destination' => $destination,
                'label' => $target['label'],
                'url' => $url,
            ],
            'actions' => [
                [
                    'type' => 'open_page',
                    'destination' => $destination,
                    'url' => $url,
                    'label' => 'Open ' . $target['label'],
                    'auto' => true,
                ],
            ],
        ];
    }

    /**
     * Extract the most recent ordered list of result cards stored on the conversation.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getLastShownResults(?AiConversation $conversation): array
    {
        if (! $conversation) {
            return [];
        }

        $msg = $conversation->messages()
            ->where('role', 'tool')
            ->whereNotNull('tool_payload')
            ->reorder('id', 'desc')
            ->limit(10)
            ->get(['tool_payload'])
            ->first(fn ($m) => is_array($m->tool_payload) && ! empty($m->tool_payload['results']));

        return $msg && is_array($msg->tool_payload['results'] ?? null)
            ? array_values($msg->tool_payload['results'])
            : [];
    }
}
