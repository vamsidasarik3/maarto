<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function store(Request $request, string $slug): RedirectResponse
    {
        $service = Service::active()->where('slug', $slug)->firstOrFail();
        $customer = $request->user('web');

        $validated = $request->validate([
            'scheduled_date' => ['required', 'date', 'after_or_equal:today'],
            'scheduled_slot' => ['required', 'in:09:00-11:00,11:00-13:00,14:00-16:00,16:00-18:00'],
            'address_id' => ['nullable', 'exists:customer_addresses,id'],
            'addons' => ['nullable', 'array'],
            'addons.*' => ['string', 'max:120'],
            'requirements' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($validated['address_id'])) {
            $owns = $customer->addresses()->where('id', $validated['address_id'])->exists();
            if (! $owns) {
                abort(403, 'Invalid address selected.');
            }
        }

        $duplicate = ServiceBooking::query()
            ->where('user_id', $customer->id)
            ->where('service_id', $service->id)
            ->whereDate('scheduled_date', $validated['scheduled_date'])
            ->where('scheduled_slot', $validated['scheduled_slot'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($duplicate) {
            return back()->withInput()->with('error', 'You already have an active booking for this service at the selected date and time slot.');
        }

        $allowedAddons = $service->addons ?? [];
        $selectedAddons = array_values(array_intersect($validated['addons'] ?? [], $allowedAddons));

        $selectedAddress = ! empty($validated['address_id'])
            ? $customer->addresses()->where('id', $validated['address_id'])->first()
            : $customer->addresses()->where('is_default', true)->first();

        $booking = ServiceBooking::create([
            'booking_number' => 'MRT-' . strtoupper(Str::random(8)),
            'user_id' => $customer->id,
            'service_id' => $service->id,
            'address_id' => $selectedAddress?->id,
            'address_snapshot' => $selectedAddress?->toSnapshot(),
            'scheduled_date' => $validated['scheduled_date'],
            'scheduled_slot' => $validated['scheduled_slot'],
            'selected_addons' => $selectedAddons,
            'requirements' => $validated['requirements'] ?? null,
            'total_amount' => $service->starting_price,
            'status' => 'pending',
            'verification_pin' => (string) random_int(1000, 9999),
        ]);

        app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
            $customer,
            'booking_created',
            [
                'booking_number' => $booking->booking_number,
                'service_name' => (string) $service->title,
                'status' => 'Pending Confirmation',
            ],
            $booking,
            route('bookings.show', $booking, false),
            "booking:{$booking->id}:created"
        );

        return redirect()->route('bookings.index')
            ->with('success', "Service booking {$booking->booking_number} submitted! Status: Pending confirmation.");
    }

    public function index(Request $request): View
    {
        $customer = $request->user('web');
        $status = (string) $request->query('status', 'all');

        $query = ServiceBooking::query()
            ->with(['service', 'address'])
            ->where('user_id', $customer->id);

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $bookings = $query->latest()->paginate(8)->withQueryString();

        return view('customer.bookings.index', compact('customer', 'bookings', 'status'));
    }

    public function show(Request $request, ServiceBooking $booking): View
    {
        $customer = $request->user('web');
        abort_if($booking->user_id !== $customer->id, 403, 'You do not have permission to view this booking.');

        $booking->load(['service', 'address']);

        return view('customer.bookings.show', compact('customer', 'booking'));
    }

    public function respondExtraParts(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $customer = $request->user('web');
        abort_if($booking->user_id !== $customer->id, 403, 'You do not have permission to update this booking.');

        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
        ]);

        $message = DB::transaction(function () use ($booking, $validated) {
            /** @var ServiceBooking $locked */
            $locked = ServiceBooking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->extra_parts_status !== 'pending') {
                return null;
            }

            if ($validated['decision'] === 'approve') {
                $locked->forceFill([
                    'extra_parts_status' => 'approved',
                    'extra_parts_approved_at' => now(),
                    'total_amount' => round((float) $locked->total_amount + (float) $locked->extra_parts_total, 2),
                ])->save();

                return 'Additional parts approved and added to your booking total.';
            }

            $locked->forceFill([
                'extra_parts_status' => 'rejected',
                'extra_parts_approved_at' => now(),
            ])->save();

            return 'Additional parts request declined.';
        });

        if ($message === null) {
            return back()->with('error', 'No pending extra parts approval for this booking.');
        }

        app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
            $customer,
            'booking_extra_parts_responded',
            [
                'booking_number' => $booking->booking_number,
                'status' => $validated['decision'] === 'approve' ? 'Approved' : 'Declined',
            ],
            $booking,
            route('bookings.show', $booking, false),
            "booking:{$booking->id}:extra_resp:{$validated['decision']}"
        );

        return back()->with('success', $message);
    }

    public function cancel(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $customer = $request->user('web');
        abort_if($booking->user_id !== $customer->id, 403, 'You do not have permission to cancel this booking.');

        $cancelled = \App\Support\DatabaseRetry::transaction(function () use ($booking) {
            /** @var ServiceBooking $locked */
            $locked = ServiceBooking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['pending', 'confirmed', 'technician_assigned'], true)) {
                return false;
            }

            $locked->update(['status' => 'cancelled']);

            return true;
        });

        if (! $cancelled) {
            return back()->with('error', 'This booking can no longer be cancelled at its current stage.');
        }

        app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
            $customer,
            'booking_status_updated',
            [
                'booking_number' => $booking->booking_number,
                'status' => 'Cancelled',
            ],
            $booking,
            route('bookings.show', $booking, false),
            "booking:{$booking->id}:status:cancelled"
        );

        return back()->with('success', "Booking {$booking->booking_number} has been cancelled.");
    }
}
