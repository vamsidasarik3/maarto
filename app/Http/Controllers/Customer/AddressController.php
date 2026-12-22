<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AddressController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $addresses = $customer->addresses()->get();
        $googleMapsKey = config('services.google_maps.api_key');

        return view('customer.addresses', compact('customer', 'addresses', 'googleMapsKey'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $validated = $this->validateAddress($request);

        $created = DB::transaction(function () use ($customer, $validated, $request) {
            $isDefault = $request->boolean('is_default') || ! $customer->addresses()->exists();

            if ($isDefault) {
                $customer->addresses()->update(['is_default' => false]);
            }

            $address = $customer->addresses()->create(array_merge($validated, [
                'is_default' => $isDefault,
            ]));

            if ($isDefault && ! empty($validated['city'])) {
                $customer->forceFill(['default_city' => $validated['city']])->saveQuietly();
            }

            return $address;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Address saved successfully.',
                'address' => $created->toSnapshot(),
            ], 201);
        }

        return back()->with('success', 'Address saved successfully.');
    }

    public function update(Request $request, CustomerAddress $address): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $this->ensureOwnsAddress($customer, $address);

        $validated = $this->validateAddress($request);

        DB::transaction(function () use ($customer, $address, $validated, $request) {
            $isDefault = $request->boolean('is_default');

            if ($isDefault) {
                $customer->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            }

            $address->update(array_merge($validated, [
                'is_default' => $isDefault || $address->is_default,
            ]));
        });

        return back()->with('success', 'Address updated successfully.');
    }

    public function setDefault(Request $request, CustomerAddress $address): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $this->ensureOwnsAddress($customer, $address);

        DB::transaction(function () use ($customer, $address) {
            $customer->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);

            if ($address->city) {
                $customer->forceFill(['default_city' => $address->city])->saveQuietly();
            }
        });

        return back()->with('success', 'Default address updated.');
    }

    public function destroy(Request $request, CustomerAddress $address): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $this->ensureOwnsAddress($customer, $address);

        DB::transaction(function () use ($customer, $address) {
            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $next = $customer->addresses()->first();
                if ($next) {
                    $next->update(['is_default' => true]);
                }
            }
        });

        return back()->with('success', 'Address deleted.');
    }

    private function validateAddress(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:80'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'place_id' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function ensureOwnsAddress(User $customer, CustomerAddress $address): void
    {
        if ($address->user_id !== $customer->id) {
            abort(403, 'You do not have permission to modify this address.');
        }
    }
}
