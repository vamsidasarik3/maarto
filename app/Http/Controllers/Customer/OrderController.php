<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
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

        $order->load(['items.product', 'address']);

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
}
