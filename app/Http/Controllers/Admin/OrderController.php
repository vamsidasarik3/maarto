<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Admin\ActivityLogService;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Order::query()->with('user')->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        $orders = $query->paginate(15)->withQueryString();

        return view('admin.orders.index', compact('orders', 'search', 'status'));
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'items.product', 'address']);

        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'])],
            'payment_status' => ['required', Rule::in(['pending', 'paid', 'failed', 'refunded'])],
            'tracking_number' => ['nullable', 'string', 'max:80'],
            'shipping_carrier' => ['nullable', 'string', 'max:80'],
        ]);

        $oldStatus = (string) $order->status;
        $oldPaymentStatus = (string) $order->payment_status;
        $newPaymentStatus = (string) $validated['payment_status'];

        // R011: Prevent arbitrary manual payment_status overrides bypassing gateway/wallet ledgers
        if ($newPaymentStatus !== $oldPaymentStatus) {
            if (in_array($order->payment_method, ['razorpay', 'wallet'], true)) {
                return back()->withErrors([
                    'payment_status' => 'Payment status for ' . strtoupper((string) $order->payment_method) . ' orders is managed by the payment gateway / ledger. Use Payments reconciliation or refund workflows instead.',
                ]);
            }

            // COD allows only controlled transitions (pending -> paid / failed; no silent refund/regression)
            $allowedCodTransitions = [
                'pending' => ['pending', 'paid', 'failed'],
                'paid' => ['paid'],
                'failed' => ['failed', 'pending'],
                'refunded' => ['refunded'],
            ];
            if (! in_array($newPaymentStatus, $allowedCodTransitions[$oldPaymentStatus] ?? [$oldPaymentStatus], true)) {
                return back()->withErrors([
                    'payment_status' => "Invalid COD payment status transition from '{$oldPaymentStatus}' to '{$newPaymentStatus}'.",
                ]);
            }
        }

        if ($validated['status'] === 'delivered' && $order->delivered_at === null) {
            $validated['delivered_at'] = now();
        }

        $order->update($validated);

        $this->activityLog->log(
            module: 'orders',
            description: "Updated order {$order->order_number} (status: {$oldStatus} -> {$validated['status']}, payment: {$oldPaymentStatus} -> {$newPaymentStatus})",
            subject: $order,
            properties: [
                'status_from' => $oldStatus,
                'status_to' => $validated['status'],
                'payment_from' => $oldPaymentStatus,
                'payment_to' => $newPaymentStatus,
            ],
            event: 'status_updated'
        );

        // Notify customer strictly on actual state transitions
        if ($order->user_id && $order->user) {
            $dispatcher = app(\App\Services\Notifications\NotificationDispatcher::class);
            $orderUrl = route('orders.show', $order, false);
            $statusMap = [
                'confirmed' => 'order_confirmed',
                'dispatched' => 'order_dispatched',
                'shipped' => 'order_dispatched',
                'out_for_delivery' => 'shipment_out_for_delivery',
                'delivered' => 'order_delivered',
            ];

            if ($oldStatus !== $validated['status'] && isset($statusMap[$validated['status']])) {
                $dispatcher->dispatch(
                    $order->user,
                    $statusMap[$validated['status']],
                    [
                        'order_number' => $order->order_number,
                        'status' => ucwords(str_replace('_', ' ', (string) $validated['status'])),
                    ],
                    $order,
                    $orderUrl,
                    "order:{$order->id}:status:{$validated['status']}"
                );
            }

            if ($oldPaymentStatus !== $newPaymentStatus && in_array($newPaymentStatus, ['paid', 'failed'], true)) {
                $dispatcher->dispatch(
                    $order->user,
                    $newPaymentStatus === 'paid' ? 'payment_succeeded' : 'payment_failed',
                    [
                        'order_number' => $order->order_number,
                        'amount' => number_format((float) $order->payable_amount, 2),
                        'status' => ucfirst($newPaymentStatus),
                    ],
                    $order,
                    $orderUrl,
                    "order:{$order->id}:payment:{$newPaymentStatus}"
                );
            }
        }

        return back()->with('success', "Order {$order->order_number} updated.");
    }

    public function syncShiprocket(Order $order, ShiprocketService $shiprocket): RedirectResponse
    {
        $res = $shiprocket->syncOrderTracking($order);

        return back()->with($res['synced'] ? 'success' : 'error', $res['message']);
    }
}
