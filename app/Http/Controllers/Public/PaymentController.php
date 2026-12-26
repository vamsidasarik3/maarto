<?php

namespace App\Http\Controllers\Public;

use App\Contracts\RazorpayGatewayInterface;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\RazorpayPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private readonly RazorpayPaymentService $paymentService,
        private readonly RazorpayGatewayInterface $gateway
    ) {
    }

    public function showRazorpayCheckout(Request $request, Order $order): View|RedirectResponse
    {
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403, 'You do not have permission to pay for this order.');

        if ($order->payment_status === 'paid') {
            return redirect()->route('orders.show', $order)->with('success', 'This order is already paid.');
        }

        $payment = null;
        $configError = null;

        try {
            $payment = $this->paymentService->createOrReuseOrderPayment($order);
        } catch (Throwable $e) {
            $configError = $e->getMessage();
        }

        $publicKeyId = $this->gateway->getPublicKeyId();

        return view('public.payments.razorpay', compact('order', 'customer', 'payment', 'publicKeyId', 'configError'));
    }

    public function verifyRazorpayCallback(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403, 'Unauthorized payment verification attempt.');

        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:120'],
            'razorpay_payment_id' => ['required', 'string', 'max:120'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);

        try {
            $payment = $this->paymentService->verifyAndCaptureCallback(
                $order,
                $validated['razorpay_order_id'],
                $validated['razorpay_payment_id'],
                $validated['razorpay_signature']
            );
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['verified' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->route('payments.razorpay.pay', $order)->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'verified' => true,
                'status' => $payment->status,
                'redirect' => route('orders.show', $order),
            ]);
        }

        return redirect()->route('orders.show', $order)
            ->with('success', "Payment verified! Order {$order->order_number} is confirmed.");
    }

    public function failRazorpayAttempt(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403);

        $validated = $request->validate([
            'razorpay_order_id' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = (string) ($validated['reason'] ?? 'Payment failed or cancelled at Razorpay checkout.');
        $gatewayOrderId = $validated['razorpay_order_id'] ?? null;

        $this->paymentService->markPaymentFailed($order, $gatewayOrderId, $reason, true);

        if ($request->expectsJson()) {
            return response()->json(['recorded' => true]);
        }

        return redirect()->route('payments.razorpay.pay', $order)
            ->with('error', 'Payment did not complete. You can safely retry below.');
    }

    public function reconcile(Request $request, Order $order): RedirectResponse
    {
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403);

        try {
            $payment = $this->paymentService->reconcileOrderPayment($order);
            if ($payment && $payment->isCaptured()) {
                return redirect()->route('orders.show', $order)
                    ->with('success', 'Payment status reconciled: payment was captured.');
            }
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('info', 'Payment is still awaiting confirmation from Razorpay.');
    }
}
