<?php

namespace App\Services\Integrations\Surepass;

use App\Models\IdentityVerificationRecord;
use App\Models\User;
use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SurepassService
{
    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function mode(): string
    {
        return (string) config('integrations.surepass.mode', 'sandbox');
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('integrations.surepass.base_url', 'https://sandbox.surepass.app'), '/');
    }

    public function isConfigured(): bool
    {
        return filled($this->baseUrl()) && filled(config('integrations.surepass.token'));
    }

    /**
     * Initiate a DigiLocker verification session using Surepass official API.
     *
     * @return array{success: bool, record: ?IdentityVerificationRecord, url: ?string, client_id: ?string, error: ?string}
     */
    public function initializeDigiLocker(?User $user, ?string $redirectUrl = null, array $docTypes = ['pan', 'aadhaar']): array
    {
        if (! $this->isConfigured()) {
            return ['success' => false, 'record' => null, 'url' => null, 'client_id' => null, 'error' => 'Surepass token or base URL is not configured.'];
        }

        $redirect = $redirectUrl ?: (string) config('integrations.surepass.digilocker_redirect', route('surepass.digilocker.callback'));
        $referenceId = 'MRT-DL-' . strtoupper(Str::random(10));
        $state = Str::random(40);
        $sep = str_contains($redirect, '?') ? '&' : '?';
        $redirectWithState = $redirect . $sep . 'state=' . urlencode($state);

        $response = $this->post('/api/v1/digilocker/initialize', [
            'data' => [
                'signup_flow' => true,
                'redirect_url' => $redirectWithState,
                'doc_types' => array_values($docTypes),
                'logo_url' => asset('assets/images/brand/maarto-logo.png'),
            ],
        ], 'digilocker_initialize', $referenceId);

        if (! $response['success']) {
            $record = IdentityVerificationRecord::create([
                'user_id' => $user?->id,
                'provider' => 'surepass',
                'environment' => $this->mode(),
                'verification_type' => 'digilocker',
                'reference_id' => $referenceId,
                'status' => 'failed',
                'error_message' => $response['error'],
            ]);

            return ['success' => false, 'record' => $record, 'url' => null, 'client_id' => null, 'state' => null, 'error' => $response['error']];
        }

        $data = $response['data']['data'] ?? $response['data'] ?? [];
        $clientId = isset($data['client_id']) ? (string) $data['client_id'] : null;
        $url = isset($data['url']) ? (string) $data['url'] : null;

        $record = IdentityVerificationRecord::create([
            'user_id' => $user?->id,
            'provider' => 'surepass',
            'environment' => $this->mode(),
            'verification_type' => 'digilocker',
            'reference_id' => $referenceId,
            'client_id' => $clientId,
            'status' => 'initiated',
            'encrypted_response' => $this->minimizeResponse($data),
        ]);

        // Bind session-scoped, expiring, single-use state token to client_id + user_id (if session active)
        if ($clientId && app()->bound('session.store')) {
            session()->put("surepass_digilocker_states.{$state}", [
                'state_hash' => hash('sha256', $state),
                'client_id' => $clientId,
                'user_id' => $user?->id,
                'expires_at' => now()->addMinutes(30)->toIso8601String(),
                'consumed' => false,
            ]);
        }

        return [
            'success' => true,
            'record' => $record,
            'url' => $url,
            'client_id' => $clientId,
            'state' => $state,
            'error' => null,
        ];
    }

    /**
     * Fetch DigiLocker verification status & store encrypted minimal result.
     *
     * @return array{success: bool, record: ?IdentityVerificationRecord, status: string, error: ?string}
     */
    public function fetchDigiLockerStatus(string $clientId): array
    {
        $record = IdentityVerificationRecord::where('client_id', $clientId)->latest('id')->first();
        if (! $this->isConfigured()) {
            return ['success' => false, 'record' => $record, 'status' => 'failed', 'error' => 'Surepass is not configured.'];
        }

        $response = $this->get('/api/v1/digilocker/status/' . urlencode($clientId), 'digilocker_status', $clientId);

        if (! $response['success']) {
            if ($record) {
                $record->update([
                    'status' => $response['status'] === 'unauthorized' ? 'expired' : 'failed',
                    'error_message' => $response['error'],
                ]);
            }

            return ['success' => false, 'record' => $record?->fresh(), 'status' => 'failed', 'error' => $response['error']];
        }

        $data = $response['data']['data'] ?? $response['data'] ?? [];
        $completed = (bool) ($data['completed'] ?? false) || strtolower((string) ($data['status'] ?? '')) === 'completed';
        $finalStatus = $completed ? 'verified' : 'pending';

        if ($record) {
            $record->update([
                'status' => $finalStatus,
                'encrypted_response' => $this->minimizeResponse($data),
                'error_message' => null,
                'verified_at' => $completed ? ($record->verified_at ?? now()) : null,
            ]);
        }

        return ['success' => true, 'record' => $record?->fresh(), 'status' => $finalStatus, 'error' => null];
    }

    /**
     * Verify PAN using Surepass official endpoint (only call if enabled on account).
     *
     * @return array{success: bool, record: ?IdentityVerificationRecord, error: ?string}
     */
    public function verifyPan(?User $user, string $panNumber): array
    {
        $pan = strtoupper(trim($panNumber));
        if (! preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
            return ['success' => false, 'record' => null, 'error' => 'Invalid PAN format.'];
        }
        if (! $this->isConfigured()) {
            return ['success' => false, 'record' => null, 'error' => 'Surepass is not configured.'];
        }

        $referenceId = 'MRT-PAN-' . strtoupper(Str::random(10));
        $response = $this->post('/api/v1/pan/pan-comprehensive', ['id_number' => $pan], 'pan_verify', $referenceId);

        $data = $response['data']['data'] ?? [];
        $verified = $response['success'] && (bool) ($response['data']['success'] ?? false);

        // Encrypt minimized response; never log raw PAN
        $record = IdentityVerificationRecord::create([
            'user_id' => $user?->id,
            'provider' => 'surepass',
            'environment' => $this->mode(),
            'verification_type' => 'pan',
            'reference_id' => $referenceId,
            'client_id' => isset($data['client_id']) ? (string) $data['client_id'] : null,
            'status' => $verified ? 'verified' : 'failed',
            'encrypted_response' => $verified ? $this->minimizeResponse([
                'full_name' => $data['full_name'] ?? null,
                'pan_masked' => substr($pan, 0, 2) . '*****' . substr($pan, -2),
                'category' => $data['category'] ?? null,
                'status' => $data['status'] ?? 'valid',
            ]) : null,
            'error_message' => $verified ? null : ($response['error'] ?: 'PAN verification failed.'),
            'verified_at' => $verified ? now() : null,
        ]);

        return ['success' => $verified, 'record' => $record, 'error' => $verified ? null : $record->error_message];
    }

    private function post(string $path, array $payload, string $operation, ?string $referenceId = null): array
    {
        return $this->request('POST', $path, $payload, $operation, $referenceId);
    }

    private function get(string $path, string $operation, ?string $referenceId = null): array
    {
        return $this->request('GET', $path, [], $operation, $referenceId);
    }

    private function request(string $method, string $path, array $payload, string $operation, ?string $referenceId): array
    {
        $url = $this->baseUrl() . $path;
        $started = microtime(true);

        try {
            $client = Http::timeout((int) config('integrations.surepass.timeout', 15))
                ->withToken((string) config('integrations.surepass.token'))
                ->acceptJson();

            $res = $method === 'GET' ? $client->get($url) : $client->post($url, $payload);
        } catch (ConnectionException) {
            $this->logger->record('surepass', $operation, 'timeout', (int) round((microtime(true) - $started) * 1000), null, $referenceId, 'Surepass API timed out.');

            return ['success' => false, 'status' => 'timeout', 'data' => [], 'error' => 'Surepass request timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $httpStatus = $res->status();
        $json = $res->json();
        $data = is_array($json) ? $json : [];

        if ($httpStatus === 401 || $httpStatus === 403) {
            $this->logger->record('surepass', $operation, 'unauthorized', $duration, $httpStatus, $referenceId, 'Surepass token invalid or expired.');

            return ['success' => false, 'status' => 'unauthorized', 'data' => $data, 'error' => 'Surepass authentication failed or token expired.'];
        }
        if ($httpStatus === 429) {
            $this->logger->record('surepass', $operation, 'rate_limited', $duration, $httpStatus, $referenceId, 'Surepass rate limit exceeded.');

            return ['success' => false, 'status' => 'rate_limited', 'data' => $data, 'error' => 'Surepass rate limit exceeded.'];
        }

        if (! $res->successful() || (($data['success'] ?? null) === false)) {
            $msg = (string) ($data['message'] ?? "Surepass API error (HTTP {$httpStatus}).");
            $this->logger->record('surepass', $operation, 'failed', $duration, $httpStatus, $referenceId, $msg);

            return ['success' => false, 'status' => 'failed', 'data' => $data, 'error' => $msg];
        }

        $this->logger->record('surepass', $operation, 'success', $duration, $httpStatus, $referenceId, null, ['environment' => $this->mode()]);

        return ['success' => true, 'status' => 'success', 'data' => $data, 'error' => null];
    }

    private function minimizeResponse(array $data): array
    {
        // Strip raw base64 documents/XML dumps to avoid storing unnecessary sensitive data
        unset($data['xml'], $data['raw_xml'], $data['aadhaar_image'], $data['profile_image'], $data['document_base64']);

        return $data;
    }
}
