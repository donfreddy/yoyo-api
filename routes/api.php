<?php

use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Common\ChatController;
use App\Http\Controllers\Api\V1\Common\ContentController;
use App\Http\Controllers\Api\V1\Common\NotificationController;
use App\Http\Controllers\Api\V1\Common\PaymentController;
use App\Http\Controllers\Api\V1\Common\ProfileController;
use App\Http\Controllers\Api\V1\Common\RatingController;
use App\Http\Controllers\Api\V1\Common\RealtimeController;
use App\Http\Controllers\Api\V1\Common\ReferralController;
use App\Http\Controllers\Api\V1\Common\SosController;
use App\Http\Controllers\Api\V1\Common\SupportTicketController;
use App\Http\Controllers\Api\V1\Common\TripShareController;
use App\Http\Controllers\Api\V1\Common\WalletController;
use App\Http\Controllers\Api\V1\Driver\DestinationController;
use App\Http\Controllers\Api\V1\Driver\DocumentController;
use App\Http\Controllers\Api\V1\Driver\EarningsController;
use App\Http\Controllers\Api\V1\Driver\IncentiveController;
use App\Http\Controllers\Api\V1\Driver\LostItemController as DriverLostItemController;
use App\Http\Controllers\Api\V1\Driver\OnboardingController;
use App\Http\Controllers\Api\V1\Driver\RideRequestController;
use App\Http\Controllers\Api\V1\Driver\StatusController;
use App\Http\Controllers\Api\V1\Driver\TripController;
use App\Http\Controllers\Api\V1\Driver\VehicleController;
use App\Http\Controllers\Api\V1\Driver\WithdrawalController;
use App\Http\Controllers\Api\V1\PlaceController;
use App\Http\Controllers\Api\V1\Rider\EmergencyContactController;
use App\Http\Controllers\Api\V1\Rider\FareEstimateController;
use App\Http\Controllers\Api\V1\Rider\HomeController;
use App\Http\Controllers\Api\V1\Rider\LostItemController as RiderLostItemController;
use App\Http\Controllers\Api\V1\Rider\PromoCodeController;
use App\Http\Controllers\Api\V1\Rider\RentalPackageController;
use App\Http\Controllers\Api\V1\Rider\RideController;
use App\Http\Controllers\Api\V1\Rider\SavedCardController;
use App\Http\Controllers\Api\V1\Rider\SavedPlaceController;
use App\Http\Controllers\Api\V1\Webhook\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| RideX API v1: Sanctum bearer auth; every response uses the ApiResponse envelope.
| /rider/* and /driver/* are guarded by `user.type`; trip endpoints also need `driver.approved`.
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function () {

    /* ================================================================== */
    /* PUBLIC */
    /* ================================================================== */

    Route::get('config', AppConfigController::class)->name('config');

    Route::prefix('content')->name('content.')->controller(ContentController::class)->group(function () {
        Route::get('pages', 'pages')->name('pages');
        Route::get('pages/{slug}', 'page')->name('page');                // about-us, terms, privacy-policy
        Route::get('faqs', 'faqs')->name('faqs');
        Route::get('banners', 'banners')->name('banners');
        Route::get('cancellation-reasons', 'cancellationReasons')->name('cancellation-reasons');
        Route::get('cities', 'cities')->name('cities');
        Route::get('quick-messages', 'quickMessages')->name('quick-messages');
        Route::get('rating-tags', 'ratingTags')->name('rating-tags');
    });

    // Live trip sharing: web page / JSON for trusted contacts (no login, secret token).
    Route::get('trips/share/{token}', [TripShareController::class, 'show'])->name('trips.share');

    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('otp/send', 'sendOtp')->middleware('throttle:otp')->name('otp.send');
        Route::post('otp/verify', 'verifyOtp')->middleware('throttle:otp-verify')->name('otp.verify');
        Route::post('firebase', 'firebaseLogin')->middleware('throttle:sign-in')->name('firebase');  // Firebase Phone Auth ID token
        Route::post('social', 'socialLogin')->middleware('throttle:sign-in')->name('social');        // Google / Apple
    });

    /* ================================================================== */
    /* AUTHENTICATED – COMMON TO BOTH APPS */
    /* ================================================================== */

    Route::middleware('auth:sanctum')->group(function () {

        Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
            Route::get('me', 'me')->name('me');
            Route::post('logout', 'logout')->name('logout');
            Route::post('fcm-token', 'updateFcmToken')->name('fcm-token');
            Route::delete('account', 'deleteAccount')->name('delete-account'); // App Store requirement
        });

        Route::prefix('profile')->name('profile.')->controller(ProfileController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'update')->name('update');                  // POST for multipart avatar upload
            Route::post('phone', 'updatePhone')->name('phone');          // add / change phone (OTP or Firebase proof)
            Route::put('language', 'updateLanguage')->name('language');
            Route::put('notification-preferences', 'updateNotificationPreferences')->name('notification-preferences');
        });

        Route::prefix('wallet')->name('wallet.')->controller(WalletController::class)->group(function () {
            Route::get('/', 'balance')->name('balance');
            Route::get('transactions', 'transactions')->name('transactions');
        });

        Route::get('referrals', [ReferralController::class, 'index'])->name('referrals.index');   // Refer & Earn (riders and drivers)

        // Payments (riders and drivers): methods from Admin → Payment Configuration, hosted checkout, history
        Route::prefix('payments')->name('payments.')->controller(PaymentController::class)->group(function () {
            Route::get('methods', 'methods')->name('methods');
            Route::post('wallet/top-up', 'topUp')->name('top-up');
            Route::post('{payment:uuid}/confirm', 'confirm')->name('confirm');   // after the hosted page closes
            Route::get('history', 'history')->name('history');
        });

        Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('unread-count', 'unreadCount')->name('unread-count');
            Route::post('read-all', 'markAllRead')->name('read-all');
            Route::post('{id}/read', 'markRead')->name('read');
        });

        // In-ride chat (both participants). Real-time delivery via Firebase / FCM.
        Route::prefix('rides/{ride:uuid}/chat')->name('chat.')->controller(ChatController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('read', 'markRead')->name('read');
        });

        Route::post('realtime/token', [RealtimeController::class, 'token'])->name('realtime.token');

        Route::post('sos', [SosController::class, 'store'])->name('sos.store');

        Route::apiResource('support-tickets', SupportTicketController::class)->only(['index', 'store', 'show']);
        Route::post('support-tickets/{support_ticket}/reply', [SupportTicketController::class, 'reply'])->name('support-tickets.reply');

        /* ============================================================== */
        /* RIDER APP */
        /* ============================================================== */

        Route::prefix('rider')->name('rider.')->middleware('user.type:rider')->group(function () {

            Route::get('home', [HomeController::class, 'index'])->name('home');                 // banners, saved places, active ride
            Route::get('nearby-drivers', [HomeController::class, 'nearbyDrivers'])->name('nearby-drivers');

            // Place search proxied through the backend (the Google key never ships in the app)
            Route::get('places/autocomplete', [PlaceController::class, 'autocomplete'])->name('places.autocomplete');
            Route::get('places/reverse', [PlaceController::class, 'reverse'])->name('places.reverse');
            Route::get('places/{placeId}', [PlaceController::class, 'show'])->name('places.show');

            // Pricing: live fare estimate for every vehicle type
            Route::post('fare-estimate', FareEstimateController::class)->name('fare-estimate');
            Route::get('rental-packages', RentalPackageController::class)->name('rental-packages');
            Route::post('promo-codes/validate', [PromoCodeController::class, 'validateCode'])->name('promo-codes.validate');
            Route::get('promo-codes', [PromoCodeController::class, 'index'])->name('promo-codes.index');

            // Ride booking & lifecycle
            Route::prefix('rides')->name('rides.')->controller(RideController::class)->group(function () {
                Route::get('/', 'index')->name('index');                 // history (paginated, filter by status)
                Route::post('/', 'store')->name('store');                // instant / scheduled / rental / outstation
                Route::get('active', 'active')->name('active');
                Route::get('{ride:uuid}', 'show')->name('show');
                Route::post('{ride:uuid}/cancel', 'cancel')->name('cancel');
                Route::post('{ride:uuid}/share', 'share')->name('share');        // returns live share link
                Route::post('{ride:uuid}/tip', 'tip')->name('tip');
                Route::put('{ride:uuid}/payment-method', 'changePaymentMethod')->name('payment-method');
                Route::get('{ride:uuid}/receipt', 'receipt')->name('receipt');
                Route::post('{ride:uuid}/driver-no-show', 'reportDriverNoShow')->name('driver-no-show');   // driver never arrived
                Route::post('{ride:uuid}/no-show-dispute', 'disputeNoShow')->name('no-show-dispute');      // contest a no-show fee
            });

            Route::post('rides/{ride:uuid}/rate', [RatingController::class, 'store'])->name('rides.rate');
            Route::post('rides/{ride:uuid}/lost-items', [RiderLostItemController::class, 'store'])->name('lost-items.store');
            Route::get('lost-items', [RiderLostItemController::class, 'index'])->name('lost-items.index');

            Route::apiResource('saved-places', SavedPlaceController::class)->except(['show']);
            Route::apiResource('emergency-contacts', EmergencyContactController::class)->except(['show']);

            // Card / online ride payments (after completion) & saved cards
            Route::post('payments/rides/{ride:uuid}/pay', [PaymentController::class, 'payRide'])->name('payments.pay-ride');
            Route::apiResource('saved-cards', SavedCardController::class)->only(['index', 'store', 'destroy']);
            Route::post('saved-cards/{saved_card}/default', [SavedCardController::class, 'makeDefault'])->name('saved-cards.default');

        });

        /* ============================================================== */
        /* DRIVER APP */
        /* ============================================================== */

        Route::prefix('driver')->name('driver.')->middleware('user.type:driver')->group(function () {

            // ---- Onboarding / KYC (available before approval) ----------
            Route::get('onboarding', [OnboardingController::class, 'status'])->name('onboarding.status');
            Route::post('onboarding/profile', [OnboardingController::class, 'updateProfile'])->name('onboarding.profile');
            Route::post('onboarding/submit', [OnboardingController::class, 'submit'])->name('onboarding.submit');

            Route::get('documents/requirements', [DocumentController::class, 'requirements'])->name('documents.requirements');
            Route::apiResource('documents', DocumentController::class)->only(['index', 'store', 'show']);
            Route::post('documents/{document}/reupload', [DocumentController::class, 'reupload'])->name('documents.reupload');

            Route::apiResource('vehicles', VehicleController::class);
            Route::post('vehicles/{vehicle}/default', [VehicleController::class, 'makeDefault'])->name('vehicles.default');

            // ---- Requires admin approval ---------------------------------
            Route::middleware('driver.approved')->group(function () {

                Route::get('home', [StatusController::class, 'home'])->name('home');           // today's stats, targets, demand
                Route::post('status', [StatusController::class, 'toggle'])->name('status');     // online / offline
                Route::post('location', [StatusController::class, 'updateLocation'])
                    ->middleware('throttle:location')->name('location');
                Route::get('heatmap', [StatusController::class, 'heatmap'])->name('heatmap');

                // Destination mode: head somewhere (e.g. home) and get only trips going that way
                Route::put('destination', [DestinationController::class, 'update'])->name('destination.update');
                Route::delete('destination', [DestinationController::class, 'destroy'])->name('destination.destroy');
                Route::get('places/autocomplete', [PlaceController::class, 'autocomplete'])->name('places.autocomplete');
                Route::get('places/reverse', [PlaceController::class, 'reverse'])->name('places.reverse');
                Route::get('places/{placeId}', [PlaceController::class, 'show'])->name('places.show');

                // Incoming dispatch offers (countdown + accept / reject)
                Route::get('ride-requests/current', [RideRequestController::class, 'current'])->name('ride-requests.current');
                Route::post('ride-requests/{rideRequest}/accept', [RideRequestController::class, 'accept'])->name('ride-requests.accept');
                Route::post('ride-requests/{rideRequest}/reject', [RideRequestController::class, 'reject'])->name('ride-requests.reject');

                // Trip flow: accepted → arrived → (OTP) started → stops → completed → cash collected → rate
                Route::prefix('trips')->name('trips.')->controller(TripController::class)->group(function () {
                    Route::get('/', 'index')->name('index');             // trip history
                    Route::get('active', 'active')->name('active');
                    Route::get('{ride:uuid}', 'show')->name('show');
                    Route::post('{ride:uuid}/arrived', 'arrived')->name('arrived');
                    Route::post('{ride:uuid}/start', 'start')->name('start');                    // requires ride OTP
                    Route::post('{ride:uuid}/stops/{stop}/arrived', 'stopArrived')->name('stops.arrived');
                    Route::post('{ride:uuid}/complete', 'complete')->name('complete');
                    Route::post('{ride:uuid}/cancel', 'cancel')->name('cancel');
                    Route::post('{ride:uuid}/collect-cash', 'collectCash')->name('collect-cash');
                });
                Route::post('trips/{ride:uuid}/rate', [RatingController::class, 'store'])->name('trips.rate');

                // Earnings, payouts & incentives
                Route::get('earnings', [EarningsController::class, 'summary'])->name('earnings.summary');   // ?period=today|week|month
                Route::get('earnings/trips', [EarningsController::class, 'trips'])->name('earnings.trips');
                Route::apiResource('withdrawals', WithdrawalController::class)->only(['index', 'store']);
                Route::put('payout-details', [WithdrawalController::class, 'updatePayoutDetails'])->name('payout-details');
                Route::get('incentives', [IncentiveController::class, 'index'])->name('incentives.index');

                Route::get('lost-items', [DriverLostItemController::class, 'index'])->name('lost-items.index');
                Route::put('lost-items/{lostItem}', [DriverLostItemController::class, 'update'])->name('lost-items.update');
            });
        });
    });

    /* ================================================================== */
    /* WEBHOOKS (no auth – each gateway's signature is verified) */
    /* ================================================================== */

    Route::post('webhooks/payments/{gateway}', PaymentWebhookController::class)
        ->withoutMiddleware('throttle:api')
        ->middleware('throttle:gateway-callbacks')
        ->whereIn('gateway', ['stripe', 'razorpay', 'paypal', 'flutterwave'])
        ->name('webhooks.payments');
});
