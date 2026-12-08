<?php

/*
|--------------------------------------------------------------------------
| Fallback defaults only; most values are overridden at runtime via setting().
| Precedence: settings table > .env > this file.
|--------------------------------------------------------------------------
*/

return [

    'branding' => [
        'app_name' => env('RIDEX_APP_NAME', env('APP_NAME', 'RideX')),
        'rider_app_name' => env('RIDEX_RIDER_APP_NAME', 'RideX'),
        'driver_app_name' => env('RIDEX_DRIVER_APP_NAME', 'RideX Driver'),
        'logo' => env('RIDEX_LOGO', 'images/logo.png'),
        'favicon' => env('RIDEX_FAVICON', 'images/favicon.png'),
        'primary_color' => env('RIDEX_PRIMARY_COLOR', '#0F9D58'),
        'secondary_color' => env('RIDEX_SECONDARY_COLOR', '#111827'),
        'support_email' => env('RIDEX_SUPPORT_EMAIL', 'support@ridex.test'),
        'support_phone' => env('RIDEX_SUPPORT_PHONE', '+1 555 000 0000'),
    ],

    'currency' => [
        'code' => env('RIDEX_CURRENCY', 'USD'),
        'symbol' => env('RIDEX_CURRENCY_SYMBOL', '$'),
        'position' => env('RIDEX_CURRENCY_POSITION', 'left'), // left | right
        'decimals' => (int) env('RIDEX_CURRENCY_DECIMALS', 2),
    ],

    'localization' => [
        'default_language' => env('RIDEX_DEFAULT_LANGUAGE', 'en'),
        'default_country' => env('RIDEX_DEFAULT_COUNTRY', 'US'), // ISO code: the apps' phone number fields start on it
        'distance_unit' => env('RIDEX_DISTANCE_UNIT', 'km'), // km | mi
    ],

    /*
    | mode: "sequential" offers the ride to one driver at a time (nearest first);
    | "broadcast" offers it to `broadcast_batch_size` drivers at once, first accept wins.
    */
    'dispatch' => [
        'mode' => env('DISPATCH_MODE', 'sequential'),
        // nearest: closest driver first (ties go to the longest idle). scored: weighted score, see DriverScorer.
        'ranking' => env('DISPATCH_RANKING', 'nearest'),
        'weight_distance' => (int) env('DISPATCH_WEIGHT_DISTANCE', 50),
        'weight_idle' => (int) env('DISPATCH_WEIGHT_IDLE', 20),
        'weight_rating' => (int) env('DISPATCH_WEIGHT_RATING', 15),
        'weight_acceptance' => (int) env('DISPATCH_WEIGHT_ACCEPTANCE', 15),
        // Writes each search round (candidates, scores, offers) to storage/logs/dispatch-*.log.
        'log_decisions' => (bool) env('DISPATCH_LOG_DECISIONS', false),
        'search_radius_km' => (float) env('DISPATCH_SEARCH_RADIUS_KM', 5),
        'max_search_radius_km' => (float) env('DISPATCH_MAX_SEARCH_RADIUS_KM', 10),
        'radius_step_km' => (float) env('DISPATCH_RADIUS_STEP_KM', 2.5),
        'request_timeout_seconds' => (int) env('DISPATCH_REQUEST_TIMEOUT', 20),
        'broadcast_batch_size' => (int) env('DISPATCH_BROADCAST_BATCH', 5),
        'max_rounds' => (int) env('DISPATCH_MAX_ROUNDS', 3),
        'max_total_seconds' => (int) env('DISPATCH_MAX_TOTAL_SECONDS', 180),
        'location_stale_seconds' => (int) env('DISPATCH_LOCATION_STALE_SECONDS', 120),
        'scheduled_lead_minutes' => (int) env('DISPATCH_SCHEDULED_LEAD_MINUTES', 15),
        // A scheduled ride still not released this long after its pickup time is cancelled (the rider is told).
        'scheduled_expire_minutes' => (int) env('DISPATCH_SCHEDULED_EXPIRE_MINUTES', 60),
        'destination_mode' => (bool) env('DISPATCH_DESTINATION_MODE', true),          // drivers heading home get trips going that way
        'destination_daily_limit' => (int) env('DISPATCH_DESTINATION_DAILY_LIMIT', 2),
        'queue' => env('DISPATCH_QUEUE', 'dispatch'),
    ],

    'ride' => [
        'otp_enabled' => (bool) env('RIDE_OTP_ENABLED', true),
        'otp_length' => (int) env('RIDE_OTP_LENGTH', 4),
        'max_stops' => (int) env('RIDE_MAX_STOPS', 3),
        'booking_prefix' => env('RIDE_BOOKING_PREFIX', 'RX'),
        'scheduled_min_minutes_ahead' => (int) env('RIDE_SCHEDULED_MIN_MINUTES', 30),
        'scheduled_max_days_ahead' => (int) env('RIDE_SCHEDULED_MAX_DAYS', 7),
        'max_rental_hours' => (int) env('RIDE_MAX_RENTAL_HOURS', 24),
        'max_outstation_days' => (int) env('RIDE_MAX_OUTSTATION_DAYS', 30),
        // Driver must be this close to pickup to mark "arrived" (when a fresh GPS fix exists).
        'arrival_radius_meters' => (int) env('RIDE_ARRIVAL_RADIUS_METERS', 300),
        'max_tolls' => (float) env('RIDE_MAX_TOLLS', 200),
        'history_per_page' => (int) env('RIDE_HISTORY_PER_PAGE', 15),
        // Most bags a rider can enter when booking (Passengers & luggage).
        'max_luggage' => (int) env('RIDE_MAX_LUGGAGE', 10),
        // Rides one rider may have booked for later at the same time (0 = no limit).
        'max_scheduled_per_rider' => (int) env('RIDE_MAX_SCHEDULED_PER_RIDER', 5),
        // How waited seconds become billed minutes: down (whole minutes), up or nearest.
        'waiting_rounding' => env('RIDE_WAITING_ROUNDING', 'down'),
    ],

    // No-shows. Defaults keep 1.0 behaviour: a rider no-show costs the fare plan's cancellation fee, a driver pays nothing.
    'no_show' => [
        'rider_fee_mode' => env('NO_SHOW_RIDER_FEE_MODE', 'plan'), // plan | fixed | none
        'rider_fee' => (float) env('NO_SHOW_RIDER_FEE', 0),        // used with the fixed mode
        'rider_min_wait_minutes' => (int) env('NO_SHOW_RIDER_MIN_WAIT_MINUTES', 0), // 0 = the fare plan's free waiting time
        'require_at_pickup' => (bool) env('NO_SHOW_REQUIRE_AT_PICKUP', true), // with a fresh GPS fix, the driver must still be at the pickup
        'driver_reports' => (bool) env('NO_SHOW_DRIVER_REPORTS', true), // riders may report a driver who never arrives
        'driver_wait_minutes' => (int) env('NO_SHOW_DRIVER_WAIT_MINUTES', 15), // minutes after acceptance before they can
        'driver_penalty' => (float) env('NO_SHOW_DRIVER_PENALTY', 0), // moved from the driver's wallet to the rider's; 0 = off
    ],

    // Product switches, editable in Admin → Settings.
    'features' => [
        'scheduled_rides' => true,
        'rental_rides' => true,
        'outstation_rides' => true,
        'multiple_stops' => true,
        'book_for_others' => true,
        // Riders may say how many people and bags are travelling; drivers and admins see it.
        'passenger_details' => true,
        'in_app_chat' => true,
        'masked_calling' => false,
        'tips' => true,
    ],

    'tracking' => [
        'location_interval_seconds' => (int) env('TRACKING_INTERVAL_SECONDS', 5), // how often the driver app reports on a trip
        // Online without a trip: a slower rate saves battery; keep it well under dispatch.location_stale_seconds.
        'idle_interval_seconds' => (int) env('TRACKING_IDLE_INTERVAL_SECONDS', 10),
        'max_batch_points' => (int) env('TRACKING_MAX_BATCH_POINTS', 50),
        // Points implying a faster jump than this are GPS noise or spoofing and are dropped.
        'max_speed_kmh' => (float) env('TRACKING_MAX_SPEED_KMH', 200),
        // Reject GPS the phone reports as mocked. Disable only to test on simulators/emulators.
        'block_mock_locations' => (bool) env('TRACKING_BLOCK_MOCK_LOCATIONS', true),
        'min_trail_points' => (int) env('TRACKING_MIN_TRAIL_POINTS', 5), // below this, driver-reported distance is used
        'heatmap_window_minutes' => (int) env('TRACKING_HEATMAP_WINDOW', 60),
        'heatmap_cell_precision' => (int) env('TRACKING_HEATMAP_PRECISION', 2), // decimals: 2 ≈ 1.1 km cells
    ],

    'surge' => [
        'enabled' => (bool) env('SURGE_ENABLED', true),
        'max_multiplier' => (float) env('SURGE_MAX_MULTIPLIER', 3.0),
        // Demand surge looks at rides requested in this many recent minutes.
        'demand_window_minutes' => (int) env('SURGE_DEMAND_WINDOW', 10),
    ],

    /*
    | Pricing engine (see App\Services\Pricing\PricingService).
    */
    'pricing' => [
        // Rides must start inside an active zone (geo-fenced service area).
        'require_zone' => (bool) env('PRICING_REQUIRE_ZONE', true),
        // How long an upfront fare quote stays bookable.
        'quote_ttl_minutes' => (int) env('PRICING_QUOTE_TTL', 10),
        // Final fare keeps the upfront price while actual distance stays within this % of the estimate.
        'upfront_tolerance_percent' => (float) env('PRICING_UPFRONT_TOLERANCE', 20),
        // Driver-reported distance is capped at estimate × factor (+ tolerance km) to stop inflation.
        'max_reported_distance_factor' => (float) env('PRICING_MAX_DISTANCE_FACTOR', 2.5),
        'reported_distance_tolerance_km' => (float) env('PRICING_DISTANCE_TOLERANCE_KM', 5),
    ],

    /*
    | Without a Google server key: distance = great-circle km × road_factor,
    | duration = distance ÷ speed (otherwise Google's Routes API is used).
    */
    'map' => [
        'fallback_road_factor' => (float) env('MAPS_FALLBACK_ROAD_FACTOR', 1.3),
        'fallback_speed_kmh' => (float) env('MAPS_FALLBACK_SPEED_KMH', 25),
        'route_cache_minutes' => (int) env('MAPS_ROUTE_CACHE_MINUTES', 10),
        'places_cache_hours' => (int) env('MAPS_PLACES_CACHE_HOURS', 24),
        'autocomplete_radius_km' => (int) env('MAPS_AUTOCOMPLETE_RADIUS_KM', 50), // bias results around the rider
        'autocomplete_nearby_first' => (bool) env('MAPS_AUTOCOMPLETE_NEARBY_FIRST', true), // order suggestions by distance from the pickup
        // Tiles for the admin live map and the trip-share page. OpenStreetMap's own servers forbid heavy use: set a provider for production.
        'tile_url' => env('MAPS_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'tile_attribution' => env('MAPS_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'),
    ],

    'auth' => [
        'otp_provider' => env('OTP_PROVIDER', 'firebase'), // firebase | twilio | log
        'otp_length' => (int) env('OTP_LENGTH', 6),
        'otp_expiry_minutes' => (int) env('OTP_EXPIRY_MINUTES', 5),
        'otp_max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        // Demo mode: this OTP is always accepted for the seeded demo accounts.
        'demo_mode' => (bool) env('RIDEX_DEMO_MODE', false),
        'demo_otp' => env('RIDEX_DEMO_OTP', '123456'),
        // Full international numbers that accept demo_otp while demo_mode is on (no SMS is sent).
        'demo_phones' => array_filter(explode(',', env('RIDEX_DEMO_PHONES', '+15550000001,+15550000002,+15550000003'))),
        // Drivers are limited to one logged-in device (dispatch offers must reach exactly one phone).
        'driver_single_device' => (bool) env('DRIVER_SINGLE_DEVICE', true),
        // Off until the apps are set up for it (see the docs); switch on in Admin → Maps, SMS & Sign-in.
        'social_google_enabled' => (bool) env('SOCIAL_GOOGLE_ENABLED', false),
        'social_apple_enabled' => (bool) env('SOCIAL_APPLE_ENABLED', false),
        'min_rider_age' => (int) env('MIN_RIDER_AGE', 13),
        'min_driver_age' => (int) env('MIN_DRIVER_AGE', 18),
    ],

    'referral' => [
        'enabled' => (bool) env('REFERRAL_ENABLED', true),
        'referrer_reward' => (float) env('REFERRAL_REFERRER_REWARD', 5),
        'referred_reward' => (float) env('REFERRAL_REFERRED_REWARD', 5),
    ],

    /*
    | Card and online payments open the hosted checkout page of an enabled gateway (card data never
    | touches the app or this server; the page handles 3-D Secure). Keys can be overridden in the admin.
    */
    'payment' => [
        'cash' => ['enabled' => (bool) env('PAYMENT_CASH_ENABLED', true)],
        'wallet' => ['enabled' => (bool) env('PAYMENT_WALLET_ENABLED', true)],
        'card' => ['enabled' => (bool) env('PAYMENT_CARD_ENABLED', true)],     // needs Stripe
        'online' => ['enabled' => (bool) env('PAYMENT_ONLINE_ENABLED', true)], // needs any gateway
        'checkout_ttl_minutes' => (int) env('PAYMENT_CHECKOUT_TTL_MINUTES', 30),
        'max_tip' => (float) env('PAYMENT_MAX_TIP', 100),
        'stripe' => [
            'enabled' => (bool) env('STRIPE_ENABLED', false),
            'publishable_key' => env('STRIPE_KEY'),                           // only for custom card forms
            'secret_key' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],
        'razorpay' => [
            'enabled' => (bool) env('RAZORPAY_ENABLED', false),
            'key_id' => env('RAZORPAY_KEY'),
            'key_secret' => env('RAZORPAY_SECRET'),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        ],
        'paypal' => [
            'enabled' => (bool) env('PAYPAL_ENABLED', false),
            'mode' => env('PAYPAL_MODE', 'sandbox'),                          // sandbox | live
            'client_id' => env('PAYPAL_CLIENT_ID'),
            'client_secret' => env('PAYPAL_SECRET'),
            'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        ],
        'flutterwave' => [
            'enabled' => (bool) env('FLUTTERWAVE_ENABLED', false),
            'public_key' => env('FLUTTERWAVE_PUBLIC_KEY'),
            'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
            'webhook_hash' => env('FLUTTERWAVE_WEBHOOK_HASH'),
        ],
        // bKash Tokenized Checkout (Bangladesh): needs currency.code BDT.
        'bkash' => [
            'enabled' => (bool) env('BKASH_ENABLED', false),
            'mode' => env('BKASH_MODE', 'sandbox'),                           // sandbox | live
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
        ],
    ],

    'wallet' => [
        'min_topup' => (float) env('WALLET_MIN_TOPUP', 5),
        'max_balance' => (float) env('WALLET_MAX_BALANCE', 1000),
        'min_withdrawal' => (float) env('WALLET_MIN_WITHDRAWAL', 20),
        'per_page' => (int) env('WALLET_PER_PAGE', 20), // transactions / withdrawals per page
        // Drivers with a wallet below this (cash-ride commission debt) cannot go online.
        'driver_min_balance' => (float) env('WALLET_DRIVER_MIN_BALANCE', -50),
    ],

    'vehicles' => [
        'min_year' => (int) env('VEHICLE_MIN_YEAR', 1990),
    ],

    'documents' => [
        'expiry_warning_days' => (int) env('DOCUMENT_EXPIRY_WARNING_DAYS', 30),
        'reminder_time' => env('DOCUMENT_REMINDER_TIME', '09:00'), // daily expiry reminders (app timezone)
    ],

    'notifications' => [
        'per_page' => (int) env('NOTIFICATIONS_PER_PAGE', 20),
        'queue' => env('NOTIFICATIONS_QUEUE', 'notifications'),  // ride pushes and live ride updates, worked before the default queue
    ],

    'safety' => [
        'emergency_number' => env('SAFETY_EMERGENCY_NUMBER', '911'),  // local emergency services, dialled from the SOS screen
        'max_emergency_contacts' => (int) env('SAFETY_MAX_EMERGENCY_CONTACTS', 5),
        'sos_repeat_minutes' => (int) env('SAFETY_SOS_REPEAT_MINUTES', 10), // a repeat SOS within this window reuses the open alert
    ],

    'security' => [
        'device_integrity_mode' => env('DEVICE_INTEGRITY_MODE', 'flag'),   // off | flag | restrict (see DeviceIntegrityService)
    ],

    'chat' => [
        'poll_seconds' => (int) env('CHAT_POLL_SECONDS', 4),               // how often an open chat screen checks for messages
        'max_length' => (int) env('CHAT_MAX_LENGTH', 500),
        'history_limit' => (int) env('CHAT_HISTORY_LIMIT', 200),
    ],

    // Tags a rider can give a driver, and a driver a rider (key => English label, translated in lang/*.json).
    'ratings' => [
        'tags' => [
            'rider' => [
                'safe_driving' => 'Safe driving',
                'clean_car' => 'Clean car',
                'friendly' => 'Friendly',
                'good_navigation' => 'Good navigation',
                'on_time' => 'On time',
            ],
            'driver' => [
                'polite' => 'Polite',
                'on_time' => 'Ready on time',
                'clear_pickup' => 'Clear pickup point',
                'respectful' => 'Respectful',
            ],
        ],
        'review_max_length' => (int) env('RATING_REVIEW_MAX_LENGTH', 500),
    ],

    'lost_items' => [
        'report_window_days' => (int) env('LOST_ITEMS_REPORT_DAYS', 14), // how long after a trip a rider can report a lost item
    ],

    'support' => [
        'per_page' => (int) env('SUPPORT_PER_PAGE', 20),
        'message_max_length' => (int) env('SUPPORT_MESSAGE_MAX_LENGTH', 2000),   // ticket description and replies
    ],

    'admin' => [
        'per_page' => (int) env('ADMIN_PER_PAGE', 20),
        // Super admin created by AdminSeeder.
        'name' => env('ADMIN_NAME', 'Super Admin'),
        'email' => env('ADMIN_EMAIL', 'admin@ridex.test'),
        'password' => env('ADMIN_PASSWORD', 'password'),
    ],

    // Requests per minute (per user or IP) unless noted.
    'rate_limits' => [
        'api' => (int) env('RATE_LIMIT_API', 120),
        'otp_per_phone' => (int) env('RATE_LIMIT_OTP_PER_PHONE', 3),
        'otp_per_phone_hourly' => (int) env('RATE_LIMIT_OTP_PER_PHONE_HOURLY', 10),
        'otp_per_ip_hourly' => (int) env('RATE_LIMIT_OTP_PER_IP_HOURLY', 20),
        'otp_verify_per_phone' => (int) env('RATE_LIMIT_OTP_VERIFY_PER_PHONE', 10),
        'otp_verify_per_ip' => (int) env('RATE_LIMIT_OTP_VERIFY_PER_IP', 30),
        'admin_login_per_email' => (int) env('RATE_LIMIT_ADMIN_LOGIN', 5),
        'admin_login_per_ip' => (int) env('RATE_LIMIT_ADMIN_LOGIN_IP', 20),
        'location' => (int) env('RATE_LIMIT_LOCATION', 90),
        'sign_in_per_ip' => (int) env('RATE_LIMIT_SIGN_IN', 20),                 // Firebase and Google/Apple sign-in
        'gateway_callbacks_per_ip' => (int) env('RATE_LIMIT_GATEWAY_CALLBACKS', 120), // payment webhooks and return pages
    ],

    // Load balancers or CDNs in front of the app (e.g. Cloudflare): "*" or comma-separated IPs / CIDR ranges.
    // Without it every visitor shares the proxy's IP (rate limits) and https links can fail their signature check.
    'trusted_proxies' => env('TRUSTED_PROXIES') === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES'))))),

    'uploads' => [
        'disk' => env('RIDEX_UPLOAD_DISK', 'public'), // public | s3 – avatars, vehicle photos, banners
        // KYC documents (IDs, licences) are NEVER public: served through short-lived signed URLs.
        'private_disk' => env('RIDEX_PRIVATE_UPLOAD_DISK', 'local'), // local | s3
        'private_url_ttl_minutes' => (int) env('RIDEX_PRIVATE_URL_TTL', 30),
        'max_size_kb' => (int) env('RIDEX_UPLOAD_MAX_KB', 5120),
    ],
];
