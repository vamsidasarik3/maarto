<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\DatabaseRetry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $status = (string) $request->query('status', 'all');

        $query = $customer->orders()->with(['items.product', 'address']);
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $orders = $query->paginate(8)->withQueryString();

        return view('customer.orders.index', compact('customer', 'orders', 'status'));
    }

    public function show(Request $request, Order $order): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403, 'You do not have access to this order.');

        $order->load(['items.product', 'address', 'payments.refunds']);

        return view('customer.orders.show', compact('customer', 'order'));
    }

    public function invoice(Request $request, Order $order): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403, 'You do not have access to this invoice.');

        $order->load(['items.product', 'address']);

        return view('customer.orders.invoice', compact('customer', 'order'));
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        abort_if($order->user_id !== $customer->id, 403, 'You do not have permission to cancel this order.');

        $note = '';
        $cancelled = DatabaseRetry::transaction(function () use ($order, &$note) {
            /** @var Order $locked */
            $locked = Order::query()->with('items')->where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['pending', 'confirmed'], true)) {
                return false;
            }

            // Restore inventory for cancelled order items
            foreach ($locked->items as $item) {
                if ($item->product_id) {
                    Product::where('id', $item->product_id)->increment('stock_qty', (int) $item->quantity);
                }
            }

            // Release any reserved wallet hold safely; paid gateway/committed wallet refunds are reviewed by admin
            $updates = ['status' => 'cancelled'];
            if ($locked->wallet_status === 'reserved') {
                WalletTransaction::where('order_id', $locked->id)
                    ->where('type', 'debit')
                    ->where('status', 'reserved')
                    ->update([
                        'status' => 'reversed',
                        'description' => "Reserved wallet hold released on cancellation of Order {$locked->order_number}",
                    ]);
                $updates['wallet_status'] = 'refunded';
            }

            if ($locked->payment_status === 'paid' || $locked->wallet_status === 'committed') {
                $note = 'Any eligible paid amount will be reviewed for refund by Maarto.';
            }

            $locked->update($updates);

            // Release coupon usage when an unpaid/pending order is cancelled so it doesn't waste customer limits
            if ($locked->payment_status !== 'paid') {
                \App\Models\CouponUsage::where('order_id', $locked->id)->delete();
            }

            return true;
        });

        if (! $cancelled) {
            return back()->with('error', 'This order can no longer be cancelled at its current stage.');
        }

        app(NotificationDispatcher::class)->dispatch(
            $customer,
            'order_cancelled',
            [
                'order_number' => $order->order_number,
                'status' => 'Cancelled',
                'note' => $note,
            ],
            $order,
            route('orders.show', $order, false),
            "order:{$order->id}:cancelled"
        );

        return back()->with('success', "Order {$order->order_number} has been cancelled." . ($note !== '' ? " {$note}" : ''));
    }
}
