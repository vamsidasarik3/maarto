<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\PasswordResetController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Customer\Auth\EmailVerificationController as CustomerEmailVerificationController;
use App\Http\Controllers\Customer\Auth\GoogleAuthController as CustomerGoogleAuthController;
use App\Http\Controllers\Customer\Auth\LoginController as CustomerLoginController;
use App\Http\Controllers\Customer\Auth\PasswordResetController as CustomerPasswordResetController;
use App\Http\Controllers\Customer\Auth\RegisterController as CustomerRegisterController;
use App\Http\Controllers\Customer\DashboardController as CustomerDashboardController;
use App\Http\Controllers\Customer\ProfileController as CustomerProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

/*
|--------------------------------------------------------------------------
| Customer Guest Authentication Routes (web guard)
|--------------------------------------------------------------------------
*/
Route::middleware('customer.guest')->group(function () {
    Route::get('register', [CustomerRegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('register', [CustomerRegisterController::class, 'register'])
        ->middleware('throttle:6,1')
        ->name('register.submit');

    Route::get('login', [CustomerLoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [CustomerLoginController::class, 'login'])->name('login.submit');

    Route::get('forgot-password', [CustomerPasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('forgot-password', [CustomerPasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [CustomerPasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('reset-password', [CustomerPasswordResetController::class, 'reset'])->name('password.update');

    Route::get('auth/google', [CustomerGoogleAuthController::class, 'redirect'])->name('auth.google');
    Route::get('auth/google/callback', [CustomerGoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

/*
|--------------------------------------------------------------------------
| Customer Authenticated Routes (web guard)
|--------------------------------------------------------------------------
*/
Route::middleware('customer.auth')->group(function () {
    Route::post('logout', [CustomerLoginController::class, 'logout'])->name('logout');

    // Email Verification
    Route::get('email/verify', [CustomerEmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [CustomerEmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('email/verification-notification', [CustomerEmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // Verified Customer Area
    Route::middleware('verified:verification.notice')->group(function () {
        Route::get('dashboard', [CustomerDashboardController::class, 'index'])->name('dashboard');
        Route::get('profile', [CustomerProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [CustomerProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/password', [CustomerProfileController::class, 'updatePassword'])->name('profile.password');
    });
});

/*
|--------------------------------------------------------------------------
| Admin Guest Authentication Routes
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware('admin.guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('login.submit');

    Route::get('forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');

    Route::get('reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

/*
|--------------------------------------------------------------------------
| Protected Admin Routes
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware('admin.auth')->group(function () {
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');

    // Default /admin redirect
    Route::redirect('/', '/admin/dashboard');

    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view,admin')
        ->name('dashboard');

    // Administrator Management (admin_users table)
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])
            ->middleware('permission:admin_users.view,admin')
            ->name('index');
        Route::get('create', [AdminUserController::class, 'create'])
            ->middleware('permission:admin_users.create,admin')
            ->name('create');
        Route::post('/', [AdminUserController::class, 'store'])
            ->middleware('permission:admin_users.create,admin')
            ->name('store');
        Route::get('{user}', [AdminUserController::class, 'show'])
            ->middleware('permission:admin_users.view,admin')
            ->name('show');
        Route::get('{user}/edit', [AdminUserController::class, 'edit'])
            ->middleware('permission:admin_users.edit,admin')
            ->name('edit');
        Route::put('{user}', [AdminUserController::class, 'update'])
            ->middleware('permission:admin_users.edit,admin')
            ->name('update');
        Route::delete('{user}', [AdminUserController::class, 'destroy'])
            ->middleware('permission:admin_users.delete,admin')
            ->name('destroy');
        Route::patch('{user}/status', [AdminUserController::class, 'updateStatus'])
            ->middleware('permission:admin_users.update_status,admin')
            ->name('status');
        Route::post('{user}/reset-password', [AdminUserController::class, 'resetPassword'])
            ->middleware('permission:admin_users.reset_password,admin')
            ->name('reset-password');
        Route::put('{user}/direct-permissions', [AdminUserController::class, 'syncDirectPermissions'])
            ->middleware('role:Super Admin,admin')
            ->name('direct-permissions');
    });

    // Customer Management (users table)
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])
            ->middleware('permission:customers.view,admin')
            ->name('index');
        Route::get('create', [CustomerController::class, 'create'])
            ->middleware('permission:customers.create,admin')
            ->name('create');
        Route::post('/', [CustomerController::class, 'store'])
            ->middleware('permission:customers.create,admin')
            ->name('store');
        Route::get('{customer}', [CustomerController::class, 'show'])
            ->middleware('permission:customers.view,admin')
            ->name('show');
        Route::get('{customer}/edit', [CustomerController::class, 'edit'])
            ->middleware('permission:customers.edit,admin')
            ->name('edit');
        Route::put('{customer}', [CustomerController::class, 'update'])
            ->middleware('permission:customers.edit,admin')
            ->name('update');
        Route::delete('{customer}', [CustomerController::class, 'destroy'])
            ->middleware('permission:customers.delete,admin')
            ->name('destroy');
        Route::patch('{customer}/status', [CustomerController::class, 'updateStatus'])
            ->middleware('permission:customers.update_status,admin')
            ->name('status');
        Route::post('{customer}/reset-password', [CustomerController::class, 'resetPassword'])
            ->middleware('permission:customers.reset_password,admin')
            ->name('reset-password');
    });

    // Roles Management
    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])
            ->middleware('permission:roles.view,admin')
            ->name('index');
        Route::get('create', [RoleController::class, 'create'])
            ->middleware('permission:roles.create,admin')
            ->name('create');
        Route::post('/', [RoleController::class, 'store'])
            ->middleware('permission:roles.create,admin')
            ->name('store');
        Route::get('{role}/edit', [RoleController::class, 'edit'])
            ->middleware('permission:roles.edit,admin')
            ->name('edit');
        Route::put('{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.edit,admin')
            ->name('update');
        Route::delete('{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:roles.delete,admin')
            ->name('destroy');
    });

    // Permissions Management
    Route::prefix('permissions')->name('permissions.')->group(function () {
        Route::get('/', [PermissionController::class, 'index'])
            ->middleware('permission:permissions.view,admin')
            ->name('index');
        Route::get('create', [PermissionController::class, 'create'])
            ->middleware('permission:permissions.create,admin')
            ->name('create');
        Route::post('/', [PermissionController::class, 'store'])
            ->middleware('permission:permissions.create,admin')
            ->name('store');
        Route::get('{permission}/edit', [PermissionController::class, 'edit'])
            ->middleware('permission:permissions.edit,admin')
            ->name('edit');
        Route::put('{permission}', [PermissionController::class, 'update'])
            ->middleware('permission:permissions.edit,admin')
            ->name('update');
        Route::delete('{permission}', [PermissionController::class, 'destroy'])
            ->middleware('permission:permissions.delete,admin')
            ->name('destroy');
    });

    // Activity Logs
    Route::prefix('activity-logs')->name('activity-logs.')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])
            ->middleware('permission:activity_logs.view,admin')
            ->name('index');
        Route::get('export', [ActivityLogController::class, 'export'])
            ->middleware('permission:activity_logs.export,admin')
            ->name('export');
    });

    // Settings
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingController::class, 'index'])
            ->middleware('permission:settings.view,admin')
            ->name('index');
        Route::put('/', [SettingController::class, 'update'])
            ->middleware('permission:settings.edit,admin')
            ->name('update');
    });

    // Admin Profile
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])
            ->middleware('permission:profile.view,admin')
            ->name('edit');
        Route::put('/', [ProfileController::class, 'update'])
            ->middleware('permission:profile.edit,admin')
            ->name('update');
        Route::post('password', [ProfileController::class, 'updatePassword'])
            ->middleware('permission:profile.edit,admin')
            ->name('password');
    });
});
