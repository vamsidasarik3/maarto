<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Payments\RazorpayPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class RazorpayWebhookController extends Controller
{
    public function __construct(private readonly RazorpayPaymentService $paymentService)
    {
    }

    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $eventId = (string) ($request->header('X-Razorpay-Event-Id') ?: hash('sha256', $rawBody));

        try {
            $log = $this->paymentService->processWebhook($rawBody, $signature, $eventId);

            return response()->json([
                'status' => $log->status,
                'event_id' => $log->event_id,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Webhook verification or processing failed.',
            ], 400);
        }
    }
}
