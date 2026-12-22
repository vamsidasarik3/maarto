<?php

namespace App\Services\Shipping;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

class ShiprocketService
{
    public function isConfigured(): bool
    {
        return filled(config('services.shiprocket.email'))
            && filled(config('services.shiprocket.password'));
    }

    public function syncOrderTracking(Order $order): array
    {
        if (! $this->isConfigured()) {
            return [
                'synced' => false,
                'message' => 'Shiprocket API credentials (SHIPROCKET_EMAIL, SHIPROCKET_PASSWORD) are not configured in .env.',
            ];
        }

        if (! $order->tracking_number) {
            return [
                'synced' => false,
                'message' => 'Order does not have an AWB / tracking number yet.',
            ];
        }

        $baseUrl = rtrim((string) config('services.shiprocket.base_url'), '/');

        $authRes = Http::timeout(10)->post("{$baseUrl}/auth/login", [
            'email' => config('services.shiprocket.email'),
            'password' => config('services.shiprocket.password'),
        ]);

        if (! $authRes->successful() || ! ($token = $authRes->json('token'))) {
            return [
                'synced' => false,
                'message' => 'Shiprocket authentication failed.',
            ];
        }

        $trackRes = Http::withToken($token)
            ->timeout(10)
            ->get("{$baseUrl}/courier/track/awb/" . urlencode((string) $order->tracking_number));

        if (! $trackRes->successful()) {
            return [
                'synced' => false,
                'message' => 'Unable to fetch Shiprocket tracking details.',
            ];
        }

        $trackingData = $trackRes->json('tracking_data') ?? [];
        $currentStatus = strtolower((string) ($trackingData['shipment_status_label'] ?? $trackingData['track_status'] ?? ''));

        $mappedStatus = match (true) {
            str_contains($currentStatus, 'delivered') => 'delivered',
            str_contains($currentStatus, 'transit'), str_contains($currentStatus, 'shipped') => 'shipped',
            str_contains($currentStatus, 'cancel') => 'cancelled',
            default => $order->status,
        };

        $order->forceFill([
            'shipping_carrier' => $trackingData['courier_name'] ?? $order->shipping_carrier ?? 'Shiprocket',
            'status' => $mappedStatus,
        ])->save();

        return [
            'synced' => true,
            'message' => "Shiprocket tracking synced ({$order->shipping_carrier}: {$mappedStatus}).",
        ];
    }
}
