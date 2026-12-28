<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\Commerce\CartService;
use App\Services\Commerce\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            $pricing = $this->pricingService->calculate($cart, $defaultPostal, $customer);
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

    /**
     * Legacy POST /cart/checkout alias — delegates strictly to the canonical CheckoutController::store()
     * so there is only ONE authoritative checkout business-logic path.
     */
    public function checkout(Request $request, CheckoutController $checkoutController): RedirectResponse
    {
        if (! $request->filled('payment_method')) {
            $request->merge(['payment_method' => 'cod']);
        }

        return $checkoutController->store($request);
    }
}
