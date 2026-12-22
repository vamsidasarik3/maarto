<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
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

        if ($validated['status'] === 'delivered' && $order->delivered_at === null) {
            $validated['delivered_at'] = now();
        }

        $order->update($validated);

        return back()->with('success', "Order {$order->order_number} updated.");
    }

    public function syncShiprocket(Order $order, ShiprocketService $shiprocket): RedirectResponse
    {
        $res = $shiprocket->syncOrderTracking($order);

        return back()->with($res['synced'] ? 'success' : 'error', $res['message']);
    }
}
