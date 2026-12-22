<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Services\Commerce\CartService;
use App\Services\Commerce\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly PricingService $pricingService
    ) {
    }

    public function index(Request $request): View
    {
        $cart = $this->cartService->resolve($request, false);
        $pricing = null;

        if ($cart) {
            $cart->load('items.product');
            $customer = $request->user('web');
            $defaultPostal = $customer?->addresses()->where('is_default', true)->value('postal_code');
            $pricing = $this->pricingService->calculate($cart, $defaultPostal);
        }

        return view('public.cart', compact('cart', 'pricing'));
    }

    public function add(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'variant' => ['nullable', 'string', 'max:120'],
        ]);

        $product = Product::active()->findOrFail($validated['product_id']);

        if (! $product->isInStock()) {
            return back()->with('error', 'This product is currently out of stock.');
        }

        $variant = trim((string) ($validated['variant'] ?? ''));
        if (! empty($product->variants) && $variant !== '' && ! in_array($variant, $product->variants, true)) {
            return back()->withErrors(['variant' => 'Selected product variant is not valid.']);
        }
        $variantKey = $variant !== '' ? $variant : null;

        $cart = $this->cartService->resolve($request, true);

        $existingItem = $cart->items()
            ->where('product_id', $product->id)
            ->where('variant', $variantKey)
            ->first();

        $desiredQty = ($existingItem?->quantity ?? 0) + (int) $validated['quantity'];
        if ($desiredQty > (int) $product->stock_qty) {
            return back()->with('error', "Only {$product->stock_qty} unit(s) available in stock.");
        }

        if ($existingItem) {
            $existingItem->update([
                'quantity' => $desiredQty,
                'unit_price' => $product->price,
            ]);
        } else {
            $cart->items()->create([
                'product_id' => $product->id,
                'variant' => $variantKey,
                'quantity' => (int) $validated['quantity'],
                'unit_price' => $product->price,
            ]);
        }

        return redirect()->route('cart.index')->with('success', "'{$product->title}' added to your cart.");
    }

    public function update(Request $request, CartItem $item): RedirectResponse
    {
        $cart = $this->cartService->resolve($request, false);
        if (! $cart || $item->cart_id !== $cart->id) {
            abort(403);
        }

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $product = $item->product;
        if (! $product || $product->trashed() || ! $product->is_active) {
            return back()->with('error', 'This product is no longer available. Please remove it from your cart.');
        }

        if ((int) $validated['quantity'] > (int) $product->stock_qty) {
            return back()->with('error', "Only {$product->stock_qty} unit(s) available in stock.");
        }

        $item->update([
            'quantity' => (int) $validated['quantity'],
            'unit_price' => $product->price,
        ]);

        return back()->with('success', 'Cart updated.');
    }

    public function remove(Request $request, CartItem $item): RedirectResponse
    {
        $cart = $this->cartService->resolve($request, false);
        if (! $cart || $item->cart_id !== $cart->id) {
            abort(403);
        }

        $item->delete();

        return back()->with('success', 'Item removed from cart.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $cart = $this->cartService->resolve($request, false);
        if ($cart) {
            $this->cartService->clear($cart);
        }

        return redirect()->route('cart.index')->with('success', 'Your cart has been cleared.');
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:50'],
        ]);

        $code = strtoupper(trim($validated['coupon_code']));
        $coupon = Coupon::where('code', $code)->first();

        $cart = $this->cartService->resolve($request, false);
        if (! $cart || $cart->items()->count() === 0) {
            return back()->with('error', 'Add items to your cart before applying a coupon.');
        }

        $customer = $request->user('web');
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

    public function removeCoupon(Request $request): RedirectResponse
    {
        $cart = $this->cartService->resolve($request, false);
        if ($cart) {
            $cart->update(['coupon_code' => null]);
        }

        return back()->with('success', 'Coupon removed.');
    }

    public function checkout(Request $request): RedirectResponse
    {
        $customer = $request->user('web');
        $cart = $this->cartService->resolve($request, false);

        if (! $cart || $cart->items()->count() === 0) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $validated = $request->validate([
            'address_id' => ['required', 'integer', 'exists:customer_addresses,id'],
        ]);

        $address = $customer->addresses()->where('id', $validated['address_id'])->first();
        if (! $address) {
            abort(403, 'Selected address does not belong to your account.');
        }

        $order = DB::transaction(function () use ($customer, $cart, $address) {
            $cart->load('items');
            $productIds = $cart->items->pluck('product_id')->unique()->values()->all();

            // Pessimistic lock prevents concurrent overselling
            $lockedProducts = Product::withTrashed()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($cart->items as $item) {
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

            $pricing = $this->pricingService->calculate($cart, $address->postal_code);

            $order = Order::create([
                'order_number' => 'MRT-ORD-' . strtoupper(Str::random(7)),
                'user_id' => $customer->id,
                'address_id' => $address->id,
                'address_snapshot' => $address->toSnapshot(),
                'coupon_code' => $pricing['applied_coupon']?->code,
                'subtotal' => $pricing['subtotal'],
                'discount_amount' => $pricing['coupon_discount'],
                'tax_amount' => $pricing['tax_amount'],
                'delivery_charge' => $pricing['delivery_charge'],
                'other_charges' => $pricing['other_charges'],
                'total_amount' => $pricing['total_amount'],
                'payment_status' => 'pending',
                'status' => 'pending',
            ]);

            foreach ($cart->items as $item) {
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

            $this->cartService->clear($cart);

            return $order;
        });

        if ($order instanceof RedirectResponse) {
            return $order;
        }

        return redirect()->route('orders.show', $order)
            ->with('success', "Order {$order->order_number} placed! Payment status: Pending.");
    }
}
