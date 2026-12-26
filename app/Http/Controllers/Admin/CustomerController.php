<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Models\User;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class CustomerController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = User::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if (in_array($status, ['active', 'inactive', 'suspended'], true)) {
                $query->where('status', $status);
            }
        }

        if ($provider = $request->input('auth_provider')) {
            if (in_array($provider, ['otp', 'email', 'google'], true)) {
                $query->where('auth_provider', $provider);
            }
        }

        if ($profileStatus = $request->input('profile_status')) {
            if ($profileStatus === 'complete') {
                $query->whereNotNull('onboarding_completed_at')
                    ->whereNotNull('email')
                    ->where('email', 'not like', '%@phone.maarto.local')
                    ->where('name', '!=', 'Maarto Customer');
            } elseif ($profileStatus === 'incomplete') {
                $query->where(function ($sub) {
                    $sub->whereNull('onboarding_completed_at')
                        ->orWhereNull('email')
                        ->orWhere('email', 'like', '%@phone.maarto.local')
                        ->orWhere('name', '=', 'Maarto Customer');
                });
            }
        }

        if ($verified = $request->input('verified')) {
            if ($verified === 'yes') {
                $query->whereNotNull('email_verified_at');
            } elseif ($verified === 'no') {
                $query->whereNull('email_verified_at');
            }
        }

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $allowedSorts = ['id', 'name', 'email', 'status', 'auth_provider', 'last_login_at', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        $perPage = (int) $request->input('per_page', 15);
        $perPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $customers = $query->paginate($perPage)->withQueryString();

        return view('admin.customers.index', compact('customers', 'sortBy', 'sortDir'));
    }

    public function create(): View
    {
        return view('admin.customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $customer = DB::transaction(function () use ($request, $data) {
            $profileImagePath = null;
            if ($request->hasFile('profile_image')) {
                $profileImagePath = $request->file('profile_image')->store('customer-profiles', 'public');
            }

            return User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'profile_image' => $profileImagePath,
                'auth_provider' => 'email',
                'status' => $data['status'],
                // Never auto-verify manually created accounts
                'email_verified_at' => null,
            ]);
        });

        try {
            $customer->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            // Do not fail customer creation if mail transport is unconfigured locally
        }

        $this->activityLog->log(
            module: 'customers',
            description: "Created customer {$customer->name}",
            subject: $customer,
            properties: [
                'email' => $customer->email,
                'status' => $customer->status,
            ],
            event: 'created'
        );

        return redirect()->route('admin.customers.index')
            ->with('success', "Customer {$customer->name} created successfully.");
    }

    public function show(User $customer): View
    {
        $recentActivities = Activity::query()
            ->with('causer')
            ->where('subject_type', User::class)
            ->where('subject_id', $customer->id)
            ->latest()
            ->limit(20)
            ->get();

        return view('admin.customers.show', compact('customer', 'recentActivities'));
    }

    public function edit(User $customer): View
    {
        return view('admin.customers.edit', compact('customer'));
    }

    public function update(UpdateCustomerRequest $request, User $customer): RedirectResponse
    {
        $data = $request->validated();
        $oldStatus = $customer->status;
        $emailChanged = $customer->email !== $data['email'];

        DB::transaction(function () use ($request, $customer, $data, $emailChanged) {
            if ($request->hasFile('profile_image')) {
                if ($customer->profile_image && Storage::disk('public')->exists($customer->profile_image)) {
                    Storage::disk('public')->delete($customer->profile_image);
                }
                $customer->profile_image = $request->file('profile_image')->store('customer-profiles', 'public');
            }

            $customer->name = $data['name'];
            $customer->email = $data['email'];
            $customer->phone = $data['phone'] ?? null;
            $customer->status = $data['status'];

            if ($emailChanged) {
                $customer->email_verified_at = null;
            }

            // Never allow editing google_id or OAuth credentials via ordinary forms
            $customer->save();
        });

        if ($emailChanged) {
            try {
                $customer->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                // Mail transport may not be configured in local env
            }
        }

        $this->activityLog->log(
            module: 'customers',
            description: "Updated customer {$customer->name}",
            subject: $customer,
            properties: [
                'email' => $customer->email,
                'email_changed' => $emailChanged,
                'old_status' => $oldStatus,
                'new_status' => $customer->status,
            ],
            event: 'updated'
        );

        return redirect()->route('admin.customers.index')
            ->with('success', "Customer {$customer->name} updated successfully.");
    }

    public function updateStatus(Request $request, User $customer): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
        ]);

        $oldStatus = $customer->status;
        $newStatus = $validated['status'];

        $customer->update(['status' => $newStatus]);

        $event = match ($newStatus) {
            'active' => 'activated',
            'inactive' => 'deactivated',
            'suspended' => 'suspended',
            default => 'status_updated',
        };

        $this->activityLog->log(
            module: 'customers',
            description: "Changed customer {$customer->name} status from {$oldStatus} to {$newStatus}",
            subject: $customer,
            properties: [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
            ],
            event: $event
        );

        return back()->with('success', "Customer status updated to " . ucfirst($newStatus) . '.');
    }

    public function resetPassword(Request $request, User $customer): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $customer->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        $this->activityLog->log(
            module: 'customers',
            description: "Password reset initiated for customer {$customer->name}",
            subject: $customer,
            properties: ['email' => $customer->email],
            event: 'password_reset'
        );

        return back()->with('success', "Password for {$customer->name} has been updated.");
    }

    public function destroy(User $customer): RedirectResponse
    {
        $name = $customer->name;
        $email = $customer->email;

        // Soft delete preserves historical references for future bookings/transactions
        DB::transaction(function () use ($customer) {
            $customer->delete();
        });

        $this->activityLog->log(
            module: 'customers',
            description: "Deleted customer {$name}",
            subject: $customer,
            properties: ['email' => $email],
            event: 'deleted'
        );

        return redirect()->route('admin.customers.index')
            ->with('success', "Customer {$name} deleted successfully.");
    }
}
