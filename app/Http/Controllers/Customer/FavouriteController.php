<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerFavourite;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FavouriteController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $favourites = $customer->favourites()->with('favourable')->get()->filter(fn ($fav) => $fav->favourable !== null);
        $favouriteServices = $favourites->where('favourable_type', Service::class)->values();
        $favouriteProducts = $favourites->where('favourable_type', Product::class)->values();

        return view('customer.favourites', compact('customer', 'favouriteServices', 'favouriteProducts'));
    }

    public function toggle(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $validated = $request->validate([
            'type' => ['required', 'in:product,service'],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $modelClass = $validated['type'] === 'product' ? Product::class : Service::class;
        $target = $modelClass::query()->where('is_active', true)->findOrFail($validated['id']);

        $existing = CustomerFavourite::query()
            ->where('user_id', $customer->id)
            ->where('favourable_type', $modelClass)
            ->where('favourable_id', $target->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $added = false;
            $message = 'Removed from your favourites.';
        } else {
            CustomerFavourite::create([
                'user_id' => $customer->id,
                'favourable_type' => $modelClass,
                'favourable_id' => $target->id,
            ]);
            $added = true;
            $message = 'Saved to your favourites.';
        }

        if ($request->expectsJson()) {
            return response()->json(['favourited' => $added, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, CustomerFavourite $favourite): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        abort_if($favourite->user_id !== $customer->id, 403, 'You cannot remove this favourite.');

        $favourite->delete();

        return back()->with('success', 'Item removed from your favourites.');
    }
}
