<?php

namespace App\Services\VoiceAssistant\Tools;

use App\Contracts\VoiceAssistant\VoiceToolInterface;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class NavigateTool implements VoiceToolInterface
{
    /**
     * Exact fixed route allowlist verified against routes/web.php.
     */
    public const PAGES = [
        'home' => ['route' => 'home', 'label' => 'Home', 'auth' => false],
        'products' => ['route' => 'browse', 'params' => ['type' => 'products'], 'label' => 'Products', 'auth' => false],
        'services' => ['route' => 'browse', 'params' => ['type' => 'services'], 'label' => 'Services', 'auth' => false],
        'events' => ['route' => 'events.landing', 'label' => 'Events', 'auth' => false],
        'cart' => ['route' => 'cart.index', 'label' => 'Cart', 'auth' => false],
        'orders' => ['route' => 'orders.index', 'label' => 'Orders', 'auth' => true],
        'wallet' => ['route' => 'wallet.index', 'label' => 'Wallet', 'auth' => true],
        'support' => ['route' => 'support.index', 'label' => 'Support', 'auth' => true],
    ];

    public function name(): string
    {
        return 'navigate';
    }

    public function description(): string
    {
        return 'Open a page on the Maarto website';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'page' => [
                    'type' => 'STRING',
                    'enum' => array_keys(self::PAGES),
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
        $allowed = implode(',', array_keys(self::PAGES));
        $validator = Validator::make($args, [
            'page' => ['required', 'string', "in:{$allowed}"],
        ]);

        if ($validator->fails()) {
            return [
                'data' => ['navigated' => false, 'error' => 'Unsupported page.'],
                'actions' => [],
            ];
        }

        $page = (string) $args['page'];
        $target = self::PAGES[$page];
        $url = route($target['route'], $target['params'] ?? [], false);

        if ($target['auth'] && ! $user) {
            return [
                'data' => [
                    'navigated' => false,
                    'page' => $page,
                    'requires_login' => true,
                    'message' => "Please sign in to open {$target['label']}.",
                ],
                'actions' => [],
            ];
        }

        if ($target['auth'] && $user && ! $user->hasVerifiedEmail() && ! $user->hasVerifiedPhone()) {
            return [
                'data' => [
                    'navigated' => false,
                    'page' => $page,
                    'requires_verification' => true,
                    'message' => "Please verify your account to open {$target['label']}.",
                ],
                'actions' => [],
            ];
        }

        return [
            'data' => [
                'navigated' => true,
                'page' => $page,
                'label' => $target['label'],
                'url' => $url,
            ],
            'actions' => [
                [
                    'type' => 'open_page',
                    'destination' => $page,
                    'url' => $url,
                    'label' => 'Opening ' . $target['label'],
                    'auto' => true,
                ],
            ],
        ];
    }
}
