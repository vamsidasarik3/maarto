<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\EventCategory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $eventRequests = $customer->eventRequests()
            ->with(['category', 'performers'])
            ->paginate(8);
        $categories = EventCategory::active()->orderBy('display_order')->get();

        return view('customer.events', compact('customer', 'eventRequests', 'categories'));
    }
}
