<?php

namespace App\Services\Integrations\Shiprocket;

use App\Models\Order;
use App\Models\ShipmentRecord;
use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ShiprocketService
{
    public const TOKEN_CACHE_KEY = 'shiprocket_auth_token';

    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function mode(): string
    {
        return (string) config('integrations.shiprocket.mode', 'sandbox');
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('integrations.shiprocket.base_url', 'https://apiv2.shiprocket.in/v1/external'), '/');
    }

    public function isConfigured(): bool
    {
        return filled(config('integrations.shiprocket.email'))
            && filled(config('integrations.shiprocket.password'));
    }

    public function authenticate(bool $forceRefresh = false): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }

        if ($forceRefresh) {
            Cache::forget(self::TOKEN_CACHE_KEY);
        }

        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addDays(9), function () {
            $started = microtime(true);
            try {
                $res = Http::timeout((int) config('integrations.shiprocket.timeout', 15))
                    ->post($this->baseUrl() . '/auth/login', [
                        'email' => config('integrations.shiprocket.email'),
                        'password' => config('integrations.shiprocket.password'),
                    ]);
            } catch (ConnectionException) {
                $this->logger->record('shiprocket', 'auth_login', 'timeout', (int) round((microtime(true) - $started) * 1000), null, null, 'Shiprocket auth timed out.');

                return null;
            }

            $duration = (int) round((microtime(true) - $started) * 1000);
            if (! $res->successful() || ! ($token = $res->json('token'))) {
                $this->logger->record('shiprocket', 'auth_login', $res->status() === 401 ? 'unauthorized' : 'failed', $duration, $res->status(), null, 'Shiprocket authentication failed.');

                return null;
            }

            $this->logger->record('shiprocket', 'auth_login', 'success', $duration, $res->status());

            return (string) $token;
        });
    }

    /**
     * Create Shiprocket adhoc order + shipment record ONLY for paid (or COD) orders, with duplicate guard.
     *
     * @return array{success: bool, shipment: ?ShipmentRecord, error: ?string}
     */
    public function createShipmentForOrder(Order $order, array $package = []): array
    {
        if ($order->payment_method !== 'cod' && $order->payment_status !== 'paid') {
            return ['success' => false, 'shipment' => null, 'error' => 'Cannot create Shiprocket shipment for an unpaid online order.'];
        }

        // Duplicate prevention via unique (order_id, provider)
        $existing = ShipmentRecord::where('order_id', $order->id)->where('provider', 'shiprocket')->first();
        if ($existing && filled($existing->shipment_id)) {
            return ['success' => true, 'shipment' => $existing, 'error' => null];
        }

        if (! $this->isConfigured()) {
            return ['success' => false, 'shipment' => null, 'error' => 'Shiprocket API credentials are not configured.'];
        }

        $order->loadMissing(['items', 'user']);
        $addr = $order->address_snapshot ?? [];
        $fullName = trim((string) ($addr['recipient_name'] ?? $order->user?->name ?? 'Customer'));
        $nameParts = preg_split('/\s+/', $fullName, 2);

        $payload = [
            'order_id' => $order->order_number,
            'order_date' => ($order->created_at ?? now())->format('Y-m-d H:i:s'),
            'pickup_location' => (string) config('integrations.shiprocket.pickup_location', 'Primary'),
            'billing_customer_name' => $nameParts[0] ?? 'Customer',
            'billing_last_name' => $nameParts[1] ?? '',
            'billing_address' => (string) ($addr['address_line_1'] ?? 'N/A'),
            'billing_address_2' => (string) ($addr['address_line_2'] ?? ''),
            'billing_city' => (string) ($addr['city'] ?? 'Hyderabad'),
            'billing_pincode' => (string) ($addr['postal_code'] ?? '500001'),
            'billing_state' => (string) ($addr['state'] ?? 'Telangana'),
            'billing_country' => (string) ($addr['country'] ?? 'India'),
            'billing_email' => (string) ($order->user?->display_email ?? 'orders@maarto.com'),
            'billing_phone' => preg_replace('/\D/', '', (string) ($addr['phone'] ?? $order->user?->phone ?? '')),
            'shipping_is_billing' => true,
            'order_items' => $order->items->map(fn ($item) => [
                'name' => $item->product_title,
                'sku' => 'MRT-' . $item->product_id,
                'units' => (int) $item->quantity,
                'selling_price' => (float) $item->unit_price,
                'discount' => 0,
                'tax' => 0,
            ])->values()->all(),
            'payment_method' => $order->payment_method === 'cod' ? 'COD' : 'Prepaid',
            'sub_total' => (float) $order->subtotal,
            'length' => (float) ($package['length'] ?? 15),
            'breadth' => (float) ($package['breadth'] ?? 15),
            'height' => (float) ($package['height'] ?? 10),
            'weight' => (float) ($package['weight'] ?? 0.5),
        ];

        $res = $this->apiCall('POST', '/orders/create/adhoc', $payload, 'create_order', $order->order_number);
        if (! $res['success']) {
            return ['success' => false, 'shipment' => null, 'error' => $res['error']];
        }

        $data = $res['data'];
        $shipment = ShipmentRecord::updateOrCreate(
            ['order_id' => $order->id, 'provider' => 'shiprocket'],
            [
                'shiprocket_order_id' => isset($data['order_id']) ? (string) $data['order_id'] : null,
                'shipment_id' => isset($data['shipment_id']) ? (string) $data['shipment_id'] : null,
                'awb_code' => ! empty($data['awb_code']) ? (string) $data['awb_code'] : null,
                'courier_name' => ! empty($data['courier_name']) ? (string) $data['courier_name'] : null,
                'status' => strtolower((string) ($data['status'] ?? 'new')),
            ]
        );

        return ['success' => true, 'shipment' => $shipment, 'error' => null];
    }

    public function checkServiceability(string $pickupPostcode, string $deliveryPostcode, float $weightKg = 0.5, bool $cod = false): array
    {
        return $this->apiCall('GET', '/courier/serviceability/', [
            'pickup_postcode' => $pickupPostcode,
            'delivery_postcode' => $deliveryPostcode,
            'weight' => $weightKg,
            'cod' => $cod ? 1 : 0,
        ], 'check_serviceability', $deliveryPostcode);
    }

    public function assignAwb(ShipmentRecord $shipment, ?string $courierId = null): array
    {
        $payload = ['shipment_id' => $shipment->shipment_id];
        if ($courierId) {
            $payload['courier_id'] = $courierId;
        }
        $res = $this->apiCall('POST', '/courier/assign/awb', $payload, 'assign_awb', $shipment->shipment_id);
        if ($res['success']) {
            $d = $res['data']['response']['data'] ?? $res['data'];
            $shipment->update([
                'awb_code' => $d['awb_code'] ?? $shipment->awb_code,
                'courier_id' => isset($d['courier_company_id']) ? (string) $d['courier_company_id'] : $shipment->courier_id,
                'courier_name' => $d['courier_name'] ?? $shipment->courier_name,
                'status' => 'awb_assigned',
            ]);
            if ($shipment->order && $shipment->awb_code) {
                $shipment->order->update([
                    'tracking_number' => $shipment->awb_code,
                    'shipping_carrier' => $shipment->courier_name ?: 'Shiprocket',
                ]);
            }
        }

        return $res;
    }

    public function generateLabel(ShipmentRecord $shipment): array
    {
        $res = $this->apiCall('POST', '/courier/generate/label', ['shipment_id' => [$shipment->shipment_id]], 'generate_label', $shipment->shipment_id);
        if ($res['success'] && ! empty($res['data']['label_url'])) {
            $shipment->update(['label_url' => (string) $res['data']['label_url']]);
        }

        return $res;
    }

    public function requestPickup(ShipmentRecord $shipment): array
    {
        $res = $this->apiCall('POST', '/courier/generate/pickup', ['shipment_id' => [$shipment->shipment_id]], 'generate_pickup', $shipment->shipment_id);
        if ($res['success']) {
            $shipment->update(['pickup_status' => 'scheduled']);
        }

        return $res;
    }

    public function syncOrderTracking(Order $order): array
    {
        if (! $this->isConfigured()) {
            return [
                'synced' => false,
                'message' => 'Shiprocket API credentials (SHIPROCKET_EMAIL, SHIPROCKET_PASSWORD) are not configured in .env.',
            ];
        }

        $shipment = ShipmentRecord::where('order_id', $order->id)->where('provider', 'shiprocket')->first();
        $awb = $shipment?->awb_code ?: $order->tracking_number;

        if (! $awb) {
            return [
                'synced' => false,
                'message' => 'Order does not have an AWB / tracking number yet.',
            ];
        }

        $res = $this->apiCall('GET', '/courier/track/awb/' . urlencode((string) $awb), [], 'track_awb', (string) $awb);
        if (! $res['success']) {
            return ['synced' => false, 'message' => $res['error'] ?: 'Unable to fetch Shiprocket tracking details.'];
        }

        $trackingData = $res['data']['tracking_data'] ?? [];
        $currentStatus = strtolower((string) ($trackingData['shipment_status_label'] ?? $trackingData['track_status'] ?? ''));

        $mappedStatus = $this->mapOrderStatus($currentStatus, $order->status);
        $carrier = $trackingData['courier_name'] ?? $shipment?->courier_name ?? $order->shipping_carrier ?? 'Shiprocket';

        $order->forceFill([
            'shipping_carrier' => $carrier,
            'status' => $mappedStatus,
            'delivered_at' => $mappedStatus === 'delivered' ? ($order->delivered_at ?? now()) : $order->delivered_at,
        ])->save();

        if ($shipment) {
            $history = $shipment->status_history ?? [];
            $history[] = ['status' => $currentStatus ?: $mappedStatus, 'at' => now()->toIso8601String()];
            $shipment->update([
                'courier_name' => $carrier,
                'status' => $currentStatus ?: $shipment->status,
                'tracking_url' => $trackingData['track_url'] ?? $shipment->tracking_url,
                'expected_delivery_date' => ! empty($trackingData['etd']) ? date('Y-m-d', strtotime((string) $trackingData['etd'])) : $shipment->expected_delivery_date,
                'status_history' => array_slice($history, -30),
                'delivered_at' => $mappedStatus === 'delivered' ? ($shipment->delivered_at ?? now()) : $shipment->delivered_at,
            ]);
        }

        return [
            'synced' => true,
            'message' => "Shiprocket tracking synced ({$carrier}: {$mappedStatus}).",
        ];
    }

    public function handleWebhook(array $payload, ?string $apiKeyHeader): array
    {
        $configuredSecret = (string) config('integrations.shiprocket.webhook_secret', '');
        if ($configuredSecret === '') {
            $this->logger->record('shiprocket', 'webhook', 'unauthorized', 0, 401, null, 'Shiprocket webhook secret is not configured.');

            return ['ok' => false, 'status' => 401, 'message' => 'Webhook secret not configured.'];
        }

        if (! hash_equals($configuredSecret, (string) $apiKeyHeader)) {
            $this->logger->record('shiprocket', 'webhook', 'unauthorized', 0, 401, null, 'Invalid Shiprocket webhook token.');

            return ['ok' => false, 'status' => 401, 'message' => 'Invalid webhook token.'];
        }

        $awb = (string) ($payload['awb'] ?? '');
        $orderNumber = (string) ($payload['order_id'] ?? '');
        $statusLabel = strtolower((string) ($payload['current_status'] ?? ''));

        $shipment = ShipmentRecord::query()
            ->when($awb !== '', fn ($q) => $q->where('awb_code', $awb))
            ->when($awb === '' && $orderNumber !== '', fn ($q) => $q->where('shiprocket_order_id', $orderNumber))
            ->first();

        $order = $shipment?->order ?: ($orderNumber !== '' ? Order::where('order_number', $orderNumber)->first() : null);
        if (! $order) {
            return ['ok' => true, 'status' => 200, 'message' => 'Acknowledged (no matching local order).'];
        }

        $oldStatus = (string) $order->status;
        $mapped = $this->mapOrderStatus($statusLabel, $order->status);
        $order->update([
            'status' => $mapped,
            'tracking_number' => $awb !== '' ? $awb : $order->tracking_number,
            'shipping_carrier' => $payload['courier_name'] ?? $order->shipping_carrier,
            'delivered_at' => $mapped === 'delivered' ? ($order->delivered_at ?? now()) : $order->delivered_at,
        ]);

        if ($shipment) {
            $history = $shipment->status_history ?? [];
            $history[] = ['status' => $statusLabel, 'at' => now()->toIso8601String(), 'source' => 'webhook'];
            $shipment->update([
                'status' => $statusLabel ?: $shipment->status,
                'status_history' => array_slice($history, -30),
                'delivered_at' => $mapped === 'delivered' ? ($shipment->delivered_at ?? now()) : $shipment->delivered_at,
            ]);
        }

        if ($order->user_id && $order->user) {
            $eventType = null;
            if (str_contains($statusLabel, 'out for delivery')) {
                $eventType = 'shipment_out_for_delivery';
            } elseif ($mapped === 'delivered' && $oldStatus !== 'delivered') {
                $eventType = 'order_delivered';
            } elseif (in_array($mapped, ['shipped', 'dispatched'], true) && $oldStatus !== $mapped) {
                $eventType = 'order_dispatched';
            }

            if ($eventType !== null) {
                app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                    $order->user,
                    $eventType,
                    [
                        'order_number' => $order->order_number,
                        'status' => ucwords(str_replace('_', ' ', $statusLabel !== '' ? $statusLabel : $mapped)),
                        'courier' => (string) ($payload['courier_name'] ?? $order->shipping_carrier ?? ''),
                    ],
                    $order,
                    route('orders.show', $order, false),
                    "order:{$order->id}:shiprocket:{$eventType}"
                );
            }
        }

        $this->logger->record('shiprocket', 'webhook', 'success', 0, 200, $awb ?: $order->order_number);

        return ['ok' => true, 'status' => 200, 'message' => 'Webhook processed.'];
    }

    private function mapOrderStatus(string $label, string $fallback): string
    {
        return match (true) {
            str_contains($label, 'delivered') => 'delivered',
            str_contains($label, 'in transit'), str_contains($label, 'shipped'), str_contains($label, 'out for delivery'), str_contains($label, 'picked up') => 'shipped',
            str_contains($label, 'cancel') => 'cancelled',
            default => $fallback,
        };
    }

    private function apiCall(string $method, string $path, array $payload, string $operation, ?string $referenceId): array
    {
        $token = $this->authenticate();
        if (! $token) {
            return ['success' => false, 'data' => [], 'error' => 'Shiprocket authentication failed.'];
        }

        $started = microtime(true);
        try {
            $client = Http::timeout((int) config('integrations.shiprocket.timeout', 15))->withToken($token)->acceptJson();
            $res = $method === 'GET' ? $client->get($this->baseUrl() . $path, $payload) : $client->post($this->baseUrl() . $path, $payload);

            // Single retry on expired token (401)
            if ($res->status() === 401) {
                $token = $this->authenticate(true);
                if ($token) {
                    $client = Http::timeout((int) config('integrations.shiprocket.timeout', 15))->withToken($token)->acceptJson();
                    $res = $method === 'GET' ? $client->get($this->baseUrl() . $path, $payload) : $client->post($this->baseUrl() . $path, $payload);
                }
            }
        } catch (ConnectionException) {
            $this->logger->record('shiprocket', $operation, 'timeout', (int) round((microtime(true) - $started) * 1000), null, $referenceId, 'Shiprocket API timed out.');

            return ['success' => false, 'data' => [], 'error' => 'Shiprocket request timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $json = $res->json();
        $data = is_array($json) ? $json : [];

        if (! $res->successful()) {
            $err = (string) ($data['message'] ?? "Shiprocket error (HTTP {$res->status()}).");
            $status = $res->status() === 429 ? 'rate_limited' : ($res->status() === 401 ? 'unauthorized' : 'failed');
            $this->logger->record('shiprocket', $operation, $status, $duration, $res->status(), $referenceId, $err);

            return ['success' => false, 'data' => $data, 'error' => $err];
        }

        $this->logger->record('shiprocket', $operation, 'success', $duration, $res->status(), $referenceId);

        return ['success' => true, 'data' => $data, 'error' => null];
    }
}
