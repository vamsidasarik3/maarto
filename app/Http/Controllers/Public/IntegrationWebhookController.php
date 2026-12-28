<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Integrations\Shiprocket\ShiprocketService;
use App\Services\Integrations\Surepass\SurepassService;
use App\Services\Integrations\WhatsApp\WhatsAppCloudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class IntegrationWebhookController extends Controller
{
    public function verifyWhatsApp(Request $request, WhatsAppCloudService $whatsapp): Response
    {
        $challenge = $whatsapp->verifyWebhookChallenge(
            $request->query('hub_mode', $request->query('hub.mode')),
            $request->query('hub_verify_token', $request->query('hub.verify_token')),
            $request->query('hub_challenge', $request->query('hub.challenge'))
        );

        if ($challenge === null) {
            return response('Forbidden', 403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function handleWhatsApp(Request $request, WhatsAppCloudService $whatsapp): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        if (! $whatsapp->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid signature.'], 403);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid JSON payload.'], 400);
        }

        $count = $whatsapp->processWebhookPayload($payload);

        return response()->json(['status' => 'ok', 'processed' => $count]);
    }

    public function handleShiprocket(Request $request, ShiprocketService $shiprocket): JsonResponse
    {
        $payload = $request->json()->all();
        $token = $request->header('x-api-key');

        $result = $shiprocket->handleWebhook($payload, $token);

        return response()->json([
            'status' => $result['ok'] ? 'ok' : 'error',
            'message' => $result['message'],
        ], $result['status']);
    }

    public function handleDigiLockerCallback(Request $request, SurepassService $surepass): JsonResponse
    {
        $clientId = trim((string) $request->input('client_id', $request->query('client_id', '')));
        $state = trim((string) $request->input('state', $request->query('state', '')));

        if ($clientId === '' || strlen($clientId) > 120 || ! preg_match('/^[A-Za-z0-9._\-]+$/', $clientId)) {
            return response()->json(['status' => 'error', 'message' => 'Missing or invalid DigiLocker client_id.'], 422)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        if ($state === '' || strlen($state) > 128) {
            return response()->json(['status' => 'error', 'message' => 'Missing or invalid DigiLocker state token.'], 403)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        // Verify session-bound, single-use, expiring state token (no unsupported HMAC header invented)
        $sessionEntry = $request->session()->get("surepass_digilocker_states.{$state}");
        if (! is_array($sessionEntry) || empty($sessionEntry['state_hash'])) {
            return response()->json(['status' => 'error', 'message' => 'Invalid or expired DigiLocker callback state.'], 403)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        if (! empty($sessionEntry['consumed'])) {
            return response()->json(['status' => 'error', 'message' => 'This DigiLocker callback has already been processed.'], 409)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        if (! empty($sessionEntry['expires_at']) && now()->greaterThan(\Carbon\Carbon::parse($sessionEntry['expires_at']))) {
            $request->session()->forget("surepass_digilocker_states.{$state}");

            return response()->json(['status' => 'error', 'message' => 'DigiLocker verification session expired.'], 403)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        if (
            ! hash_equals((string) $sessionEntry['state_hash'], hash('sha256', $state))
            || ! hash_equals((string) ($sessionEntry['client_id'] ?? ''), $clientId)
        ) {
            return response()->json(['status' => 'error', 'message' => 'DigiLocker callback state mismatch.'], 403)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        $boundUserId = $sessionEntry['user_id'] ?? null;
        if ($boundUserId !== null && (int) auth('web')->id() !== (int) $boundUserId) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized DigiLocker callback user.'], 403)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        // Serialize concurrent callbacks for the same state to prevent double-poll races
        $stateHash = (string) $sessionEntry['state_hash'];
        $lock = \Illuminate\Support\Facades\Cache::lock("digilocker_cb:{$stateHash}", 15);
        if (! $lock->get()) {
            return response()->json(['status' => 'error', 'message' => 'DigiLocker verification is already being checked. Please retry shortly.'], 429)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'no-store, private');
        }

        try {
            $res = $surepass->fetchDigiLockerStatus($clientId);

            // Only mark state consumed once Surepass confirms a terminal verified outcome.
            // Temporary provider errors (timeout, 5xx, rate limit) or pending status leave
            // the state retryable until expiry while successful replays remain blocked (409).
            if ($res['success'] && $res['status'] === 'verified') {
                $sessionEntry['consumed'] = true;
                $request->session()->put("surepass_digilocker_states.{$state}", $sessionEntry);
            }
        } finally {
            $lock->release();
        }

        return response()->json([
            'status' => $res['success'] ? $res['status'] : 'error',
            'message' => $res['error'] ?: 'Verification status updated.',
        ], $res['success'] ? 200 : 503)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }
}
