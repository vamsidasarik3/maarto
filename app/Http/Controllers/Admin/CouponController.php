<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        $coupons = Coupon::query()->withCount('usages')->latest()->paginate(15);

        return view('admin.coupons.index', compact('coupons'));
    }

    public function create(): View
    {
        return view('admin.coupons.form', [
            'coupon' => new Coupon(['is_active' => true, 'type' => 'percent', 'min_order_amount' => 0]),
            'categories' => Category::where('type', 'product')->orderBy('name')->get(),
            'products' => Product::orderBy('title')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateCoupon($request);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');
        $validated['min_order_amount'] = $validated['min_order_amount'] ?? 0;

        Coupon::create($validated);

        return redirect()->route('admin.coupons.index')->with('success', 'Coupon created successfully.');
    }

    public function edit(Coupon $coupon): View
    {
        return view('admin.coupons.form', [
            'coupon' => $coupon,
            'categories' => Category::where('type', 'product')->orderBy('name')->get(),
            'products' => Product::orderBy('title')->get(),
        ]);
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $validated = $this->validateCoupon($request, $coupon->id);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');
        $validated['min_order_amount'] = $validated['min_order_amount'] ?? 0;

        $coupon->update($validated);

        return redirect()->route('admin.coupons.index')->with('success', 'Coupon updated successfully.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        if ($coupon->usages()->exists()) {
            $coupon->update(['is_active' => false]);

            return redirect()->route('admin.coupons.index')->with('info', 'Coupon has usage history, so it was deactivated.');
        }

        $coupon->delete();

        return redirect()->route('admin.coupons.index')->with('success', 'Coupon deleted.');
    }

    public function usages(Coupon $coupon): View
    {
        $usages = $coupon->usages()
            ->with(['user:id,name,phone,email', 'order:id,order_number,status,payment_status,total_amount'])
            ->latest()
            ->paginate(20);

        $totalDiscountGiven = (float) $coupon->usages()->sum('discount_amount');

        return view('admin.coupons.usages', compact('coupon', 'usages', 'totalDiscountGiven'));
    }

    private function validateCoupon(Request $request, ?int $ignoreId = null): array
    {
        $type = (string) $request->input('type', 'percent');
        $valueRules = ['required', 'numeric', 'min:0.01'];
        if ($type === 'percent') {
            $valueRules[] = 'max:100';
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coupons', 'code')->ignore($ignoreId)],
            'type' => ['required', 'in:percent,fixed'],
            'value' => $valueRules,
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'applicable_category_ids' => ['nullable', 'array'],
            'applicable_category_ids.*' => ['integer', 'exists:categories,id'],
            'applicable_product_ids' => ['nullable', 'array'],
            'applicable_product_ids.*' => ['integer', 'exists:products,id'],
        ], [
            'value.max' => 'Percentage discount cannot exceed 100%.',
        ]);
    }
}
