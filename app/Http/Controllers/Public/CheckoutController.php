<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Referral;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\DatabaseRetry;
use App\Services\Commerce\CartService;
use App\Services\Commerce\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly PricingService $pricingService
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $cart = $this->cartService->resolve($request, false);

        if (! $cart || $cart->items()->count() === 0) {
            return redirect()->route('cart.index')->with('info', 'Your cart is empty. Add products before checking out.');
        }

        $cart->load('items.product');
        $addresses = $customer->addresses()->get();
        $selectedAddress = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        $pricing = $this->pricingService->calculate($cart, $selectedAddress?->postal_code, $customer);

        return view('public.checkout', compact('cart', 'customer', 'addresses', 'selectedAddress', 'pricing'));
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $cart = $this->cartService->resolve($request, false);

        if (! $cart || $cart->items()->count() === 0) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        if ($request->filled('coupon_action')) {
            if ($request->input('coupon_action') === 'remove') {
                $cart->update(['coupon_code' => null]);

                return back()->with('success', 'Coupon removed.');
            }

            $code = strtoupper(trim((string) $request->input('coupon_code', '')));
            if ($code === '') {
                return back()->withErrors(['coupon_code' => 'Please enter a coupon code.']);
            }

            $coupon = Coupon::where('code', $code)->first();
            $basePricing = $this->pricingService->calculate($cart, null, $customer, false, false);
            $check = $this->pricingService->validateCouponForCart(
                $coupon,
                $basePricing['subtotal_paise'],
                $basePricing['item_breakdowns'],
                $customer
            );

            if (! $check['valid']) {
                return back()->withErrors(['coupon_code' => $check['reason']]);
            }

            $cart->update(['coupon_code' => $coupon->code]);

            return back()->with('success', "Coupon '{$coupon->code}' applied.");
        }

        $cart->update([
            'apply_wallet' => $request->boolean('apply_wallet'),
            'apply_referral' => $request->boolean('apply_referral'),
        ]);

        return back()->with('success', 'Checkout benefits updated.');
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $cart = $this->cartService->resolve($request, false);

        if (! $cart || $cart->items()->count() === 0) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty or this order was already submitted.');
        }

        $validated = $request->validate([
            'address_id' => ['required', 'integer', 'exists:customer_addresses,id'],
            'payment_method' => ['required', 'in:cod,wallet,razorpay'],
            'apply_wallet' => ['nullable', 'boolean'],
            'apply_referral' => ['nullable', 'boolean'],
        ]);

        $address = $customer->addresses()->where('id', $validated['address_id'])->first();
        if (! $address) {
            abort(403, 'Selected address does not belong to your account.');
        }

        $paymentMethod = $validated['payment_method'];
        $wantWallet = $paymentMethod === 'wallet'
            ? true
            : ($request->has('apply_wallet') ? $request->boolean('apply_wallet') : (bool) $cart->apply_wallet);
        $wantReferral = $request->has('apply_referral')
            ? $request->boolean('apply_referral')
            : (bool) $cart->apply_referral;

        $result = DatabaseRetry::transaction(function () use ($customer, $cart, $address, $paymentMethod, $wantWallet, $wantReferral) {
            // Re-fetch locked cart items inside transaction to block duplicate submissions
            $lockedItems = $cart->items()->lockForUpdate()->get();
            if ($lockedItems->isEmpty()) {
                return back()->with('error', 'This order has already been placed.');
            }

            $productIds = $lockedItems->pluck('product_id')->unique()->values()->all();
            $lockedProducts = Product::withTrashed()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($lockedItems as $item) {
                $product = $lockedProducts->get($item->product_id);
                if (! $product || $product->trashed() || ! $product->is_active) {
                    return back()->with('error', ($product?->title ?? 'A product in your cart') . ' is no longer available.');
                }
                if ($item->variant !== null && ! empty($product->variants) && ! in_array($item->variant, $product->variants, true)) {
                    return back()->with('error', "Variant '{$item->variant}' for {$product->title} is no longer available.");
                }
                if ((int) $product->stock_qty < (int) $item->quantity) {
                    return back()->with('error', "Insufficient stock for {$product->title}. Available: {$product->stock_qty}.");
                }
                $item->setRelation('product', $product);
            }
            $cart->setRelation('items', $lockedItems);

            // Lock wallet transactions for this customer before balance verification
            WalletTransaction::where('user_id', $customer->id)->lockForUpdate()->get();

            // Lock coupon row (when applied) to prevent concurrent usage_limit / per_user_limit races
            if (! empty($cart->coupon_code)) {
                Coupon::where('code', $cart->coupon_code)->lockForUpdate()->first();
            }

            $pricing = $this->pricingService->calculate(
                $cart,
                $address->postal_code,
                $customer,
                $wantWallet,
                $wantReferral
            );

            if ($pricing['coupon_error']) {
                return back()->withErrors(['coupon_code' => $pricing['coupon_error']]);
            }

            if ($paymentMethod === 'cod' && ! $pricing['payment_options']['cod']) {
                return back()->with('error', 'Cash on Delivery is currently disabled.');
            }
            if ($paymentMethod === 'razorpay' && ! $pricing['payment_options']['razorpay']) {
                return back()->with('error', 'Razorpay online payment is not enabled yet.');
            }
            if ($paymentMethod === 'wallet') {
                if (! $pricing['wallet_enabled'] || $pricing['wallet_balance_paise'] < $pricing['total_paise']) {
                    return back()->with('error', 'Insufficient wallet balance to cover the full order amount.');
                }
            }

            // Verify referral row lock if referral benefit is applied
            $lockedReferral = null;
            if ($pricing['applied_referral']) {
                $lockedReferral = Referral::where('id', $pricing['applied_referral']->id)
                    ->whereNull('checkout_reward_used_at')
                    ->lockForUpdate()
                    ->first();
                if (! $lockedReferral) {
                    return back()->with('error', 'Your referral checkout benefit has already been redeemed.');
                }
            }

            $walletApplied = (float) $pricing['wallet_applied'];
            $payableAmount = (float) $pricing['payable_amount'];

            $walletStatus = 'none';
            $paymentStatus = 'pending';
            $orderStatus = 'pending';

            if ($walletApplied > 0) {
                if ($paymentMethod === 'razorpay' && $payableAmount > 0) {
                    $walletStatus = 'reserved';
                } else {
                    $walletStatus = 'committed';
                }
            }

            if ($paymentMethod === 'wallet' && $payableAmount <= 0) {
                $paymentStatus = 'paid';
                $orderStatus = 'confirmed';
            }

            $order = Order::create([
                'order_number' => 'MRT-ORD-' . strtoupper(Str::random(7)),
                'user_id' => $customer->id,
                'address_id' => $address->id,
                'address_snapshot' => $address->toSnapshot(),
                'coupon_code' => $pricing['applied_coupon']?->code,
                'subtotal' => $pricing['subtotal'],
                'discount_amount' => $pricing['coupon_discount'],
                'referral_discount' => $pricing['referral_discount'],
                'tax_amount' => $pricing['tax_amount'],
                'delivery_charge' => $pricing['delivery_charge'],
                'other_charges' => $pricing['other_charges'],
                'wallet_applied' => $walletApplied,
                'total_amount' => $pricing['total_amount'],
                'payable_amount' => $payableAmount,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'wallet_status' => $walletStatus,
                'status' => $orderStatus,
            ]);

            foreach ($lockedItems as $item) {
                $product = $lockedProducts->get($item->product_id);
                $bd = $pricing['item_breakdowns'][$item->id];

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_title' => $product->title,
                    'product_image' => $product->image,
                    'variant' => $item->variant,
                    'quantity' => $item->quantity,
                    'unit_price' => $bd['live_unit_price'],
                    'line_total' => $bd['line_total'],
                ]);

                $prevQty = (int) $product->stock_qty;
                $newQty = max(0, $prevQty - (int) $item->quantity);
                $product->forceFill(['stock_qty' => $newQty])->save();

                StockAdjustment::create([
                    'product_id' => $product->id,
                    'admin_user_id' => null,
                    'change_qty' => -1 * (int) $item->quantity,
                    'previous_qty' => $prevQty,
                    'new_qty' => $newQty,
                    'reason' => "Customer Order {$order->order_number}",
                ]);
            }

            // Consume coupon usage immediately for COD/Wallet orders.
            // For Razorpay orders, CouponUsage is recorded strictly upon payment capture so failed payments never burn coupon limits.
            if ($pricing['applied_coupon'] && $paymentMethod !== 'razorpay') {
                CouponUsage::firstOrCreate(
                    ['order_id' => $order->id],
                    [
                        'coupon_id' => $pricing['applied_coupon']->id,
                        'user_id' => $customer->id,
                        'discount_amount' => $pricing['coupon_discount'],
                    ]
                );
            }

            if ($lockedReferral) {
                $lockedReferral->update([
                    'checkout_reward_used_at' => now(),
                    'checkout_order_id' => $order->id,
                ]);
            }

            if ($walletApplied > 0) {
                WalletTransaction::createIdempotent(
                    reference: $order->order_number,
                    type: 'debit',
                    category: 'order_payment',
                    attributes: [
                        'user_id' => $customer->id,
                        'order_id' => $order->id,
                        'amount' => $walletApplied,
                        'description' => $walletStatus === 'reserved'
                            ? "Wallet hold reserved for Order {$order->order_number}"
                            : "Wallet payment applied to Order {$order->order_number}",
                        'status' => $walletStatus === 'reserved' ? 'reserved' : 'completed',
                    ]
                );
            }

            $this->cartService->clear($cart);

            return $order;
        });

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        // Notify customer post-commit (never inside the retried checkout transaction)
        $dispatcher = app(\App\Services\Notifications\NotificationDispatcher::class);
        $dispatcher->dispatch(
            $customer,
            'order_placed',
            [
                'order_number' => $result->order_number,
                'amount' => number_format((float) $result->total_amount, 2),
                'status' => ucfirst((string) $result->status),
            ],
            $result,
            route('orders.show', $result, false),
            "order:{$result->id}:placed"
        );
        if ((float) $result->wallet_applied > 0 && $result->wallet_status === 'committed') {
            $dispatcher->dispatch(
                $customer,
                'wallet_debit',
                [
                    'amount' => number_format((float) $result->wallet_applied, 2),
                    'reference' => 'ORD-' . $result->order_number,
                ],
                $result,
                route('wallet.index', [], false),
                "wallet_debit:{$result->order_number}"
            );
        }

        if ($result->payment_method === 'razorpay') {
            return redirect()->route('payments.razorpay.pay', $result)
                ->with('info', "Order {$result->order_number} created. Complete your Razorpay payment below.");
        }

        return redirect()->route('orders.show', $result)
            ->with('success', "Order {$result->order_number} placed successfully!");
    }
}
