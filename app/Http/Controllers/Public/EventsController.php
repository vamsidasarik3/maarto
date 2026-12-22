<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\EventBanner;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EventsController extends Controller
{
    public function index(): View
    {
        $banners = EventBanner::activeNow()->orderBy('display_order')->get();
        $categories = EventCategory::active()->orderBy('display_order')->get();
        $performers = EventPerformer::active()->with('category')->orderBy('display_order')->limit(8)->get();

        return view('public.events.index', compact('banners', 'categories', 'performers'));
    }

    public function category(string $slug): View
    {
        $category = EventCategory::active()->where('slug', $slug)->firstOrFail();
        $banners = EventBanner::activeNow()->orderBy('display_order')->get();

        $performers = EventPerformer::active()
            ->with('category')
            ->orderByRaw('CASE WHEN event_category_id = ? THEN 0 ELSE 1 END', [$category->id])
            ->orderBy('display_order')
            ->get();

        $customer = auth('web')->user();
        $googleMapsKey = config('services.google_maps.api_key');

        return view('public.events.category', compact('category', 'banners', 'performers', 'customer', 'googleMapsKey'));
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'event_category_id' => ['required', 'integer', 'exists:event_categories,id'],
            'performer_ids' => ['required', 'array', 'min:1'],
            'performer_ids.*' => ['integer', 'exists:event_performers,id'],
            'customer_name' => ['required', 'string', 'max:140'],
            'mobile_number' => ['required', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'email' => ['nullable', 'email', 'max:160'],
            'event_date' => ['required', 'date', 'after_or_equal:today'],
            'preferred_time' => ['nullable', 'string', 'max:60'],
            'budget_min' => ['nullable', 'numeric', 'min:0'],
            'budget_max' => ['nullable', 'numeric', 'min:0', 'gte:budget_min'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'address' => ['required', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'google_place_id' => ['nullable', 'string', 'max:255'],
            'additional_requirements' => ['nullable', 'string', 'max:2000'],
        ], [
            'performer_ids.required' => 'Please select at least one performer or entertainment act.',
            'performer_ids.min' => 'Please select at least one performer or entertainment act.',
        ]);

        $category = EventCategory::active()->find($validated['event_category_id']);
        if (! $category) {
            return back()->withInput()->withErrors(['event_category_id' => 'Selected event category is no longer available.']);
        }

        $activePerformerIds = EventPerformer::active()
            ->whereIn('id', $validated['performer_ids'])
            ->pluck('id')
            ->all();

        if (count($activePerformerIds) !== count(array_unique($validated['performer_ids']))) {
            return back()->withInput()->withErrors([
                'performer_ids' => 'One or more selected performers are currently inactive or unavailable for enquiry.',
            ]);
        }

        // Prevent accidental duplicate submissions within 5 minutes
        $recentDuplicate = EventRequest::query()
            ->where('mobile_number', $validated['mobile_number'])
            ->where('event_category_id', $category->id)
            ->whereDate('event_date', $validated['event_date'])
            ->where('address', $validated['address'])
            ->where('created_at', '>=', now()->subMinutes(5))
            ->first();

        if ($recentDuplicate) {
            return redirect()->route('events.confirmation', $recentDuplicate->request_number)
                ->with('info', 'Your duplicate submission was prevented — showing your existing event enquiry.');
        }

        $eventRequest = DB::transaction(function () use ($validated, $category, $activePerformerIds) {
            $req = EventRequest::create([
                'request_number' => 'MRT-EVT-' . strtoupper(Str::random(7)),
                'user_id' => auth('web')->id(),
                'event_category_id' => $category->id,
                'customer_name' => $validated['customer_name'],
                'mobile_number' => $validated['mobile_number'],
                'email' => $validated['email'] ?? null,
                'event_date' => $validated['event_date'],
                'preferred_time' => $validated['preferred_time'] ?? null,
                'budget_min' => $validated['budget_min'] ?? null,
                'budget_max' => $validated['budget_max'] ?? null,
                'guest_count' => $validated['guest_count'] ?? null,
                'address' => $validated['address'],
                'landmark' => $validated['landmark'] ?? null,
                'city' => $validated['city'],
                'postal_code' => $validated['postal_code'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'google_place_id' => $validated['google_place_id'] ?? null,
                'additional_requirements' => $validated['additional_requirements'] ?? null,
                'status' => 'pending',
            ]);

            $req->performers()->sync($activePerformerIds);

            return $req;
        });

        return redirect()->route('events.confirmation', $eventRequest->request_number)
            ->with('success', 'Your event enquiry has been submitted! Our Maarto Events team will contact you shortly.');
    }

    public function confirmation(string $requestNumber): View
    {
        $eventRequest = EventRequest::query()
            ->with(['category', 'performers'])
            ->where('request_number', $requestNumber)
            ->firstOrFail();

        return view('public.events.confirmation', compact('eventRequest'));
    }
}
