<?php

namespace App\Services\Integrations\Google;

use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GoogleMapsService
{
    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function isConfigured(): bool
    {
        return filled($this->serverKey()) || filled($this->browserKey());
    }

    public function browserKey(): string
    {
        return (string) config('integrations.google.maps_browser_key', config('services.google_maps.api_key', ''));
    }

    public function serverKey(): string
    {
        return (string) config('integrations.google.maps_server_key', config('services.google_maps.api_key', ''));
    }

    /**
     * @return array{success: bool, address: ?array, error: ?string}
     */
    public function reverseGeocode(float $lat, float $lng): array
    {
        return $this->geocodeRequest(['latlng' => "{$lat},{$lng}"], 'reverse_geocode');
    }

    /**
     * @return array{success: bool, address: ?array, error: ?string}
     */
    public function geocodeAddress(string $address): array
    {
        return $this->geocodeRequest(['address' => $address], 'geocode_address');
    }

    private function geocodeRequest(array $params, string $operation): array
    {
        $apiKey = $this->serverKey();
        if ($apiKey === '') {
            return ['success' => false, 'address' => null, 'error' => 'Google Maps API key is not configured.'];
        }

        $started = microtime(true);
        try {
            $res = Http::timeout((int) config('integrations.google.timeout', 10))
                ->get('https://maps.googleapis.com/maps/api/geocode/json', array_merge($params, [
                    'key' => $apiKey,
                ]));
        } catch (ConnectionException) {
            $this->logger->record('google_maps', $operation, 'timeout', (int) round((microtime(true) - $started) * 1000), null, null, 'Google Geocoding request timed out.');

            return ['success' => false, 'address' => null, 'error' => 'Google Geocoding request timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $json = $res->json();
        $status = (string) ($json['status'] ?? '');

        if (! $res->successful() || $status !== 'OK' || empty($json['results'][0])) {
            $err = (string) ($json['error_message'] ?? ($status !== '' ? "Google Geocoding status: {$status}" : 'Invalid Geocoding response.'));
            $logStatus = $res->status() === 429 || $status === 'OVER_QUERY_LIMIT' ? 'rate_limited'
                : ($status === 'REQUEST_DENIED' ? 'unauthorized' : 'failed');
            $this->logger->record('google_maps', $operation, $logStatus, $duration, $res->status(), null, $err);

            return ['success' => false, 'address' => null, 'error' => $err];
        }

        $parsed = $this->extractAddressComponents($json['results'][0]);
        $this->logger->record('google_maps', $operation, 'success', $duration, $res->status(), $parsed['place_id']);

        return ['success' => true, 'address' => $parsed, 'error' => null];
    }

    public function extractAddressComponents(array $result): array
    {
        $components = $result['address_components'] ?? [];
        $pick = function (array $types) use ($components): ?string {
            foreach ($components as $comp) {
                $compTypes = $comp['types'] ?? [];
                foreach ($types as $t) {
                    if (in_array($t, $compTypes, true)) {
                        return (string) ($comp['long_name'] ?? '');
                    }
                }
            }

            return null;
        };

        $loc = $result['geometry']['location'] ?? [];

        return [
            'formatted_address' => (string) ($result['formatted_address'] ?? ''),
            'place_id' => isset($result['place_id']) ? (string) $result['place_id'] : null,
            'latitude' => isset($loc['lat']) ? (float) $loc['lat'] : null,
            'longitude' => isset($loc['lng']) ? (float) $loc['lng'] : null,
            'locality' => $pick(['sublocality_level_1', 'sublocality', 'neighborhood']),
            'city' => $pick(['locality', 'administrative_area_level_2']),
            'state' => $pick(['administrative_area_level_1']),
            'postal_code' => $pick(['postal_code']),
            'country' => $pick(['country']) ?: 'India',
        ];
    }
}
