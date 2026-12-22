<?php

namespace App\Services\Commerce;

use App\Models\Cart;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CartService
{
    public const SESSION_CART_KEY = 'maarto_cart_id';

    public function resolve(Request $request, bool $createIfMissing = false): ?Cart
    {
        $user = Auth::guard('web')->user();
        $sessionId = $request->session()->getId();

        if ($user) {
            return $this->mergeGuestCart($request, $user, $createIfMissing);
        }

        $cartId = $request->session()->get(self::SESSION_CART_KEY);
        $cart = $cartId
            ? Cart::where('id', $cartId)->whereNull('user_id')->where('status', 'active')->first()
            : null;

        if (! $cart) {
            $cart = Cart::where('session_id', $sessionId)->whereNull('user_id')->where('status', 'active')->first();
        }

        if (! $cart && $createIfMissing) {
            $cart = Cart::create([
                'session_id' => $sessionId,
                'status' => 'active',
            ]);
        }

        if ($cart) {
            $request->session()->put(self::SESSION_CART_KEY, $cart->id);
        }

        return $cart;
    }

    public function mergeGuestCart(Request $request, User $user, bool $createIfMissing = false): ?Cart
    {
        $sessionId = $request->session()->getId();
        $cart = Cart::where('user_id', $user->id)->where('status', 'active')->first();

        $guestCartId = $request->session()->get(self::SESSION_CART_KEY);
        $guestCart = $guestCartId
            ? Cart::with('items.product')->where('id', $guestCartId)->whereNull('user_id')->first()
            : null;

        if (! $guestCart) {
            $guestCart = Cart::with('items.product')
                ->where('session_id', $sessionId)
                ->whereNull('user_id')
                ->where('status', 'active')
                ->first();
        }

        if (! $cart && ($createIfMissing || $guestCart)) {
            $cart = Cart::create([
                'user_id' => $user->id,
                'session_id' => $sessionId,
                'status' => 'active',
            ]);
        }

        if ($cart && $guestCart && $guestCart->id !== $cart->id) {
            foreach ($guestCart->items as $guestItem) {
                if (! $guestItem->product || $guestItem->product->trashed() || ! $guestItem->product->is_active) {
                    continue;
                }

                $existing = $cart->items()
                    ->where('product_id', $guestItem->product_id)
                    ->where('variant', $guestItem->variant)
                    ->first();

                $maxStock = max(1, (int) $guestItem->product->stock_qty);
                $mergedQty = min(($existing?->quantity ?? 0) + (int) $guestItem->quantity, $maxStock);

                if ($existing) {
                    $existing->update([
                        'quantity' => $mergedQty,
                        'unit_price' => $guestItem->product->price,
                    ]);
                } else {
                    $cart->items()->create([
                        'product_id' => $guestItem->product_id,
                        'variant' => $guestItem->variant,
                        'quantity' => $mergedQty,
                        'unit_price' => $guestItem->product->price,
                    ]);
                }
            }

            if (empty($cart->coupon_code) && ! empty($guestCart->coupon_code)) {
                $cart->update(['coupon_code' => $guestCart->coupon_code]);
            }

            $guestCart->delete();
            $request->session()->forget(self::SESSION_CART_KEY);
        }

        return $cart;
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
        $cart->update([
            'coupon_code' => null,
            'apply_wallet' => false,
            'apply_referral' => false,
        ]);
    }
}
