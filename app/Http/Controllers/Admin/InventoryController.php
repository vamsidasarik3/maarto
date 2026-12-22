<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = Product::query()->with(['category', 'brand']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
        }

        if ($stockFilter = $request->input('stock_status')) {
            if ($stockFilter === 'out') {
                $query->where('stock_qty', 0);
            } elseif ($stockFilter === 'low') {
                $query->where('stock_qty', '>', 0)->where('stock_qty', '<=', 10);
            } elseif ($stockFilter === 'in') {
                $query->where('stock_qty', '>', 10);
            }
        }

        $products = $query->orderBy('stock_qty')->paginate(15)->withQueryString();
        $adjustments = StockAdjustment::query()->with(['product', 'adminUser'])->latest()->limit(15)->get();

        return view('admin.inventory.index', compact('products', 'adjustments'));
    }

    public function adjust(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'new_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $admin = Auth::guard('admin')->user();
        $previousQty = (int) $product->stock_qty;
        $newQty = (int) $validated['new_qty'];
        $change = $newQty - $previousQty;

        DB::transaction(function () use ($product, $admin, $previousQty, $newQty, $change, $validated) {
            $product->update(['stock_qty' => $newQty]);

            StockAdjustment::create([
                'product_id' => $product->id,
                'admin_user_id' => $admin?->id,
                'change_qty' => $change,
                'previous_qty' => $previousQty,
                'new_qty' => $newQty,
                'reason' => $validated['reason'] ?? 'Manual adjustment',
            ]);
        });

        $this->activityLog->log('inventory', "Adjusted stock for {$product->title} ({$previousQty} -> {$newQty})", $product, ['change' => $change], null, 'adjusted');

        return back()->with('success', "Stock for '{$product->title}' updated to {$newQty}.");
    }
}
