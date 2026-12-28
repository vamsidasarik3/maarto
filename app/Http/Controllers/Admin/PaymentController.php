<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Admin\ActivityLogService;
use App\Services\Payments\RazorpayPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private readonly RazorpayPaymentService $paymentService,
        private readonly ActivityLogService $activityLog
    ) {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $fromDate = trim((string) $request->query('from_date', ''));
        $toDate = trim((string) $request->query('to_date', ''));

        $query = Payment::query()->with(['order', 'user'])->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('gateway_order_id', 'like', "%{$search}%")
                    ->orWhere('gateway_payment_id', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($fromDate !== '') {
            $query->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->whereDate('created_at', '<=', $toDate);
        }

        $payments = $query->paginate(15)->withQueryString();

        return view('admin.payments.index', compact('payments', 'search', 'status', 'fromDate', 'toDate'));
    }

    public function show(Payment $payment): View
    {
        $payment->load(['order', 'user', 'refunds.adminUser']);

        return view('admin.payments.show', compact('payment'));
    }

    public function reconcile(Payment $payment): RedirectResponse
    {
        if (! $payment->order) {
            return back()->with('error', 'Associated order not found.');
        }

        try {
            $updated = $this->paymentService->reconcileOrderPayment($payment->order);
            $this->activityLog->log(
                module: 'payments',
                description: "Reconciled payment #{$payment->id} against Razorpay",
                subject: $payment,
                properties: ['status' => $updated?->status],
                event: 'reconciled'
            );

            return back()->with('success', 'Payment reconciled with Razorpay. Current status: ' . ($updated?->status ?? $payment->status));
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . max(0.01, $payment->refundableAmount())],
            'reason' => ['required', 'string', 'max:255'],
            'restore_wallet' => ['nullable', 'boolean'],
        ]);

        try {
            $refund = $this->paymentService->initiateRefund(
                $payment,
                (float) $validated['amount'],
                $validated['reason'],
                auth('admin')->id(),
                $request->boolean('restore_wallet', true)
            );

            $this->activityLog->log(
                module: 'payments',
                description: "Initiated refund {$refund->gateway_refund_id} for Payment #{$payment->id}",
                subject: $payment,
                properties: ['amount' => $refund->amount, 'wallet_restored' => $refund->wallet_restored],
                event: 'refunded'
            );

            return back()->with('success', "Refund {$refund->gateway_refund_id} processed for ₹" . number_format((float) $refund->amount, 2) . '.');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function restoreWallet(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $txn = $this->paymentService->restoreWalletForRefundedOrder(
                $payment,
                trim($validated['reason']),
                (int) auth('admin')->id()
            );

            $this->activityLog->log(
                module: 'payments',
                description: "Manually restored ₹" . number_format((float) $txn->amount, 2) . " wallet balance for refunded Payment #{$payment->id}",
                subject: $payment,
                properties: [
                    'wallet_transaction_id' => $txn->id,
                    'reference' => $txn->reference,
                    'amount' => $txn->amount,
                    'reason' => trim($validated['reason']),
                ],
                event: 'wallet_restored'
            );

            return back()->with('success', 'Applied wallet balance restored (₹' . number_format((float) $txn->amount, 2) . ').');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
