<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = ServiceBooking::query()->with(['user', 'service', 'address'])->latest();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $bookings = $query->paginate(15)->withQueryString();

        return view('admin.bookings.index', compact('bookings'));
    }

    public function show(ServiceBooking $booking): View
    {
        $booking->load(['user', 'service', 'address']);

        return view('admin.bookings.show', compact('booking'));
    }

    public function updateStatus(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,in_progress,completed,cancelled'],
            'technician_name' => ['nullable', 'string', 'max:120'],
            'technician_phone' => ['nullable', 'string', 'max:25'],
        ]);

        $old = $booking->status;
        $updates = ['status' => $validated['status']];
        if (array_key_exists('technician_name', $validated) && $validated['technician_name'] !== null) {
            $updates['technician_name'] = $validated['technician_name'];
        }
        if (array_key_exists('technician_phone', $validated) && $validated['technician_phone'] !== null) {
            $updates['technician_phone'] = $validated['technician_phone'];
        }

        $booking->update($updates);

        $this->activityLog->log('bookings', "Updated booking {$booking->booking_number} ({$old} -> {$booking->status})", $booking, [], null, 'status_updated');

        return back()->with('success', "Booking {$booking->booking_number} updated to " . ucfirst($booking->status) . '.');
    }

    public function verifyPin(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'max:10'],
        ]);

        if (! $booking->verification_pin) {
            return back()->with('error', 'No verification PIN is assigned to this booking.');
        }

        if (! hash_equals((string) $booking->verification_pin, trim($validated['pin']))) {
            return back()->withErrors(['pin' => 'The entered verification PIN does not match the customer PIN.']);
        }

        $booking->forceFill([
            'pin_verified_at' => now(),
            'status' => $booking->status === 'confirmed' ? 'in_progress' : $booking->status,
        ])->save();

        $this->activityLog->log('bookings', "Verified service PIN for booking {$booking->booking_number}", $booking, [], null, 'pin_verified');

        return back()->with('success', "Service PIN verified for booking {$booking->booking_number}.");
    }

    public function proposeExtraParts(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'part_name' => ['required', 'string', 'max:150'],
            'part_amount' => ['required', 'numeric', 'min:1', 'max:100000'],
        ]);

        DB::transaction(function () use ($booking, $validated) {
            /** @var ServiceBooking $locked */
            $locked = ServiceBooking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            $parts = $locked->extra_parts ?? [];
            $parts[] = [
                'name' => trim($validated['part_name']),
                'amount' => round((float) $validated['part_amount'], 2),
                'added_at' => now()->toDateTimeString(),
            ];

            $extraTotal = collect($parts)->sum('amount');

            $locked->forceFill([
                'extra_parts' => $parts,
                'extra_parts_total' => round($extraTotal, 2),
                'extra_parts_status' => 'pending',
                'extra_parts_approved_at' => null,
            ])->save();
        });

        $this->activityLog->log('bookings', "Proposed extra part '{$validated['part_name']}' (₹{$validated['part_amount']}) on {$booking->booking_number}", $booking, [], null, 'extra_parts_proposed');

        return back()->with('success', 'Extra part added and sent for customer digital approval.');
    }

    public function recordPayment(Request $request, ServiceBooking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:online,technician_direct'],
            'payment_status' => ['required', 'in:pending,paid,refunded'],
            'payment_collected_amount' => ['required', 'numeric', 'min:0', 'max:500000'],
        ]);

        $booking->forceFill([
            'payment_method' => $validated['payment_method'],
            'payment_status' => $validated['payment_status'],
            'payment_collected_amount' => round((float) $validated['payment_collected_amount'], 2),
            'payment_collected_at' => $validated['payment_status'] === 'paid' ? now() : null,
        ])->save();

        $this->activityLog->log('bookings', "Recorded {$validated['payment_method']} payment (₹{$validated['payment_collected_amount']}, {$validated['payment_status']}) for {$booking->booking_number}", $booking, [], null, 'payment_recorded');

        return back()->with('success', 'Booking payment details updated.');
    }
}
