<?php

namespace App\Services\VoiceAssistant;

class ActionPayloadValidator
{
    /**
     * Allowed client-side UI action types.
     */
    private const ALLOWED_TYPES = ['navigate', 'open_page', 'go_back', 'fill_search'];

    /**
     * Approved destination identifiers for open_page.
     */
    private const ALLOWED_DESTINATIONS = [
        'home', 'products', 'services', 'events', 'cart', 'orders', 'bookings', 'wallet', 'support', 'result_item',
    ];

    /**
     * Validate & sanitize action payloads before returning to browser.
     *
     * @param  array<int, array<string, mixed>>  $actions
     * @return array<int, array<string, mixed>>
     */
    public function sanitize(array $actions): array
    {
        $clean = [];

        foreach ($actions as $action) {
            if (! is_array($action)) {
                continue;
            }

            $type = (string) ($action['type'] ?? '');
            if (! in_array($type, self::ALLOWED_TYPES, true)) {
                continue;
            }

            if ($type === 'navigate') {
                $url = $this->sanitizeSameOriginUrl((string) ($action['url'] ?? ''));
                if ($url === null) {
                    continue;
                }

                $clean[] = [
                    'type' => 'navigate',
                    'url' => $url,
                    'label' => mb_substr(trim((string) ($action['label'] ?? 'Open page')), 0, 60),
                    'auto' => (bool) ($action['auto'] ?? false),
                ];
            } elseif ($type === 'open_page') {
                $destination = (string) ($action['destination'] ?? '');
                if (! in_array($destination, self::ALLOWED_DESTINATIONS, true)) {
                    continue;
                }

                $url = $this->sanitizeSameOriginUrl((string) ($action['url'] ?? ''));
                if ($url === null) {
                    continue;
                }

                // Restrict every destination strictly to its verified Maarto route prefix
                if (! $this->isAllowedDestinationPath($destination, $url)) {
                    continue;
                }

                $clean[] = [
                    'type' => 'open_page',
                    'destination' => $destination,
                    'url' => $url,
                    'label' => mb_substr(trim((string) ($action['label'] ?? 'Open page')), 0, 60),
                    'auto' => (bool) ($action['auto'] ?? true),
                ];
            } elseif ($type === 'go_back') {
                $clean[] = [
                    'type' => 'go_back',
                    'label' => mb_substr(trim((string) ($action['label'] ?? 'Go back')), 0, 40),
                    'auto' => (bool) ($action['auto'] ?? true),
                ];
            } elseif ($type === 'fill_search') {
                $query = mb_substr(trim((string) ($action['query'] ?? '')), 0, 100);
                if ($query === '') {
                    continue;
                }

                $clean[] = [
                    'type' => 'fill_search',
                    'query' => $query,
                    'url' => '/search?q=' . rawurlencode($query),
                ];
            }
        }

        return $clean;
    }

    private function isAllowedDestinationPath(string $destination, string $url): bool
    {
        $pattern = match ($destination) {
            'home' => '#^/(\?.*)?$#',
            'products', 'services' => '#^/browse(\?.*)?$#',
            'events' => '#^/events(/[a-zA-Z0-9\-_]+)?(\?.*)?$#',
            'cart' => '#^/cart(\?.*)?$#',
            'orders' => '#^/my-orders(/[a-zA-Z0-9\-_]+)?(\?.*)?$#',
            'bookings' => '#^/my-bookings(/[a-zA-Z0-9\-_]+)?(\?.*)?$#',
            'wallet' => '#^/my-wallet(\?.*)?$#',
            'support' => '#^/support(\?.*)?$#',
            'result_item' => '#^/(products|services|categories|events|my-orders|my-bookings)(/[a-zA-Z0-9\-_]+)?(\?.*)?$|^/my-events$#',
            default => null,
        };

        return $pattern !== null && (bool) preg_match($pattern, $url);
    }

    private function sanitizeSameOriginUrl(string $rawUrl): ?string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return null;
        }

        // Convert absolute same-app URLs to relative paths
        $appUrl = rtrim((string) config('app.url', ''), '/');
        if ($appUrl !== '' && str_starts_with($url, $appUrl)) {
            $url = substr($url, strlen($appUrl)) ?: '/';
        }

        // Strictly allow only single-leading-slash relative paths (blocks javascript:, data:, //evil.com)
        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        if (preg_match('/[\r\n\0]/', $url)) {
            return null;
        }

        return mb_substr($url, 0, 255);
    }
}
