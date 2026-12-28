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
            'status' => ['required', 'in:' . implode(',', ServiceBooking::STATUSES)],
            'technician_name' => ['nullable', 'string', 'max:120'],
            'technician_phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
        ]);

        $old = (string) $booking->status;
        $newStatus = (string) $validated['status'];

        $techName = trim((string) ($validated['technician_name'] ?? $booking->technician_name ?? ''));
        $techPhone = trim((string) ($validated['technician_phone'] ?? $booking->technician_phone ?? ''));

        // Auto-promote confirmed -> technician_assigned when technician details are supplied for assignment
        if ($newStatus === 'confirmed' && array_key_exists('technician_name', $validated) && $techName !== '' && $old === 'confirmed' && $booking->technician_name !== $techName) {
            $newStatus = 'technician_assigned';
        }

        $allowedNext = ServiceBooking::ALLOWED_TRANSITIONS[$old] ?? [$old];
        if (! in_array($newStatus, $allowedNext, true)) {
            return back()->withErrors([
                'status' => "Invalid booking status transition from '" . str_replace('_', ' ', $old) . "' to '" . str_replace('_', ' ', $newStatus) . "'.",
            ]);
        }

        if ($newStatus === 'technician_assigned' && ($techName === '' || $techPhone === '')) {
            return back()->withErrors([
                'technician_name' => 'Both technician name and phone number are required to mark a booking as technician assigned.',
            ]);
        }

        $updates = ['status' => $newStatus];
        if (array_key_exists('technician_name', $validated) && $validated['technician_name'] !== null) {
            $updates['technician_name'] = $techName;
        }
        if (array_key_exists('technician_phone', $validated) && $validated['technician_phone'] !== null) {
            $updates['technician_phone'] = $techPhone;
        }

        $booking->update($updates);

        $this->activityLog->log(
            module: 'bookings',
            description: "Updated booking {$booking->booking_number} ({$old} -> {$newStatus})",
            subject: $booking,
            properties: [
                'from' => $old,
                'to' => $newStatus,
                'technician_assigned' => $newStatus === 'technician_assigned',
            ],
            event: 'status_updated'
        );

        // Notify customer post-commit through the centralized NotificationDispatcher (no private tech data exposed)
        $techChanged = $newStatus === 'technician_assigned' && ($old !== 'technician_assigned' || $booking->wasChanged('technician_name'));
        if (($old !== $newStatus || $techChanged) && $booking->user_id && $booking->user) {
            $label = ucwords(str_replace('_', ' ', $newStatus));
            $eventType = match ($newStatus) {
                'confirmed' => 'booking_confirmed',
                'technician_assigned' => 'technician_assigned',
                default => 'booking_status_updated',
            };
            $dedupSuffix = $techChanged && $old === 'technician_assigned'
                ? 'tech_upd:' . md5($techName)
                : "status:{$newStatus}";

            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $booking->user,
                $eventType,
                [
                    'booking_number' => $booking->booking_number,
                    'technician_name' => $techName,
                    'status' => $label,
                ],
                $booking,
                route('bookings.show', $booking, false),
                "booking:{$booking->id}:{$dedupSuffix}"
            );
        }

        return back()->with('success', "Booking {$booking->booking_number} updated to " . ucwords(str_replace('_', ' ', $newStatus)) . '.');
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
            'status' => in_array($booking->status, ['confirmed', 'technician_assigned'], true) ? 'in_progress' : $booking->status,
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

        if ($booking->user_id && $booking->user) {
            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $booking->user,
                'booking_extra_parts_proposed',
                [
                    'booking_number' => $booking->booking_number,
                    'part_name' => trim($validated['part_name']),
                    'amount' => number_format((float) $validated['part_amount'], 2),
                ],
                $booking,
                route('bookings.show', $booking, false),
                'booking:' . $booking->id . ':extra:' . md5($validated['part_name'] . ':' . $validated['part_amount'])
            );
        }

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
