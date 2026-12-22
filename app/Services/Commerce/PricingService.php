<?php

namespace App\Services\Commerce;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Referral;
use App\Models\User;
use App\Services\Admin\SettingsService;

class PricingService
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public static function toPaise(float|int|string|null $rupees): int
    {
        return (int) round(((float) ($rupees ?? 0)) * 100);
    }

    public static function toRupees(int $paise): float
    {
        return round($paise / 100, 2);
    }

    /**
     * Find an unused eligible checkout referral record for a customer.
     * Kept separate from registration commission tracking.
     */
    public function findEligibleReferral(?User $user): ?Referral
    {
        if (! $user) {
            return null;
        }

        if (! (bool) $this->settings->get('referral_checkout_benefit_enabled', true)) {
            return null;
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('referral_settings')
            && ! \App\Models\ReferralSetting::current()->allow_referral_checkout_benefit) {
            return null;
        }

        // First priority: customer was referred and hasn't used their checkout referral benefit yet.
        $asReferred = Referral::query()
            ->where('referred_id', $user->id)
            ->whereNull('checkout_reward_used_at')
            ->orderBy('id')
            ->first();

        if ($asReferred) {
            return $asReferred;
        }

        // Otherwise: customer is a referrer with a completed referral whose checkout benefit hasn't been used.
        return Referral::query()
            ->where('referrer_id', $user->id)
            ->where('status', 'completed')
            ->whereNull('checkout_reward_used_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Authoritative backend cart & checkout pricing engine (integer paise).
     */
    public function calculate(
        Cart $cart,
        ?string $postalCode = null,
        ?User $customer = null,
        ?bool $applyWalletOverride = null,
        ?bool $applyReferralOverride = null
    ): array {
        $cart->loadMissing('items.product');
        $customer = $customer ?? $cart->user;

        $defaultTaxRate = (float) $this->settings->get('default_tax_rate', 18.00);
        $defaultDeliveryPaise = self::toPaise($this->settings->get('default_delivery_charge', 49.00));
        $freeThresholdPaise = self::toPaise($this->settings->get('free_delivery_threshold', 999.00));
        $otherChargesPaise = self::toPaise($this->settings->get('other_charges', 0.00));
        $deliveryMode = (string) $this->settings->get('delivery_mode', 'flat_or_threshold');
        $pincodeRules = $this->settings->get('pincode_delivery_rules', []);
        if (! is_array($pincodeRules)) {
            $pincodeRules = [];
        }

        $subtotalPaise = 0;
        $compareSavingsPaise = 0;
        $warnings = [];
        $hasBlockingIssues = false;
        $itemBreakdowns = [];

        foreach ($cart->items as $item) {
            /** @var CartItem $item */
            $product = $item->product;

            if (! $product || $product->trashed() || ! $product->is_active) {
                $hasBlockingIssues = true;
                $warnings[] = [
                    'item_id' => $item->id,
                    'type' => 'unavailable',
                    'message' => ($product?->title ?? 'A product in your cart') . ' is no longer available. Please remove it before checkout.',
                ];
                $itemBreakdowns[$item->id] = [
                    'available' => false,
                    'product_id' => $item->product_id,
                    'category_id' => $product?->category_id,
                    'live_unit_paise' => self::toPaise($item->unit_price),
                    'line_total_paise' => 0,
                    'tax_rate' => 0.0,
                    'price_changed' => false,
                ];
                continue;
            }

            if ($item->variant !== null && ! empty($product->variants) && ! in_array($item->variant, $product->variants, true)) {
                $hasBlockingIssues = true;
                $warnings[] = [
                    'item_id' => $item->id,
                    'type' => 'variant_unavailable',
                    'message' => "{$product->title} ({$item->variant}) variant is no longer available.",
                ];
                $itemBreakdowns[$item->id] = [
                    'available' => false,
                    'product_id' => $product->id,
                    'category_id' => $product->category_id,
                    'live_unit_paise' => self::toPaise($product->price),
                    'line_total_paise' => 0,
                    'tax_rate' => (float) ($product->tax_rate ?? $defaultTaxRate),
                    'price_changed' => false,
                ];
                continue;
            }

            if ((int) $product->stock_qty < (int) $item->quantity) {
                $hasBlockingIssues = true;
                $warnings[] = [
                    'item_id' => $item->id,
                    'type' => 'stock',
                    'message' => $product->stock_qty > 0
                        ? "Only {$product->stock_qty} unit(s) of {$product->title} remaining in stock."
                        : "{$product->title} is currently out of stock.",
                ];
            }

            $liveUnitPaise = self::toPaise($product->price);
            $snapshotUnitPaise = self::toPaise($item->unit_price);
            $priceChanged = $liveUnitPaise !== $snapshotUnitPaise;

            if ($priceChanged) {
                $warnings[] = [
                    'item_id' => $item->id,
                    'type' => 'price_changed',
                    'message' => "Price for {$product->title} updated from ₹" . number_format(self::toRupees($snapshotUnitPaise), 2) . ' to ₹' . number_format(self::toRupees($liveUnitPaise), 2) . '.',
                ];
            }

            $linePaise = $liveUnitPaise * (int) $item->quantity;
            $subtotalPaise += $linePaise;

            $comparePaise = self::toPaise($product->compare_at_price);
            if ($comparePaise > $liveUnitPaise) {
                $compareSavingsPaise += ($comparePaise - $liveUnitPaise) * (int) $item->quantity;
            }

            $itemTaxRate = $product->tax_rate !== null ? (float) $product->tax_rate : $defaultTaxRate;

            $itemBreakdowns[$item->id] = [
                'available' => true,
                'product_id' => $product->id,
                'category_id' => $product->category_id,
                'live_unit_paise' => $liveUnitPaise,
                'live_unit_price' => self::toRupees($liveUnitPaise),
                'line_total_paise' => $linePaise,
                'line_total' => self::toRupees($linePaise),
                'tax_rate' => $itemTaxRate,
                'price_changed' => $priceChanged,
            ];
        }

        // Coupon Validation & Discount (supports min order, max cap, usage limits, product/category restrictions)
        $couponDiscountPaise = 0;
        $appliedCoupon = null;
        $couponError = null;

        if (! empty($cart->coupon_code) && $subtotalPaise > 0) {
            $coupon = Coupon::where('code', $cart->coupon_code)->first();
            $validation = $this->validateCouponForCart($coupon, $subtotalPaise, $itemBreakdowns, $customer);

            if ($validation['valid']) {
                $appliedCoupon = $coupon;
                $couponDiscountPaise = $validation['discount_paise'];
            } else {
                $couponError = $validation['reason'];
                $warnings[] = [
                    'item_id' => null,
                    'type' => 'coupon_invalid',
                    'message' => $couponError,
                ];
            }
        }

        // Referral Checkout Benefit (separate from registration commissions, capped so discounts never exceed subtotal)
        $eligibleReferral = $this->findEligibleReferral($customer);
        $referralRequested = $applyReferralOverride ?? (bool) $cart->apply_referral;
        $referralDiscountPaise = 0;
        $appliedReferral = null;
        $referralMinPaise = self::toPaise($this->settings->get('referral_checkout_min_order', 300.00));

        if ($eligibleReferral && $subtotalPaise > 0 && ($subtotalPaise - $couponDiscountPaise) >= $referralMinPaise) {
            $refType = (string) $this->settings->get('referral_checkout_discount_type', 'fixed');
            $refVal = (float) $this->settings->get('referral_checkout_discount_value', 50.00);
            $remainingSubtotalPaise = max(0, $subtotalPaise - $couponDiscountPaise);

            $potentialRefPaise = $refType === 'percent'
                ? (int) round($remainingSubtotalPaise * ($refVal / 100))
                : self::toPaise($refVal);

            $potentialRefPaise = min($potentialRefPaise, $remainingSubtotalPaise);

            if ($referralRequested && $potentialRefPaise > 0) {
                $referralDiscountPaise = $potentialRefPaise;
                $appliedReferral = $eligibleReferral;
            }
        } else {
            $potentialRefPaise = 0;
        }

        $totalDiscountPaise = min($subtotalPaise, $couponDiscountPaise + $referralDiscountPaise);
        $taxableAmountPaise = max(0, $subtotalPaise - $totalDiscountPaise);

        // Prorate combined discounts across active items for accurate per-product GST
        $taxPaise = 0;
        if ($subtotalPaise > 0 && $taxableAmountPaise > 0) {
            $discountRatio = $taxableAmountPaise / $subtotalPaise;
            foreach ($itemBreakdowns as $bd) {
                if (! $bd['available'] || $bd['line_total_paise'] <= 0) {
                    continue;
                }
                $itemTaxablePaise = (int) round($bd['line_total_paise'] * $discountRatio);
                $taxPaise += (int) round($itemTaxablePaise * ($bd['tax_rate'] / 100));
            }
        }

        // Delivery calculation (0 for empty cart)
        $deliveryPaise = 0;
        if ($subtotalPaise > 0) {
            $cleanPin = trim((string) $postalCode);
            if ($deliveryMode === 'free') {
                $deliveryPaise = 0;
            } elseif ($cleanPin !== '' && array_key_exists($cleanPin, $pincodeRules)) {
                $deliveryPaise = self::toPaise($pincodeRules[$cleanPin]);
            } elseif ($deliveryMode === 'flat_or_threshold' && $freeThresholdPaise > 0 && $taxableAmountPaise >= $freeThresholdPaise) {
                $deliveryPaise = 0;
            } else {
                $deliveryPaise = $defaultDeliveryPaise;
            }
        }

        $appliedOtherPaise = $subtotalPaise > 0 ? $otherChargesPaise : 0;
        $totalPaise = $taxableAmountPaise + $taxPaise + $deliveryPaise + $appliedOtherPaise;

        // Wallet calculation (never deducted during preview; strictly capped at available balance & total)
        $walletEnabled = (bool) $this->settings->get('payment_wallet_enabled', true);
        $walletBalancePaise = ($customer && $walletEnabled) ? self::toPaise($customer->walletBalance()) : 0;
        $walletRequested = $applyWalletOverride ?? (bool) $cart->apply_wallet;
        $walletAppliedPaise = ($walletRequested && $walletEnabled && $totalPaise > 0)
            ? min($walletBalancePaise, $totalPaise)
            : 0;
        $payablePaise = max(0, $totalPaise - $walletAppliedPaise);

        $amountToFreeDeliveryPaise = ($deliveryMode === 'flat_or_threshold' && $freeThresholdPaise > $taxableAmountPaise && $subtotalPaise > 0)
            ? ($freeThresholdPaise - $taxableAmountPaise)
            : 0;

        $paymentOptions = [
            'cod' => (bool) $this->settings->get('payment_cod_enabled', true),
            'wallet' => $walletEnabled && $walletBalancePaise >= $totalPaise && $totalPaise > 0,
            'razorpay' => (bool) $this->settings->get('payment_razorpay_enabled', false),
        ];

        return [
            'subtotal_paise' => $subtotalPaise,
            'subtotal' => self::toRupees($subtotalPaise),
            'item_savings_paise' => $compareSavingsPaise,
            'item_savings' => self::toRupees($compareSavingsPaise),
            'coupon_discount_paise' => $couponDiscountPaise,
            'coupon_discount' => self::toRupees($couponDiscountPaise),
            'applied_coupon' => $appliedCoupon,
            'coupon_error' => $couponError,
            'eligible_referral' => $eligibleReferral,
            'potential_referral_discount' => self::toRupees($potentialRefPaise ?? 0),
            'referral_min_order' => self::toRupees($referralMinPaise),
            'referral_discount_paise' => $referralDiscountPaise,
            'referral_discount' => self::toRupees($referralDiscountPaise),
            'applied_referral' => $appliedReferral,
            'taxable_amount_paise' => $taxableAmountPaise,
            'taxable_amount' => self::toRupees($taxableAmountPaise),
            'tax_paise' => $taxPaise,
            'tax_amount' => self::toRupees($taxPaise),
            'delivery_paise' => $deliveryPaise,
            'delivery_charge' => self::toRupees($deliveryPaise),
            'other_charges_paise' => $appliedOtherPaise,
            'other_charges' => self::toRupees($appliedOtherPaise),
            'total_paise' => $totalPaise,
            'total_amount' => self::toRupees($totalPaise),
            'wallet_enabled' => $walletEnabled,
            'wallet_balance_paise' => $walletBalancePaise,
            'wallet_balance' => self::toRupees($walletBalancePaise),
            'wallet_applied_paise' => $walletAppliedPaise,
            'wallet_applied' => self::toRupees($walletAppliedPaise),
            'payable_paise' => $payablePaise,
            'payable_amount' => self::toRupees($payablePaise),
            'payment_options' => $paymentOptions,
            'free_delivery_threshold' => self::toRupees($freeThresholdPaise),
            'amount_to_free_delivery' => self::toRupees($amountToFreeDeliveryPaise),
            'item_breakdowns' => $itemBreakdowns,
            'warnings' => $warnings,
            'has_blocking_issues' => $hasBlockingIssues,
        ];
    }

    public function validateCouponForCart(?Coupon $coupon, int $subtotalPaise, array $itemBreakdowns, ?User $customer): array
    {
        if (! $coupon || ! $coupon->is_active) {
            return ['valid' => false, 'discount_paise' => 0, 'reason' => 'Coupon code is invalid or inactive.'];
        }

        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            return ['valid' => false, 'discount_paise' => 0, 'reason' => "Coupon '{$coupon->code}' is not active yet."];
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            return ['valid' => false, 'discount_paise' => 0, 'reason' => "Coupon '{$coupon->code}' has expired."];
        }

        $minOrderPaise = self::toPaise($coupon->min_order_amount);
        if ($subtotalPaise < $minOrderPaise) {
            return [
                'valid' => false,
                'discount_paise' => 0,
                'reason' => "Minimum order of ₹" . number_format((float) $coupon->min_order_amount, 2) . " required for coupon '{$coupon->code}'.",
            ];
        }

        if ($coupon->usage_limit !== null) {
            $totalUsages = CouponUsage::where('coupon_id', $coupon->id)->count();
            if ($totalUsages >= $coupon->usage_limit) {
                return ['valid' => false, 'discount_paise' => 0, 'reason' => "Coupon '{$coupon->code}' usage limit has been reached."];
            }
        }

        if ($customer && $coupon->per_user_limit !== null) {
            $userUsages = CouponUsage::where('coupon_id', $coupon->id)->where('user_id', $customer->id)->count();
            if ($userUsages >= $coupon->per_user_limit) {
                return ['valid' => false, 'discount_paise' => 0, 'reason' => "You have already used coupon '{$coupon->code}' the maximum number of times."];
            }
        }

        $allowedCats = array_map('intval', $coupon->applicable_category_ids ?? []);
        $allowedProds = array_map('intval', $coupon->applicable_product_ids ?? []);
        $eligiblePaise = 0;

        foreach ($itemBreakdowns as $bd) {
            if (! $bd['available'] || $bd['line_total_paise'] <= 0) {
                continue;
            }
            $catOk = empty($allowedCats) || in_array((int) ($bd['category_id'] ?? 0), $allowedCats, true);
            $prodOk = empty($allowedProds) || in_array((int) ($bd['product_id'] ?? 0), $allowedProds, true);
            if ($catOk && $prodOk) {
                $eligiblePaise += $bd['line_total_paise'];
            }
        }

        if ($eligiblePaise <= 0) {
            return ['valid' => false, 'discount_paise' => 0, 'reason' => "Coupon '{$coupon->code}' does not apply to the items in your cart."];
        }

        if ($coupon->type === 'percent') {
            $discountPaise = (int) round($eligiblePaise * ((float) $coupon->value / 100));
            if ($coupon->max_discount_amount !== null) {
                $discountPaise = min($discountPaise, self::toPaise($coupon->max_discount_amount));
            }
        } else {
            $discountPaise = self::toPaise($coupon->value);
        }

        $discountPaise = min($discountPaise, $eligiblePaise);

        return ['valid' => true, 'discount_paise' => $discountPaise, 'reason' => null];
    }
}
