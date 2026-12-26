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
        if ($clientId === '') {
            return response()->json(['status' => 'error', 'message' => 'Missing DigiLocker client_id.'], 422);
        }

        $res = $surepass->fetchDigiLockerStatus($clientId);

        return response()->json([
            'status' => $res['success'] ? $res['status'] : 'error',
            'message' => $res['error'] ?: 'Verification status updated.',
        ], $res['success'] ? 200 : 400);
    }
}
