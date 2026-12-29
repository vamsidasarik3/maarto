<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AddressController as AdminAddressController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\BannerController as AdminBannerController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\BrandController as AdminBrandController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\PasswordResetController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventBannerController as AdminEventBannerController;
use App\Http\Controllers\Admin\EventCategoryController as AdminEventCategoryController;
use App\Http\Controllers\Admin\EventPerformerController as AdminEventPerformerController;
use App\Http\Controllers\Admin\EventRequestController as AdminEventRequestController;
use App\Http\Controllers\Admin\HeroMediaController as AdminHeroMediaController;
use App\Http\Controllers\Admin\HomepageSectionController as AdminHomepageSectionController;
use App\Http\Controllers\Admin\IntegrationController as AdminIntegrationController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\SupportController as AdminSupportController;
use App\Http\Controllers\Admin\InventoryController as AdminInventoryController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProjectProgressController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\WalletTransactionController as AdminWalletTransactionController;
use App\Http\Controllers\Customer\AddressController as CustomerAddressController;
use App\Http\Controllers\Customer\Auth\EmailVerificationController as CustomerEmailVerificationController;
use App\Http\Controllers\Customer\Auth\LoginController as CustomerLoginController;
use App\Http\Controllers\Customer\Auth\OtpAuthController as CustomerOtpAuthController;
use App\Http\Controllers\Customer\Auth\RegisterController as CustomerRegisterController;
use App\Http\Controllers\Customer\DashboardController as CustomerDashboardController;
use App\Http\Controllers\Customer\EventController as CustomerEventController;
use App\Http\Controllers\Customer\FavouriteController as CustomerFavouriteController;
use App\Http\Controllers\Customer\NotificationController as CustomerNotificationController;
use App\Http\Controllers\Customer\OnboardingController as CustomerOnboardingController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Customer\PaymentHistoryController as CustomerPaymentHistoryController;
use App\Http\Controllers\Customer\ProfileController as CustomerProfileController;
use App\Http\Controllers\Admin\ReferralController as AdminReferralController;
use App\Http\Controllers\Customer\ReferralController as CustomerReferralController;
use App\Http\Controllers\Customer\SettingsController as CustomerSettingsController;
use App\Http\Controllers\Customer\SupportController as CustomerSupportController;
use App\Http\Controllers\Customer\WalletController as CustomerWalletController;
use App\Http\Controllers\Public\BookingController as PublicBookingController;
use App\Http\Controllers\Public\CartController as PublicCartController;
use App\Http\Controllers\Public\CatalogController;
use App\Http\Controllers\Public\CheckoutController as PublicCheckoutController;
use App\Http\Controllers\Public\EventsController as PublicEventsController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\IntegrationApiController;
use App\Http\Controllers\Public\IntegrationWebhookController;
use App\Http\Controllers\Public\PaymentController as PublicPaymentController;
use App\Http\Controllers\Public\PolicyController;
use App\Http\Controllers\Public\RazorpayWebhookController;
use App\Http\Controllers\Public\ReviewController as PublicReviewController;
use App\Http\Controllers\Public\SearchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('browse', [CatalogController::class, 'browse'])->name('browse');
Route::get('categories/{slug}', [CatalogController::class, 'category'])->name('categories.show');
Route::get('services/{slug}', [CatalogController::class, 'service'])->name('services.show');
Route::get('products/{slug}', [CatalogController::class, 'product'])->name('products.show');
Route::get('search', [SearchController::class, 'index'])->name('search');
Route::get('api/search/autocomplete', [SearchController::class, 'autocomplete'])
    ->middleware('throttle:60,1')
    ->name('search.autocomplete');

// Shopping Cart (separate from service bookings)
Route::get('cart', [PublicCartController::class, 'index'])->name('cart.index');
Route::post('cart/add', [PublicCartController::class, 'add'])->name('cart.add');
Route::patch('cart/{item}', [PublicCartController::class, 'update'])->name('cart.update');
Route::delete('cart/{item}', [PublicCartController::class, 'remove'])->name('cart.remove');
Route::delete('cart', [PublicCartController::class, 'clear'])->name('cart.clear');
Route::post('cart/coupon', [PublicCartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('cart/coupon', [PublicCartController::class, 'removeCoupon'])->name('cart.coupon.remove');

// Public Events Landing, Categories & Enquiry Submission
Route::get('events', [PublicEventsController::class, 'index'])->name('events.landing');
Route::post('events/request', [PublicEventsController::class, 'storeRequest'])->name('events.request.store');
Route::get('events/confirmation/{requestNumber}', [PublicEventsController::class, 'confirmation'])
    ->middleware('throttle:30,1')
    ->name('events.confirmation');
Route::get('events/{slug}', [PublicEventsController::class, 'category'])->name('events.category');

// Public Policy Pages
Route::get('privacy-policy', [PolicyController::class, 'privacy'])->name('policies.privacy');
Route::get('terms', [PolicyController::class, 'terms'])->name('policies.terms');
Route::get('refund-policy', [PolicyController::class, 'refund'])->name('policies.refund');

// Razorpay Webhook (CSRF excluded in bootstrap/app.php)
Route::post('webhooks/razorpay', [RazorpayWebhookController::class, 'handle'])->name('webhooks.razorpay');

// Third-Party Integration Webhooks & Callbacks (CSRF excluded in bootstrap/app.php)
Route::get('webhooks/whatsapp', [IntegrationWebhookController::class, 'verifyWhatsApp'])->name('webhooks.whatsapp.verify');
Route::post('webhooks/whatsapp', [IntegrationWebhookController::class, 'handleWhatsApp'])->name('webhooks.whatsapp.handle');
Route::post('webhooks/delivery-updates', [IntegrationWebhookController::class, 'handleShiprocket'])->name('webhooks.shiprocket');
Route::match(['get', 'post'], 'digilocker/done', [IntegrationWebhookController::class, 'handleDigiLockerCallback'])
    ->middleware('throttle:15,1')
    ->name('surepass.digilocker.callback');

// Throttled Google Maps / Places server proxy & signed private file download
Route::get('api/maps/geocode', [IntegrationApiController::class, 'geocode'])->middleware('throttle:30,1')->name('api.maps.geocode');
Route::get('api/maps/autocomplete', [IntegrationApiController::class, 'placesAutocomplete'])->middleware('throttle:30,1')->name('api.maps.autocomplete');
Route::get('files/private/{path}', [IntegrationApiController::class, 'downloadPrivateFile'])->name('files.private.download');

/*
|--------------------------------------------------------------------------
| Customer Guest Authentication Routes (web guard)
|--------------------------------------------------------------------------
*/
Route::middleware('customer.guest')->group(function () {
    // Unified Mobile + OTP customer authentication (legacy /register redirects cleanly to /login)
    Route::get('register', [CustomerRegisterController::class, 'showRegistrationForm'])->name('register');

    Route::get('login', [CustomerLoginController::class, 'showLoginForm'])->name('login');

    Route::get('login/otp', [CustomerOtpAuthController::class, 'showForm'])->name('login.otp');
    Route::post('login/otp/send', [CustomerOtpAuthController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('login.otp.send');
    Route::post('login/otp/verify', [CustomerOtpAuthController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('login.otp.verify');
    Route::post('login/otp/resend', [CustomerOtpAuthController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('login.otp.resend');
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
    Route::middleware('customer.verified')->group(function () {
        Route::get('onboarding', [CustomerOnboardingController::class, 'show'])->name('onboarding.show');
        Route::post('onboarding', [CustomerOnboardingController::class, 'store'])->name('onboarding.store');

        Route::get('dashboard', [CustomerDashboardController::class, 'index'])->name('dashboard');
        Route::get('profile', [CustomerProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [CustomerProfileController::class, 'update'])->name('profile.update');

        Route::get('addresses', [CustomerAddressController::class, 'index'])->name('addresses.index');
        Route::post('addresses', [CustomerAddressController::class, 'store'])->name('addresses.store');
        Route::put('addresses/{address}', [CustomerAddressController::class, 'update'])->name('addresses.update');
        Route::patch('addresses/{address}/default', [CustomerAddressController::class, 'setDefault'])->name('addresses.default');
        Route::delete('addresses/{address}', [CustomerAddressController::class, 'destroy'])->name('addresses.destroy');

        // Service Bookings, Orders, Events, Wallet, Referrals, Favourites, Notifications, Support & Settings
        Route::post('services/{slug}/book', [PublicBookingController::class, 'store'])->name('bookings.store');
        Route::get('my-bookings', [PublicBookingController::class, 'index'])->name('bookings.index');
        Route::get('my-bookings/{booking}', [PublicBookingController::class, 'show'])->name('bookings.show');
        Route::post('my-bookings/{booking}/extra-parts/respond', [PublicBookingController::class, 'respondExtraParts'])->name('bookings.extra-parts.respond');
        Route::post('my-bookings/{booking}/cancel', [PublicBookingController::class, 'cancel'])->name('bookings.cancel');

        Route::get('my-orders', [CustomerOrderController::class, 'index'])->name('orders.index');
        Route::get('my-orders/{order}', [CustomerOrderController::class, 'show'])->name('orders.show');
        Route::get('my-orders/{order}/invoice', [CustomerOrderController::class, 'invoice'])->name('orders.invoice');
        Route::post('my-orders/{order}/cancel', [CustomerOrderController::class, 'cancel'])->name('orders.cancel');

        Route::get('checkout', [PublicCheckoutController::class, 'index'])->name('checkout.index');
        Route::post('checkout/preferences', [PublicCheckoutController::class, 'updatePreferences'])->name('checkout.preferences');
        Route::post('checkout', [PublicCheckoutController::class, 'store'])->name('checkout.store');
        Route::post('cart/checkout', [PublicCartController::class, 'checkout'])->name('cart.checkout');

        Route::get('payments/razorpay/{order}', [PublicPaymentController::class, 'showRazorpayCheckout'])->name('payments.razorpay.pay');
        Route::post('payments/razorpay/{order}/verify', [PublicPaymentController::class, 'verifyRazorpayCallback'])->name('payments.razorpay.verify');
        Route::post('payments/razorpay/{order}/fail', [PublicPaymentController::class, 'failRazorpayAttempt'])->name('payments.razorpay.fail');
        Route::post('payments/razorpay/{order}/reconcile', [PublicPaymentController::class, 'reconcile'])->name('payments.razorpay.reconcile');
        Route::get('my-payments', [CustomerPaymentHistoryController::class, 'index'])->name('payments.history');

        Route::get('my-events', [CustomerEventController::class, 'index'])->name('events.index');

        Route::get('my-wallet', [CustomerWalletController::class, 'index'])->name('wallet.index');
        Route::get('my-referrals', [CustomerReferralController::class, 'index'])->name('referrals.index');
        Route::get('account/referrals', [CustomerReferralController::class, 'index'])->name('account.referrals');

        Route::get('my-favourites', [CustomerFavouriteController::class, 'index'])->name('favourites.index');
        Route::post('favourites/toggle', [CustomerFavouriteController::class, 'toggle'])->name('favourites.toggle');
        Route::delete('favourites/{favourite}', [CustomerFavouriteController::class, 'destroy'])->name('favourites.destroy');

        Route::get('notifications', [CustomerNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('notifications/{id}/read', [CustomerNotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('notifications/read-all', [CustomerNotificationController::class, 'markAllRead'])->name('notifications.readAll');

        Route::get('support', [CustomerSupportController::class, 'index'])->name('support.index');
        Route::post('support', [CustomerSupportController::class, 'store'])->name('support.store');
        Route::get('support/{ticket}', [CustomerSupportController::class, 'show'])->name('support.show');
        Route::post('support/{ticket}/reply', [CustomerSupportController::class, 'reply'])->name('support.reply');

        Route::get('account-settings', [CustomerSettingsController::class, 'index'])->name('account.settings');
        Route::patch('account-settings/preferences', [CustomerSettingsController::class, 'updatePreferences'])->name('account.preferences');

        // FCM Device Token Registration (Customer & Technician)
        Route::post('api/devices/fcm-token', [IntegrationApiController::class, 'registerFcmToken'])->name('api.devices.fcm.store');
        Route::delete('api/devices/fcm-token', [IntegrationApiController::class, 'removeFcmToken'])->name('api.devices.fcm.destroy');

        Route::post('reviews', [PublicReviewController::class, 'store'])->name('reviews.store');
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

    // Project Progress Audit Dashboard
    Route::get('project-progress', [ProjectProgressController::class, 'index'])
        ->middleware('permission:dashboard.view,admin')
        ->name('project-progress.index');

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

    // Third-Party API Integrations
    Route::prefix('integrations')->name('integrations.')->group(function () {
        Route::get('/', [AdminIntegrationController::class, 'index'])
            ->middleware('permission:settings.view,admin')
            ->name('index');
        Route::patch('{integration}/toggle', [AdminIntegrationController::class, 'toggle'])
            ->middleware('permission:settings.edit,admin')
            ->name('toggle');
    });

    // Notification Logs & Templates
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [AdminNotificationController::class, 'index'])
            ->middleware('permission:settings.view,admin')
            ->name('index');
        Route::post('{notificationLog}/retry', [AdminNotificationController::class, 'retry'])
            ->middleware('permission:settings.edit,admin')
            ->name('retry');
        Route::get('templates', [AdminNotificationController::class, 'templates'])
            ->middleware('permission:settings.view,admin')
            ->name('templates');
        Route::patch('templates/{template}', [AdminNotificationController::class, 'updateTemplate'])
            ->middleware('permission:settings.edit,admin')
            ->name('templates.update');
    });

    // Support Tickets Management
    Route::prefix('support')->name('support.')->group(function () {
        Route::get('/', [AdminSupportController::class, 'index'])
            ->middleware('permission:customers.view,admin')
            ->name('index');
        Route::get('{ticket}', [AdminSupportController::class, 'show'])
            ->middleware('permission:customers.view,admin')
            ->name('show');
        Route::post('{ticket}/reply', [AdminSupportController::class, 'reply'])
            ->middleware('permission:customers.edit,admin')
            ->name('reply');
        Route::patch('{ticket}/status', [AdminSupportController::class, 'updateStatus'])
            ->middleware('permission:customers.edit,admin')
            ->name('status');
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

    // Catalog & Content Management
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [AdminCategoryController::class, 'index'])->middleware('permission:categories.view,admin')->name('index');
        Route::get('create', [AdminCategoryController::class, 'create'])->middleware('permission:categories.create,admin')->name('create');
        Route::post('/', [AdminCategoryController::class, 'store'])->middleware('permission:categories.create,admin')->name('store');
        Route::get('{category}/edit', [AdminCategoryController::class, 'edit'])->middleware('permission:categories.edit,admin')->name('edit');
        Route::put('{category}', [AdminCategoryController::class, 'update'])->middleware('permission:categories.edit,admin')->name('update');
        Route::delete('{category}', [AdminCategoryController::class, 'destroy'])->middleware('permission:categories.delete,admin')->name('destroy');
    });

    Route::prefix('services')->name('services.')->group(function () {
        Route::get('/', [AdminServiceController::class, 'index'])->middleware('permission:services.view,admin')->name('index');
        Route::get('create', [AdminServiceController::class, 'create'])->middleware('permission:services.create,admin')->name('create');
        Route::post('/', [AdminServiceController::class, 'store'])->middleware('permission:services.create,admin')->name('store');
        Route::get('{service}/edit', [AdminServiceController::class, 'edit'])->middleware('permission:services.edit,admin')->name('edit');
        Route::put('{service}', [AdminServiceController::class, 'update'])->middleware('permission:services.edit,admin')->name('update');
        Route::delete('{service}', [AdminServiceController::class, 'destroy'])->middleware('permission:services.delete,admin')->name('destroy');
    });

    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [AdminProductController::class, 'index'])->middleware('permission:products.view,admin')->name('index');
        Route::get('create', [AdminProductController::class, 'create'])->middleware('permission:products.create,admin')->name('create');
        Route::post('/', [AdminProductController::class, 'store'])->middleware('permission:products.create,admin')->name('store');
        Route::get('{product}/edit', [AdminProductController::class, 'edit'])->middleware('permission:products.edit,admin')->name('edit');
        Route::put('{product}', [AdminProductController::class, 'update'])->middleware('permission:products.edit,admin')->name('update');
        Route::delete('{product}', [AdminProductController::class, 'destroy'])->middleware('permission:products.delete,admin')->name('destroy');
    });

    Route::prefix('banners')->name('banners.')->group(function () {
        Route::get('/', [AdminBannerController::class, 'index'])->middleware('permission:banners.view,admin')->name('index');
        Route::get('create', [AdminBannerController::class, 'create'])->middleware('permission:banners.create,admin')->name('create');
        Route::post('/', [AdminBannerController::class, 'store'])->middleware('permission:banners.create,admin')->name('store');
        Route::get('{banner}/edit', [AdminBannerController::class, 'edit'])->middleware('permission:banners.edit,admin')->name('edit');
        Route::put('{banner}', [AdminBannerController::class, 'update'])->middleware('permission:banners.edit,admin')->name('update');
        Route::delete('{banner}', [AdminBannerController::class, 'destroy'])->middleware('permission:banners.delete,admin')->name('destroy');
    });

    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/', [AdminReviewController::class, 'index'])->middleware('permission:reviews.view,admin')->name('index');
        Route::patch('{review}/toggle', [AdminReviewController::class, 'toggleApproval'])->middleware('permission:reviews.moderate,admin')->name('toggle');
        Route::patch('{review}/moderate', [AdminReviewController::class, 'moderate'])->middleware('permission:reviews.moderate,admin')->name('moderate');
        Route::delete('{review}', [AdminReviewController::class, 'destroy'])->middleware('permission:reviews.moderate,admin')->name('destroy');
    });

    // Brands
    Route::prefix('brands')->name('brands.')->group(function () {
        Route::get('/', [AdminBrandController::class, 'index'])->middleware('permission:brands.view,admin')->name('index');
        Route::get('create', [AdminBrandController::class, 'create'])->middleware('permission:brands.create,admin')->name('create');
        Route::post('/', [AdminBrandController::class, 'store'])->middleware('permission:brands.create,admin')->name('store');
        Route::get('{brand}/edit', [AdminBrandController::class, 'edit'])->middleware('permission:brands.edit,admin')->name('edit');
        Route::put('{brand}', [AdminBrandController::class, 'update'])->middleware('permission:brands.edit,admin')->name('update');
        Route::delete('{brand}', [AdminBrandController::class, 'destroy'])->middleware('permission:brands.delete,admin')->name('destroy');
    });

    // Inventory
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/', [AdminInventoryController::class, 'index'])->middleware('permission:inventory.view,admin')->name('index');
        Route::post('{product}/adjust', [AdminInventoryController::class, 'adjust'])->middleware('permission:inventory.adjust,admin')->name('adjust');
    });

    // Homepage Hero Media Management
    Route::prefix('hero-media')->name('hero-media.')->group(function () {
        Route::get('/', [AdminHeroMediaController::class, 'index'])->middleware('permission:homepage_sections.view,admin')->name('index');
        Route::post('videos', [AdminHeroMediaController::class, 'storeVideo'])->middleware('permission:homepage_sections.create,admin')->name('videos.store');
        Route::put('videos/{heroMedia}', [AdminHeroMediaController::class, 'updateVideo'])->middleware('permission:homepage_sections.edit,admin')->name('videos.update');
        Route::post('images', [AdminHeroMediaController::class, 'storeImages'])->middleware('permission:homepage_sections.create,admin')->name('images.store');
        Route::put('images/{heroMedia}', [AdminHeroMediaController::class, 'updateImage'])->middleware('permission:homepage_sections.edit,admin')->name('images.update');
        Route::patch('{heroMedia}/toggle', [AdminHeroMediaController::class, 'toggle'])->middleware('permission:homepage_sections.edit,admin')->name('toggle');
        Route::delete('{heroMedia}', [AdminHeroMediaController::class, 'destroy'])->middleware('permission:homepage_sections.delete,admin')->name('destroy');
        Route::put('settings', [AdminHeroMediaController::class, 'updateSettings'])->middleware('permission:homepage_sections.edit,admin')->name('settings.update');
    });

    // Homepage Sections
    Route::prefix('homepage-sections')->name('homepage-sections.')->group(function () {
        Route::get('/', [AdminHomepageSectionController::class, 'index'])->middleware('permission:homepage_sections.view,admin')->name('index');
        Route::post('/', [AdminHomepageSectionController::class, 'store'])->middleware('permission:homepage_sections.create,admin')->name('store');
        Route::put('{section}', [AdminHomepageSectionController::class, 'update'])->middleware('permission:homepage_sections.edit,admin')->name('update');
        Route::delete('{section}', [AdminHomepageSectionController::class, 'destroy'])->middleware('permission:homepage_sections.delete,admin')->name('destroy');
    });

    // Service Bookings
    Route::prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [AdminBookingController::class, 'index'])->middleware('permission:bookings.view,admin')->name('index');
        Route::get('{booking}', [AdminBookingController::class, 'show'])->middleware('permission:bookings.view,admin')->name('show');
        Route::patch('{booking}/status', [AdminBookingController::class, 'updateStatus'])->middleware('permission:bookings.update_status,admin')->name('status');
        Route::post('{booking}/verify-pin', [AdminBookingController::class, 'verifyPin'])->middleware('permission:bookings.update_status,admin')->name('verify-pin');
        Route::post('{booking}/extra-parts', [AdminBookingController::class, 'proposeExtraParts'])->middleware('permission:bookings.update_status,admin')->name('extra-parts');
        Route::post('{booking}/record-payment', [AdminBookingController::class, 'recordPayment'])->middleware('permission:bookings.update_status,admin')->name('record-payment');
    });

    // Customer Addresses (Audit View)
    Route::prefix('addresses')->name('addresses.')->group(function () {
        Route::get('/', [AdminAddressController::class, 'index'])->middleware('permission:addresses.view,admin')->name('index');
        Route::get('{address}', [AdminAddressController::class, 'show'])->middleware('permission:addresses.view,admin')->name('show');
    });

    // Orders, Coupons & Wallet Audit
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [AdminOrderController::class, 'index'])->middleware('permission:orders.view,admin')->name('index');
        Route::get('{order}', [AdminOrderController::class, 'show'])->middleware('permission:orders.view,admin')->name('show');
        Route::put('{order}/status', [AdminOrderController::class, 'updateStatus'])->middleware('permission:orders.update_status,admin')->name('status');
        Route::post('{order}/sync-shiprocket', [AdminOrderController::class, 'syncShiprocket'])->middleware('permission:orders.update_status,admin')->name('sync-shiprocket');
    });

    Route::prefix('coupons')->name('coupons.')->group(function () {
        Route::get('/', [AdminCouponController::class, 'index'])->middleware('permission:coupons.view,admin')->name('index');
        Route::get('{coupon}/usages', [AdminCouponController::class, 'usages'])->middleware('permission:coupons.view,admin')->name('usages');
        Route::get('create', [AdminCouponController::class, 'create'])->middleware('permission:coupons.manage,admin')->name('create');
        Route::post('/', [AdminCouponController::class, 'store'])->middleware('permission:coupons.manage,admin')->name('store');
        Route::get('{coupon}/edit', [AdminCouponController::class, 'edit'])->middleware('permission:coupons.manage,admin')->name('edit');
        Route::put('{coupon}', [AdminCouponController::class, 'update'])->middleware('permission:coupons.manage,admin')->name('update');
        Route::delete('{coupon}', [AdminCouponController::class, 'destroy'])->middleware('permission:coupons.manage,admin')->name('destroy');
    });

    Route::get('wallet-transactions', [AdminWalletTransactionController::class, 'index'])
        ->middleware('permission:wallet.view,admin')
        ->name('wallet.index');

    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/', [AdminPaymentController::class, 'index'])->middleware('permission:payments.view,admin')->name('index');
        Route::get('{payment}', [AdminPaymentController::class, 'show'])->middleware('permission:payments.view,admin')->name('show');
        Route::post('{payment}/reconcile', [AdminPaymentController::class, 'reconcile'])->middleware('permission:payments.reconcile,admin')->name('reconcile');
        Route::post('{payment}/refund', [AdminPaymentController::class, 'refund'])->middleware('permission:payments.refund,admin')->name('refund');
        Route::post('{payment}/restore-wallet', [AdminPaymentController::class, 'restoreWallet'])->middleware('permission:payments.refund,admin')->name('restore-wallet');
    });

    // Events Management
    Route::prefix('events')->name('events.')->group(function () {
        Route::prefix('categories')->name('categories.')->group(function () {
            Route::get('/', [AdminEventCategoryController::class, 'index'])->middleware('permission:events.view,admin')->name('index');
            Route::get('create', [AdminEventCategoryController::class, 'create'])->middleware('permission:events.manage,admin')->name('create');
            Route::post('/', [AdminEventCategoryController::class, 'store'])->middleware('permission:events.manage,admin')->name('store');
            Route::get('{category}/edit', [AdminEventCategoryController::class, 'edit'])->middleware('permission:events.manage,admin')->name('edit');
            Route::put('{category}', [AdminEventCategoryController::class, 'update'])->middleware('permission:events.manage,admin')->name('update');
            Route::delete('{category}', [AdminEventCategoryController::class, 'destroy'])->middleware('permission:events.manage,admin')->name('destroy');
        });

        Route::prefix('banners')->name('banners.')->group(function () {
            Route::get('/', [AdminEventBannerController::class, 'index'])->middleware('permission:events.view,admin')->name('index');
            Route::get('create', [AdminEventBannerController::class, 'create'])->middleware('permission:events.manage,admin')->name('create');
            Route::post('/', [AdminEventBannerController::class, 'store'])->middleware('permission:events.manage,admin')->name('store');
            Route::get('{banner}/edit', [AdminEventBannerController::class, 'edit'])->middleware('permission:events.manage,admin')->name('edit');
            Route::put('{banner}', [AdminEventBannerController::class, 'update'])->middleware('permission:events.manage,admin')->name('update');
            Route::delete('{banner}', [AdminEventBannerController::class, 'destroy'])->middleware('permission:events.manage,admin')->name('destroy');
        });

        Route::prefix('performers')->name('performers.')->group(function () {
            Route::get('/', [AdminEventPerformerController::class, 'index'])->middleware('permission:events.view,admin')->name('index');
            Route::get('create', [AdminEventPerformerController::class, 'create'])->middleware('permission:events.manage,admin')->name('create');
            Route::post('/', [AdminEventPerformerController::class, 'store'])->middleware('permission:events.manage,admin')->name('store');
            Route::get('{performer}/edit', [AdminEventPerformerController::class, 'edit'])->middleware('permission:events.manage,admin')->name('edit');
            Route::put('{performer}', [AdminEventPerformerController::class, 'update'])->middleware('permission:events.manage,admin')->name('update');
            Route::delete('{performer}', [AdminEventPerformerController::class, 'destroy'])->middleware('permission:events.manage,admin')->name('destroy');
        });

        Route::prefix('requests')->name('requests.')->group(function () {
            Route::get('/', [AdminEventRequestController::class, 'index'])->middleware('permission:events.view,admin')->name('index');
            Route::get('{eventRequest}', [AdminEventRequestController::class, 'show'])->middleware('permission:events.view,admin')->name('show');
            Route::put('{eventRequest}', [AdminEventRequestController::class, 'update'])->middleware('permission:events.manage,admin')->name('update');
        });
    });

    // Referral Programme Management
    Route::prefix('referrals')->name('referrals.')->group(function () {
        Route::get('/', [AdminReferralController::class, 'index'])->middleware('permission:wallet.view,admin')->name('index');
        Route::get('members', [AdminReferralController::class, 'members'])->middleware('permission:wallet.view,admin')->name('members');
        Route::get('members/{user}/tree', [AdminReferralController::class, 'memberTree'])->middleware('permission:wallet.view,admin')->name('members.tree');
        Route::get('commissions', [AdminReferralController::class, 'commissions'])->middleware('permission:wallet.view,admin')->name('commissions');
        Route::post('commissions/{commission}/reverse', [AdminReferralController::class, 'reverseCommission'])->middleware('permission:settings.edit,admin')->name('commissions.reverse');
        Route::get('settings', [AdminReferralController::class, 'settings'])->middleware('permission:settings.view,admin')->name('settings');
        Route::put('settings', [AdminReferralController::class, 'updateSettings'])->middleware('permission:settings.edit,admin')->name('settings.update');
    });
});

require __DIR__ . '/voice_assistant.php';
