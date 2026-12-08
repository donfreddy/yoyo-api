<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\CityController;
use App\Http\Controllers\Admin\Cms\BannerController;
use App\Http\Controllers\Admin\Cms\CancellationReasonController;
use App\Http\Controllers\Admin\Cms\FaqController;
use App\Http\Controllers\Admin\Cms\PageController;
use App\Http\Controllers\Admin\Cms\QuickMessageController;
use App\Http\Controllers\Admin\CountryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DocumentReviewController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\FarePlanController;
use App\Http\Controllers\Admin\FirebaseConfigController;
use App\Http\Controllers\Admin\IncentiveController;
use App\Http\Controllers\Admin\LanguageController;
use App\Http\Controllers\Admin\LiveMapController;
use App\Http\Controllers\Admin\LostItemController;
use App\Http\Controllers\Admin\NoShowController;
use App\Http\Controllers\Admin\PaymentConfigController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\PromoCodeController;
use App\Http\Controllers\Admin\PushCampaignController;
use App\Http\Controllers\Admin\ReferralController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RideBookingController;
use App\Http\Controllers\Admin\RideController;
use App\Http\Controllers\Admin\RideDispatchController;
use App\Http\Controllers\Admin\RiderController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SosAlertController;
use App\Http\Controllers\Admin\SupportTicketController;
use App\Http\Controllers\Admin\SurgeSettingController;
use App\Http\Controllers\Admin\VehicleReviewController;
use App\Http\Controllers\Admin\VehicleTypeController;
use App\Http\Controllers\Admin\WalletAdjustmentController;
use App\Http\Controllers\Admin\WalletTransactionController;
use App\Http\Controllers\Admin\WithdrawalController;
use App\Http\Controllers\Admin\ZoneController;
use App\Http\Controllers\Admin\ZoneFareController;
use App\Models\AdminRole;
use App\Support\SettingsCatalog;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Each page is guarded by a "{module}.{action}" permission slug; Super Admins pass every check.
| AdminMenu hides links the admin cannot open or whose route does not exist yet.
|--------------------------------------------------------------------------
*/

Route::middleware('guest:admin')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
});

Route::middleware(['auth:admin', 'admin.active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // Open to every admin: a role without the dashboard is sent to its first page instead (DashboardController).
    Route::get('/', DashboardController::class)->name('dashboard');

    // Own account
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Riders
    Route::prefix('riders')->name('riders.')->controller(RiderController::class)->group(function () {
        Route::get('/', 'index')->can('riders.view')->name('index');
        Route::get('{rider}', 'show')->can('riders.view')->name('show');
        Route::get('{rider}/edit', 'edit')->can('riders.edit')->name('edit');
        Route::put('{rider}', 'update')->can('riders.edit')->name('update');
        Route::put('{rider}/status', 'updateStatus')->can('riders.suspend')->name('status');
        Route::delete('{rider}', 'destroy')->can('riders.delete')->name('destroy');
    });

    // Drivers
    Route::prefix('drivers')->name('drivers.')->controller(DriverController::class)->group(function () {
        Route::get('/', 'index')->can('drivers.view')->name('index');
        Route::get('{driver}', 'show')->can('drivers.view')->name('show');
        Route::get('{driver}/edit', 'edit')->can('drivers.edit')->name('edit');
        Route::put('{driver}', 'update')->can('drivers.edit')->name('update');
        Route::post('{driver}/approve', 'approve')->can('drivers.approve')->name('approve');
        Route::post('{driver}/reject', 'reject')->can('drivers.approve')->name('reject');
        Route::put('{driver}/status', 'updateStatus')->can('drivers.suspend')->name('status');
        Route::delete('{driver}', 'destroy')->can('drivers.delete')->name('destroy');
    });

    Route::get('live-map', [LiveMapController::class, 'index'])->can('rides.view')->name('live-map');
    Route::get('live-map/data', [LiveMapController::class, 'data'])->can('rides.view')->name('live-map.data');

    Route::get('dispatch-settings', [SettingController::class, 'edit'])->defaults('section', 'dispatch')->can('dispatch.view')->name('dispatch-settings.edit');
    Route::put('dispatch-settings', [SettingController::class, 'update'])->defaults('section', 'dispatch')->can('dispatch.manage')->name('dispatch-settings.update');

    Route::get('rides', [RideController::class, 'index'])->can('rides.view')->name('rides.index');
    // Phone bookings and manual dispatch (declared before rides/{ride} so "create" is not read as a ride)
    Route::get('rides/create', [RideBookingController::class, 'create'])->can('rides.create')->name('rides.create');
    Route::post('rides', [RideBookingController::class, 'store'])->can('rides.create')->name('rides.store');
    Route::post('rides/{ride}/offers', [RideDispatchController::class, 'store'])->can('rides.dispatch')->name('rides.offer');
    Route::get('rides/{ride}', [RideController::class, 'show'])->can('rides.view')->name('rides.show');
    Route::post('rides/{ride}/cancel', [RideController::class, 'cancel'])->can('rides.cancel')->name('rides.cancel');

    // No-shows reported by drivers and riders, reviewed by admins
    Route::get('no-shows', [NoShowController::class, 'index'])->can('no_shows.view')->name('no-shows.index');
    Route::post('no-shows/{report}/review', [NoShowController::class, 'review'])->can('no_shows.review')->name('no-shows.review');

    // KYC: document review queue + per-document decisions
    Route::get('documents', [DocumentReviewController::class, 'index'])->can('documents.view')->name('documents.index');
    Route::post('documents/{document}/approve', [DocumentReviewController::class, 'approve'])->can('documents.approve')->name('documents.approve');
    Route::post('documents/{document}/reject', [DocumentReviewController::class, 'reject'])->can('documents.approve')->name('documents.reject');

    // Pricing: vehicle types, fare plans (+ live simulator), surge rules
    Route::prefix('vehicle-types')->name('vehicle-types.')->controller(VehicleTypeController::class)->group(function () {
        Route::get('/', 'index')->can('vehicle_types.view')->name('index');
        Route::get('create', 'create')->can('vehicle_types.create')->name('create');
        Route::post('/', 'store')->can('vehicle_types.create')->name('store');
        Route::get('{vehicleType}/edit', 'edit')->can('vehicle_types.edit')->name('edit');
        Route::put('{vehicleType}', 'update')->can('vehicle_types.edit')->name('update');
        Route::delete('{vehicleType}', 'destroy')->can('vehicle_types.delete')->name('destroy');
    });

    Route::prefix('fare-plans')->name('fare-plans.')->controller(FarePlanController::class)->group(function () {
        Route::get('/', 'index')->can('pricing.view')->name('index');
        Route::get('create', 'create')->can('pricing.edit')->name('create');
        Route::post('/', 'store')->can('pricing.edit')->name('store');
        Route::get('{farePlan}/edit', 'edit')->can('pricing.view')->name('edit');
        Route::put('{farePlan}', 'update')->can('pricing.edit')->name('update');
        Route::delete('{farePlan}', 'destroy')->can('pricing.edit')->name('destroy');
        Route::post('{farePlan}/simulate', 'simulate')->can('pricing.view')->name('simulate');
    });

    Route::prefix('zone-fares')->name('zone-fares.')->controller(ZoneFareController::class)->group(function () {
        Route::get('/', 'index')->can('pricing.view')->name('index');
        Route::get('create', 'create')->can('pricing.edit')->name('create');
        Route::post('/', 'store')->can('pricing.edit')->name('store');
        Route::get('{zoneFare}/edit', 'edit')->can('pricing.edit')->name('edit');
        Route::put('{zoneFare}', 'update')->can('pricing.edit')->name('update');
        Route::delete('{zoneFare}', 'destroy')->can('pricing.edit')->name('destroy');
    });

    Route::prefix('surge')->name('surge.')->controller(SurgeSettingController::class)->group(function () {
        Route::get('/', 'index')->can('surge.view')->name('index');
        Route::get('create', 'create')->can('surge.create')->name('create');
        Route::post('/', 'store')->can('surge.create')->name('store');
        Route::get('{surgeSetting}/edit', 'edit')->can('surge.edit')->name('edit');
        Route::put('{surgeSetting}', 'update')->can('surge.edit')->name('update');
        Route::delete('{surgeSetting}', 'destroy')->can('surge.delete')->name('destroy');
    });

    // Areas: zones drawn on a map, and the cities and countries they belong to
    Route::prefix('zones')->name('zones.')->controller(ZoneController::class)->group(function () {
        Route::get('/', 'index')->can('zones.view')->name('index');
        Route::get('create', 'create')->can('zones.create')->name('create');
        Route::post('/', 'store')->can('zones.create')->name('store');
        Route::get('{zone}/edit', 'edit')->can('zones.edit')->name('edit');
        Route::put('{zone}', 'update')->can('zones.edit')->name('update');
        Route::delete('{zone}', 'destroy')->can('zones.delete')->name('destroy');
    });

    Route::prefix('cities')->name('cities.')->controller(CityController::class)->group(function () {
        Route::get('/', 'index')->can('zones.view')->name('index');
        Route::get('create', 'create')->can('zones.create')->name('create');
        Route::post('/', 'store')->can('zones.create')->name('store');
        Route::get('{city}/edit', 'edit')->can('zones.edit')->name('edit');
        Route::put('{city}', 'update')->can('zones.edit')->name('update');
        Route::delete('{city}', 'destroy')->can('zones.delete')->name('destroy');
    });

    Route::prefix('countries')->name('countries.')->controller(CountryController::class)->group(function () {
        Route::get('/', 'index')->can('zones.view')->name('index');
        Route::get('create', 'create')->can('zones.create')->name('create');
        Route::post('/', 'store')->can('zones.create')->name('store');
        Route::get('{country}/edit', 'edit')->can('zones.edit')->name('edit');
        Route::put('{country}', 'update')->can('zones.edit')->name('update');
        Route::delete('{country}', 'destroy')->can('zones.delete')->name('destroy');
    });

    // Vehicle review
    Route::post('vehicles/{vehicle}/approve', [VehicleReviewController::class, 'approve'])->can('vehicles.approve')->name('vehicles.approve');
    Route::post('vehicles/{vehicle}/reject', [VehicleReviewController::class, 'reject'])->can('vehicles.approve')->name('vehicles.reject');

    // Finance: wallet ledger & adjustments, payments & refunds, driver payouts
    Route::get('transactions', [WalletTransactionController::class, 'index'])->can('wallet.view')->name('transactions.index');
    Route::post('users/{user}/wallet-adjustments', [WalletAdjustmentController::class, 'store'])->can('wallet.adjust')->name('wallet.adjust');
    Route::get('payments', [PaymentController::class, 'index'])->can('payments.view')->name('payments.index');
    Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->can('payments.refund')->name('payments.refund');
    Route::prefix('withdrawals')->name('withdrawals.')->controller(WithdrawalController::class)->group(function () {
        Route::get('/', 'index')->can('withdrawals.view')->name('index');
        Route::post('{withdrawal}/approve', 'approve')->can('withdrawals.approve')->name('approve');
        Route::post('{withdrawal}/pay', 'pay')->can('withdrawals.approve')->name('pay');
        Route::post('{withdrawal}/reject', 'reject')->can('withdrawals.approve')->name('reject');
    });

    Route::prefix('promo-codes')->name('promo-codes.')->controller(PromoCodeController::class)->group(function () {
        Route::get('/', 'index')->can('promo_codes.view')->name('index');
        Route::get('create', 'create')->can('promo_codes.create')->name('create');
        Route::post('/', 'store')->can('promo_codes.create')->name('store');
        Route::get('{promoCode}', 'show')->can('promo_codes.view')->name('show');
        Route::get('{promoCode}/edit', 'edit')->can('promo_codes.edit')->name('edit');
        Route::put('{promoCode}', 'update')->can('promo_codes.edit')->name('update');
        Route::delete('{promoCode}', 'destroy')->can('promo_codes.delete')->name('destroy');
    });

    Route::prefix('incentives')->name('incentives.')->controller(IncentiveController::class)->group(function () {
        Route::get('/', 'index')->can('incentives.view')->name('index');
        Route::get('create', 'create')->can('incentives.create')->name('create');
        Route::post('/', 'store')->can('incentives.create')->name('store');
        Route::get('{incentive}/edit', 'edit')->can('incentives.edit')->name('edit');
        Route::put('{incentive}', 'update')->can('incentives.edit')->name('update');
        Route::delete('{incentive}', 'destroy')->can('incentives.delete')->name('destroy');
    });

    Route::get('referrals', [ReferralController::class, 'index'])->can('referrals.view')->name('referrals.index');
    Route::put('referrals/settings', [ReferralController::class, 'updateSettings'])->defaults('section', 'referral')->can('referrals.edit')->name('referrals.settings');

    // Safety & support: SOS alerts, help desk, lost & found
    Route::prefix('sos')->name('sos.')->controller(SosAlertController::class)->group(function () {
        Route::get('/', 'index')->can('sos.view')->name('index');
        Route::post('{sosAlert}/acknowledge', 'acknowledge')->can('sos.manage')->name('acknowledge');
        Route::post('{sosAlert}/close', 'close')->can('sos.manage')->name('close');
    });

    Route::prefix('tickets')->name('tickets.')->controller(SupportTicketController::class)->group(function () {
        Route::get('/', 'index')->can('support_tickets.view')->name('index');
        Route::get('{ticket}', 'show')->can('support_tickets.view')->name('show');
        Route::post('{ticket}/reply', 'reply')->can('support_tickets.reply')->name('reply');
        Route::put('{ticket}/assign', 'assign')->can('support_tickets.assign')->name('assign');
        Route::put('{ticket}/status', 'updateStatus')->can('support_tickets.close')->name('status');
    });

    Route::get('lost-items', [LostItemController::class, 'index'])->can('lost_items.view')->name('lost-items.index');
    Route::put('lost-items/{lostItem}', [LostItemController::class, 'update'])->can('lost_items.manage')->name('lost-items.update');

    // Content: pages, FAQs and banners, plus the apps' quick messages and cancellation reasons
    Route::prefix('cms')->name('cms.')->group(function () {
        Route::prefix('pages')->name('pages.')->controller(PageController::class)->group(function () {
            Route::get('/', 'index')->can('cms.view')->name('index');
            Route::get('create', 'create')->can('cms.edit')->name('create');
            Route::post('/', 'store')->can('cms.edit')->name('store');
            Route::get('{page}/edit', 'edit')->can('cms.edit')->name('edit');
            Route::put('{page}', 'update')->can('cms.edit')->name('update');
            Route::delete('{page}', 'destroy')->can('cms.edit')->name('destroy');
        });

        Route::prefix('faqs')->name('faqs.')->controller(FaqController::class)->group(function () {
            Route::get('/', 'index')->can('cms.view')->name('index');
            Route::get('create', 'create')->can('cms.edit')->name('create');
            Route::post('/', 'store')->can('cms.edit')->name('store');
            Route::get('{faq}/edit', 'edit')->can('cms.edit')->name('edit');
            Route::put('{faq}', 'update')->can('cms.edit')->name('update');
            Route::delete('{faq}', 'destroy')->can('cms.edit')->name('destroy');
        });

        Route::prefix('banners')->name('banners.')->controller(BannerController::class)->group(function () {
            Route::get('/', 'index')->can('cms.view')->name('index');
            Route::get('create', 'create')->can('cms.edit')->name('create');
            Route::post('/', 'store')->can('cms.edit')->name('store');
            Route::get('{banner}/edit', 'edit')->can('cms.edit')->name('edit');
            Route::put('{banner}', 'update')->can('cms.edit')->name('update');
            Route::delete('{banner}', 'destroy')->can('cms.edit')->name('destroy');
        });

        Route::prefix('quick-messages')->name('quick-messages.')->controller(QuickMessageController::class)->group(function () {
            Route::get('/', 'index')->can('cms.view')->name('index');
            Route::get('create', 'create')->can('cms.edit')->name('create');
            Route::post('/', 'store')->can('cms.edit')->name('store');
            Route::get('{item}/edit', 'edit')->can('cms.edit')->whereNumber('item')->name('edit');
            Route::put('{item}', 'update')->can('cms.edit')->whereNumber('item')->name('update');
            Route::delete('{item}', 'destroy')->can('cms.edit')->whereNumber('item')->name('destroy');
        });

        Route::prefix('cancellation-reasons')->name('cancellation-reasons.')->controller(CancellationReasonController::class)->group(function () {
            Route::get('/', 'index')->can('cms.view')->name('index');
            Route::get('create', 'create')->can('cms.edit')->name('create');
            Route::post('/', 'store')->can('cms.edit')->name('store');
            Route::get('{item}/edit', 'edit')->can('cms.edit')->whereNumber('item')->name('edit');
            Route::put('{item}', 'update')->can('cms.edit')->whereNumber('item')->name('update');
            Route::delete('{item}', 'destroy')->can('cms.edit')->whereNumber('item')->name('destroy');
        });
    });

    // Languages the apps offer (the default one also drives the localization.default_language setting)
    Route::prefix('languages')->name('languages.')->controller(LanguageController::class)->group(function () {
        Route::get('/', 'index')->can('languages.view')->name('index');
        Route::get('create', 'create')->can('languages.edit')->name('create');
        Route::post('/', 'store')->can('languages.edit')->name('store');
        Route::get('{language}/edit', 'edit')->can('languages.edit')->name('edit');
        Route::put('{language}', 'update')->can('languages.edit')->name('update');
        Route::post('{language}/default', 'makeDefault')->can('languages.edit')->name('default');
    });

    // Settings: branding, localization, rides and safety (Dispatch and Maps & SMS keys have their own pages)
    Route::prefix('settings')->name('settings.')->controller(SettingController::class)->group(function () {
        Route::get('/', 'index')->can('settings.view')->name('index');
        Route::get('{section}', 'edit')->can('settings.view')->whereIn('section', SettingsCatalog::SETTINGS_PAGE)->name('edit');
        Route::put('{section}', 'update')->can('settings.edit')->whereIn('section', SettingsCatalog::SETTINGS_PAGE)->name('update');
    });

    // Push campaigns to the apps (sent now or by the scheduler)
    Route::prefix('push')->name('push.')->controller(PushCampaignController::class)->group(function () {
        Route::get('/', 'index')->can('notifications.view')->name('index');
        Route::get('create', 'create')->can('notifications.send')->name('create');
        Route::post('/', 'store')->can('notifications.send')->name('store');
        Route::delete('{pushCampaign}', 'destroy')->can('notifications.send')->name('destroy');
    });

    // Admin accounts and the roles that hold their permissions (no one can grant more access than they have)
    Route::prefix('admins')->name('admins.')->controller(AdminController::class)->group(function () {
        Route::get('/', 'index')->can('admins.view')->name('index');
        Route::get('create', 'create')->can('admins.create')->name('create');
        Route::post('/', 'store')->can('admins.create')->name('store');
        Route::get('{admin}/edit', 'edit')->can('admins.edit')->name('edit');
        Route::put('{admin}', 'update')->can('admins.edit')->name('update');
        Route::delete('{admin}', 'destroy')->can('admins.delete')->name('destroy');
    });

    Route::prefix('roles')->name('roles.')->controller(RoleController::class)->group(function () {
        Route::get('/', 'index')->can('roles.view')->name('index');
        Route::get('create', 'create')->can('roles.edit')->name('create');
        Route::post('/', 'store')->can('roles.edit')->name('store');
        Route::get('{role}/edit', 'edit')->can('roles.view')->name('edit');
        Route::put('{role}', 'update')->can('roles.edit')->name('update');
        Route::delete('{role}', 'destroy')->can('roles.edit')->name('destroy');
    });

    Route::get('activity-logs', [ActivityLogController::class, 'index'])->can('activity_logs.view')->name('activity-logs.index');

    // Reports with CSV, Excel and PDF downloads, and a print-ready page for scripts the PDF can't draw
    Route::get('reports', [ReportController::class, 'index'])->can('reports.view')->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->can('reports.export')->name('reports.export');
    Route::get('reports/print', [ReportController::class, 'print'])->can('reports.export')->name('reports.print');

    // Super Admin only (no role can be granted this): Firebase service-account key and database rules
    Route::prefix('firebase')->name('firebase.')->controller(FirebaseConfigController::class)->group(function () {
        Route::get('/', 'edit')->can(AdminRole::SUPER_ADMIN)->name('edit');
        Route::put('/', 'update')->can(AdminRole::SUPER_ADMIN)->name('update');
        Route::delete('/', 'destroy')->can(AdminRole::SUPER_ADMIN)->name('destroy');
        Route::post('rules', 'deployRules')->can(AdminRole::SUPER_ADMIN)->name('rules');
    });

    // Super Admin only: Google Maps server key, map tiles and the SMS provider
    Route::get('integrations', [SettingController::class, 'edit'])->defaults('section', 'integrations')->can(AdminRole::SUPER_ADMIN)->name('integrations.edit');
    Route::put('integrations', [SettingController::class, 'update'])->defaults('section', 'integrations')->can(AdminRole::SUPER_ADMIN)->name('integrations.update');

    // Super Admin only: payment methods the apps offer and the gateway keys behind them
    Route::prefix('payment-config')->name('payment-config.')->controller(PaymentConfigController::class)->group(function () {
        Route::get('/', 'edit')->can(AdminRole::SUPER_ADMIN)->name('edit');
        Route::put('/', 'update')->can(AdminRole::SUPER_ADMIN)->name('update');
    });
});
