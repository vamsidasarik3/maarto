<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\User;

class NavigatePageTool implements VoiceToolInterface
{
    private const PAGES = [
        'home' => ['url' => '/', 'label' => 'Maarto Home'],
        'services' => ['url' => '/browse?type=services', 'label' => 'Browse Services'],
        'products' => ['url' => '/browse?type=products', 'label' => 'Browse Products'],
        'events' => ['url' => '/events', 'label' => 'Maarto Events'],
        'cart' => ['url' => '/cart', 'label' => 'Shopping Cart'],
        'privacy' => ['url' => '/privacy-policy', 'label' => 'Privacy Policy'],
        'terms' => ['url' => '/terms', 'label' => 'Terms & Conditions'],
        'refund' => ['url' => '/refund-policy', 'label' => 'Refund Policy'],
        'login' => ['url' => '/login', 'label' => 'Customer Login'],
        'register' => ['url' => '/register', 'label' => 'Register'],
        'bookings' => ['url' => '/my-bookings', 'label' => 'My Bookings', 'auth' => true],
        'orders' => ['url' => '/my-orders', 'label' => 'My Orders', 'auth' => true],
        'wallet' => ['url' => '/my-wallet', 'label' => 'My Wallet', 'auth' => true],
        'addresses' => ['url' => '/addresses', 'label' => 'Saved Addresses', 'auth' => true],
        'support' => ['url' => '/support', 'label' => 'Help & Support', 'auth' => true],
    ];

    public function name(): string
    {
        return 'navigate_page';
    }

    public function description(): string
    {
        return 'Provide a safe navigation link/button to an allowed Maarto page when the user asks to go to or open a page.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'page' => [
                    'type' => 'STRING',
                    'description' => 'Target Maarto page identifier.',
                    'enum' => array_keys(self::PAGES),
                ],
                'search_query' => [
                    'type' => 'STRING',
                    'description' => 'Optional search keyword if opening search results.',
                ],
            ],
            'required' => ['page'],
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
        $pageKey = (string) ($args['page'] ?? '');
        $searchQuery = mb_substr(trim((string) ($args['search_query'] ?? '')), 0, 100);

        if ($searchQuery !== '' && ! isset(self::PAGES[$pageKey])) {
            return [
                'data' => ['navigable' => true, 'url' => '/search?q=' . rawurlencode($searchQuery), 'label' => 'Search Results'],
                'actions' => [['type' => 'fill_search', 'query' => $searchQuery]],
            ];
        }

        $target = self::PAGES[$pageKey] ?? null;
        if (! $target) {
            return ['data' => ['navigable' => false, 'reason' => 'Unknown page identifier.'], 'actions' => []];
        }

        if (! empty($target['auth']) && ! $user) {
            return [
                'data' => ['navigable' => true, 'requires_login' => true, 'url' => '/login', 'label' => 'Customer Login'],
                'actions' => [['type' => 'navigate', 'url' => '/login', 'label' => 'Sign in to view ' . $target['label'], 'auto' => false]],
            ];
        }

        $openPageKey = in_array($pageKey, ['home', 'products', 'services', 'events', 'cart', 'orders', 'bookings', 'support'], true)
            ? $pageKey
            : null;

        return [
            'data' => ['navigable' => true, 'url' => $target['url'], 'label' => $target['label']],
            'actions' => [[
                'type' => $openPageKey ? 'open_page' : 'navigate',
                'destination' => $openPageKey,
                'url' => $target['url'],
                'label' => 'Open ' . $target['label'],
                'auto' => true,
            ]],
        ];
    }
}
