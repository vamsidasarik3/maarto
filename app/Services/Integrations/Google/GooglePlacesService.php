<?php

namespace App\Services\Integrations\Google;

use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GooglePlacesService
{
    public function __construct(
        private readonly GoogleMapsService $maps,
        private readonly IntegrationLogger $logger
    ) {
    }

    /**
     * @return array{success: bool, predictions: array, error: ?string}
     */
    public function autocomplete(string $query, string $country = 'in', ?string $sessionToken = null): array
    {
        $apiKey = $this->maps->serverKey();
        if ($apiKey === '') {
            return ['success' => false, 'predictions' => [], 'error' => 'Google Maps API key is not configured.'];
        }

        $started = microtime(true);
        $params = [
            'input' => trim($query),
            'components' => 'country:' . strtolower($country),
            'key' => $apiKey,
        ];
        if ($sessionToken) {
            $params['sessiontoken'] = $sessionToken;
        }

        try {
            $res = Http::timeout((int) config('integrations.google.timeout', 10))
                ->get('https://maps.googleapis.com/maps/api/place/autocomplete/json', $params);
        } catch (ConnectionException) {
            $this->logger->record('google_maps', 'places_autocomplete', 'timeout', (int) round((microtime(true) - $started) * 1000), null, null, 'Places Autocomplete timed out.');

            return ['success' => false, 'predictions' => [], 'error' => 'Places search timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $json = $res->json();
        $status = (string) ($json['status'] ?? '');

        if (! $res->successful() || ! in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
            $err = (string) ($json['error_message'] ?? "Places status: {$status}");
            $logStatus = $res->status() === 429 || $status === 'OVER_QUERY_LIMIT' ? 'rate_limited'
                : ($status === 'REQUEST_DENIED' ? 'unauthorized' : 'failed');
            $this->logger->record('google_maps', 'places_autocomplete', $logStatus, $duration, $res->status(), null, $err);

            return ['success' => false, 'predictions' => [], 'error' => $err];
        }

        $predictions = collect($json['predictions'] ?? [])->map(fn ($p) => [
            'place_id' => (string) ($p['place_id'] ?? ''),
            'description' => (string) ($p['description'] ?? ''),
            'main_text' => (string) ($p['structured_formatting']['main_text'] ?? ''),
            'secondary_text' => (string) ($p['structured_formatting']['secondary_text'] ?? ''),
        ])->values()->all();

        $this->logger->record('google_maps', 'places_autocomplete', 'success', $duration, $res->status());

        return ['success' => true, 'predictions' => $predictions, 'error' => null];
    }

    /**
     * @return array{success: bool, address: ?array, error: ?string}
     */
    public function placeDetails(string $placeId, ?string $sessionToken = null): array
    {
        $apiKey = $this->maps->serverKey();
        if ($apiKey === '') {
            return ['success' => false, 'address' => null, 'error' => 'Google Maps API key is not configured.'];
        }

        $started = microtime(true);
        $params = [
            'place_id' => $placeId,
            'fields' => 'address_component,formatted_address,geometry,place_id',
            'key' => $apiKey,
        ];
        if ($sessionToken) {
            $params['sessiontoken'] = $sessionToken;
        }

        try {
            $res = Http::timeout((int) config('integrations.google.timeout', 10))
                ->get('https://maps.googleapis.com/maps/api/place/details/json', $params);
        } catch (ConnectionException) {
            $this->logger->record('google_maps', 'place_details', 'timeout', (int) round((microtime(true) - $started) * 1000), null, $placeId, 'Place details timed out.');

            return ['success' => false, 'address' => null, 'error' => 'Place details timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $json = $res->json();
        $status = (string) ($json['status'] ?? '');

        if (! $res->successful() || $status !== 'OK' || empty($json['result'])) {
            $err = (string) ($json['error_message'] ?? "Place details status: {$status}");
            $this->logger->record('google_maps', 'place_details', 'failed', $duration, $res->status(), $placeId, $err);

            return ['success' => false, 'address' => null, 'error' => $err];
        }

        $parsed = $this->maps->extractAddressComponents($json['result']);
        $this->logger->record('google_maps', 'place_details', 'success', $duration, $res->status(), $placeId);

        return ['success' => true, 'address' => $parsed, 'error' => null];
    }
}
