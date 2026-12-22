<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AddressController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $city = trim((string) $request->query('city', ''));

        $query = CustomerAddress::query()->with('user')->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('recipient_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('address_line_1', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($city !== '') {
            $query->where('city', $city);
        }

        $addresses = $query->paginate(15)->withQueryString();
        $cities = CustomerAddress::query()
            ->select('city')
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return view('admin.addresses.index', compact('addresses', 'cities', 'search', 'city'));
    }

    public function show(CustomerAddress $address): View
    {
        $address->load('user');
        $googleMapsKey = config('services.google_maps.api_key');

        return view('admin.addresses.show', compact('address', 'googleMapsKey'));
    }
}
