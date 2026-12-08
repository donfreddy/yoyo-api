<?php

namespace App\Support;

use App\Services\Safety\DeviceIntegrityService;
use App\Services\Sms\TwilioSmsSender;

/**
 * Admin-editable settings by section. A field has a label, the settings-table type, validation rules and optionally an input (select,
 * searchable-select, color, email, url), options (or option_sets picked by the options_from field), creatable, hint, accept (files) and secret (encrypted, never shown).
 */
final class SettingsCatalog
{
    /** Sections on the Settings page, in menu order. Dispatch, integrations and referral have pages of their own. */
    public const SETTINGS_PAGE = ['general', 'localization', 'rides', 'safety', 'apps'];

    private const VERSION = 'regex:/^\d+\.\d+\.\d+$/';

    private const HEX_COLOR = 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

    /** @return array{title: string, description: string, icon: string, groups: array<int, array{title: string, fields: array<string, array>, configured?: \Closure}>} */
    public static function section(string $section): array
    {
        return self::all()[$section];
    }

    /** @return array<string, array> setting key => field, across the section's groups */
    public static function fields(string $section): array
    {
        return array_merge(...array_column(self::section($section)['groups'], 'fields'));
    }

    /** Rules keyed by input path: the form posts settings[branding][app_name] for "branding.app_name". */
    public static function rules(string $section): array
    {
        $rules = [];
        foreach (self::fields($section) as $key => $field) {
            $rules["settings.{$key}"] = $field['rules'];
        }

        return $rules;
    }

    /** @return array<string, array> every section by key */
    public static function all(): array
    {
        $maxKb = (int) config('ridex.uploads.max_size_kb');
        // Codes written to the log are for testing only, so a live server can't choose it.
        $otpProviders = array_filter([
            'twilio' => __('Twilio SMS'),
            'firebase' => __('Firebase Phone Auth (the apps text the code)'),
            'log' => app()->isProduction() ? null : __('Server log only (testing, no SMS is sent)'),
        ]);

        return [
            'general' => [
                'title' => __('General'),
                'description' => __('Names, logo, colours and the support contact riders and drivers see.'),
                'icon' => 'swatch',
                'groups' => [
                    ['title' => __('App names'), 'fields' => [
                        'branding.app_name' => ['label' => __('Platform name'), 'type' => 'string', 'rules' => ['required', 'string', 'max:60'],
                            'hint' => __('Shown in the admin panel, text messages and receipts.')],
                        'branding.rider_app_name' => ['label' => __('Rider app name'), 'type' => 'string', 'rules' => ['required', 'string', 'max:60']],
                        'branding.driver_app_name' => ['label' => __('Driver app name'), 'type' => 'string', 'rules' => ['required', 'string', 'max:60'],
                            'hint' => __('The name under the app icon is set when the app is built.')],
                    ]],
                    ['title' => __('Logo & colours'), 'fields' => [
                        'branding.logo' => ['label' => __('Logo'), 'type' => 'file', 'accept' => 'image/png,image/jpeg,image/webp',
                            'rules' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', "max:{$maxKb}"], 'hint' => __('Square PNG, JPG or WebP, at least 512 × 512 px.')],
                        'branding.favicon' => ['label' => __('Favicon'), 'type' => 'file', 'accept' => '.png,.ico',
                            'rules' => ['nullable', 'file', 'mimes:png,ico', "max:{$maxKb}"], 'hint' => __('PNG or ICO, 64 × 64 px.')],
                        'branding.primary_color' => ['label' => __('Primary colour'), 'type' => 'string', 'input' => 'color', 'rules' => ['required', self::HEX_COLOR],
                            'hint' => __('Buttons and highlights in the apps and this panel.')],
                        'branding.secondary_color' => ['label' => __('Secondary colour'), 'type' => 'string', 'input' => 'color', 'rules' => ['required', self::HEX_COLOR]],
                    ]],
                    ['title' => __('Support contact'), 'fields' => [
                        'branding.support_email' => ['label' => __('Support email'), 'type' => 'string', 'input' => 'email', 'rules' => ['required', 'email', 'max:120']],
                        'branding.support_phone' => ['label' => __('Support phone'), 'type' => 'string', 'rules' => ['required', 'string', 'max:30']],
                    ]],
                ],
            ],

            'localization' => [
                'title' => __('Localization & currency'),
                'description' => __('The currency fares are charged in and the defaults for new users.'),
                'icon' => 'language',
                'groups' => [
                    ['title' => __('Currency'), 'fields' => [
                        'currency.code' => ['label' => __('Currency code'), 'type' => 'string', 'input' => 'searchable-select',
                            'rules' => ['required', 'in:'.implode(',', array_keys(Currencies::ALL))], 'options' => Currencies::options(),
                            'hint' => __('ISO 4217, e.g. USD, EUR or BDT. Payment gateways charge in this currency.')],
                        'currency.symbol' => ['label' => __('Currency symbol'), 'type' => 'string', 'input' => 'searchable-select', 'rules' => ['required', 'string', 'max:8'],
                            'options_from' => 'currency.code', 'option_sets' => Currencies::symbolOptions(), 'creatable' => true,
                            'hint' => __('Changes with the currency. To use another symbol, type it in the search box, e.g. Tk.')],
                        'currency.position' => ['label' => __('Symbol position'), 'type' => 'string', 'input' => 'select', 'rules' => ['required', 'in:left,right'],
                            'options' => ['left' => __('Before the amount ($10)'), 'right' => __('After the amount (10 $)')]],
                        'currency.decimals' => ['label' => __('Decimal places'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,3']],
                    ]],
                    // The default language is chosen in Admin → Languages (it also sets the CMS base language).
                    ['title' => __('Region'), 'fields' => [
                        'localization.default_country' => ['label' => __('Default phone country'), 'type' => 'string', 'input' => 'searchable-select',
                            'rules' => ['required', 'in:'.implode(',', array_keys(PhoneCountries::ALL))], 'options' => PhoneCountries::options(),
                            'hint' => __('The apps\' phone number fields start on this country; users can pick any other.')],
                    ]],
                ],
            ],

            'rides' => [
                'title' => __('Rides & pricing'),
                'description' => __('Ride types, booking rules and global surge limits.'),
                'icon' => 'map-pin',
                'groups' => [
                    ['title' => __('Ride types & features'), 'fields' => [
                        'features.scheduled_rides' => ['label' => __('Scheduled rides'), 'type' => 'boolean', 'rules' => ['boolean']],
                        'features.rental_rides' => ['label' => __('Rental (hourly) rides'), 'type' => 'boolean', 'rules' => ['boolean']],
                        'features.outstation_rides' => ['label' => __('Outstation rides'), 'type' => 'boolean', 'rules' => ['boolean']],
                        'features.multiple_stops' => ['label' => __('Multiple stops'), 'type' => 'boolean', 'rules' => ['boolean']],
                        'features.book_for_others' => ['label' => __('Book for someone else'), 'type' => 'boolean', 'rules' => ['boolean']],
                        'features.passenger_details' => ['label' => __('Passengers & luggage'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('Riders can say how many people and bags are travelling.')],
                        'features.in_app_chat' => ['label' => __('In-ride chat'), 'type' => 'boolean', 'rules' => ['boolean']],
                    ]],
                    ['title' => __('Booking'), 'fields' => [
                        'ride.otp_enabled' => ['label' => __('Ride PIN'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('The rider tells the driver a PIN before the trip can start.')],
                        'ride.otp_length' => ['label' => __('PIN length'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:4,6']],
                        'ride.max_stops' => ['label' => __('Maximum stops per ride'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,5']],
                        'ride.max_luggage' => ['label' => __('Maximum bags per ride'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,20']],
                        'ride.booking_prefix' => ['label' => __('Booking number prefix'), 'type' => 'string', 'rules' => ['required', 'regex:/^[A-Z0-9]{1,6}$/'],
                            'hint' => __('Up to 6 capital letters or digits, e.g. RX gives RX8K2P9Q.')],
                        'ride.scheduled_min_minutes_ahead' => ['label' => __('Schedule at least (minutes ahead)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:5,1440']],
                        'ride.scheduled_max_days_ahead' => ['label' => __('Schedule up to (days ahead)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,90']],
                        'ride.max_scheduled_per_rider' => ['label' => __('Rides one rider can book for later'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,50'],
                            'hint' => __('0 means no limit.')],
                    ]],
                    ['title' => __('Waiting & no-shows'), 'fields' => [
                        'ride.waiting_rounding' => ['label' => __('Bill waiting time'), 'type' => 'string', 'input' => 'select', 'rules' => ['required', 'in:down,up,nearest'],
                            'options' => ['down' => __('In whole minutes (rounded down)'), 'up' => __('Every started minute (rounded up)'), 'nearest' => __('To the nearest minute')],
                            'hint' => __('The free waiting time and the charge per minute are set in each fare plan.')],
                        'no_show.rider_fee_mode' => ['label' => __('Rider no-show fee'), 'type' => 'string', 'input' => 'select', 'rules' => ['required', 'in:plan,fixed,none'],
                            'options' => ['plan' => __("The fare plan's cancellation fee"), 'fixed' => __('A fixed amount'), 'none' => __('No fee')]],
                        'no_show.rider_fee' => ['label' => __('Fixed rider no-show fee'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:0,1000']],
                        'no_show.rider_min_wait_minutes' => ['label' => __('Driver waits before a rider no-show (minutes)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,60'],
                            'hint' => __("0 uses the fare plan's free waiting time.")],
                        'no_show.require_at_pickup' => ['label' => __('Driver must be at the pickup'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('With a fresh GPS fix, a rider no-show needs the driver within the arrival radius.')],
                        'no_show.driver_reports' => ['label' => __('Riders can report a driver no-show'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('The ride goes to another driver; the late driver is not offered it again.')],
                        'no_show.driver_wait_minutes' => ['label' => __('Rider waits before a driver no-show (minutes after acceptance)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:5,120']],
                        'no_show.driver_penalty' => ['label' => __('Driver no-show penalty'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:0,1000'],
                            'hint' => __("Moved from the driver's wallet to the rider's. 0 turns it off.")],
                    ]],
                    ['title' => __('Pricing & surge'), 'fields' => [
                        'pricing.require_zone' => ['label' => __('Only inside service zones'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('Rides must start inside an active zone.')],
                        'surge.enabled' => ['label' => __('Surge pricing'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('Applies the rules in Surge Pricing.')],
                        'pricing.quote_ttl_minutes' => ['label' => __('Fare quote valid for (minutes)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,60']],
                        'surge.max_multiplier' => ['label' => __('Maximum surge multiplier'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:1,10']],
                        'surge.demand_window_minutes' => ['label' => __('Demand window (minutes)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,120'],
                            'hint' => __('Demand surge counts the ride requests of this many recent minutes.')],
                    ]],
                ],
            ],

            'safety' => [
                'title' => __('Safety & support'),
                'description' => __('SOS, device security, in-ride chat and help desk limits.'),
                'icon' => 'shield-exclamation',
                'groups' => [
                    ['title' => __('Safety'), 'fields' => [
                        'safety.emergency_number' => ['label' => __('Emergency number'), 'type' => 'string', 'rules' => ['required', 'regex:/^[0-9+*#]{2,15}$/'],
                            'hint' => __('Dialled from the SOS screen, e.g. 911 or 999.')],
                        'safety.max_emergency_contacts' => ['label' => __('Emergency contacts per user'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,10']],
                        'safety.sos_repeat_minutes' => ['label' => __('Repeat SOS window (minutes)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,60'],
                            'hint' => __('Another SOS within this time updates the open alert.')],
                    ]],
                    ['title' => __('Device security'), 'fields' => [
                        'security.device_integrity_mode' => ['label' => __('Compromised phones'), 'type' => 'string', 'input' => 'select',
                            'rules' => ['required', 'in:'.implode(',', DeviceIntegrityService::MODES)], 'options' => [
                                DeviceIntegrityService::MODE_OFF => __('Ignore'),
                                DeviceIntegrityService::MODE_FLAG => __('Flag on the rider or driver profile'),
                                DeviceIntegrityService::MODE_RESTRICT => __('Flag, and block drivers from going online, accepting rides and payouts'),
                            ],
                            'hint' => __('Rooted or jailbroken phones, hooking tools, modified or cloned apps and emulators. Needs freeRASP set up in the app builds.')],
                    ]],
                    ['title' => __('In-ride chat'), 'fields' => [
                        'chat.poll_seconds' => ['label' => __('Check for messages every (seconds)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:2,30']],
                        'chat.max_length' => ['label' => __('Maximum message length'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:50,2000']],
                    ]],
                    ['title' => __('Help desk'), 'fields' => [
                        'support.message_max_length' => ['label' => __('Maximum ticket message length'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:200,10000']],
                        'lost_items.report_window_days' => ['label' => __('Lost items can be reported for (days)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,90']],
                    ]],
                ],
            ],

            'apps' => [
                'title' => __('App versions'),
                'description' => __('Older app versions are asked to update before they can be used.'),
                'icon' => 'device-phone-mobile',
                'groups' => [
                    ['title' => __('Rider app'), 'fields' => self::appVersionFields('rider')],
                    ['title' => __('Driver app'), 'fields' => self::appVersionFields('driver')],
                ],
            ],

            'dispatch' => [
                'title' => __('Dispatch'),
                'description' => __('How ride requests reach drivers: who is asked, how far away and for how long.'),
                'icon' => 'signal',
                'groups' => [
                    ['title' => __('Matching'), 'fields' => [
                        'dispatch.mode' => ['label' => __('Mode'), 'type' => 'string', 'input' => 'select', 'rules' => ['required', 'in:sequential,broadcast'], 'options' => [
                            'sequential' => __('Sequential: one driver at a time, nearest first'),
                            'broadcast' => __('Broadcast: several drivers at once, first to accept wins'),
                        ]],
                        'dispatch.request_timeout_seconds' => ['label' => __('Time to accept (seconds)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:5,120'],
                            'hint' => __('The countdown on the driver app\'s New ride request card. When it ends, the ride is offered to the next driver.')],
                        'dispatch.broadcast_batch_size' => ['label' => __('Drivers per broadcast'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,20']],
                        'dispatch.ranking' => ['label' => __('Driver order'), 'type' => 'string', 'input' => 'select', 'rules' => ['required', 'in:nearest,scored'], 'options' => [
                            'nearest' => __('Nearest first (equally close: longest idle first)'),
                            'scored' => __('Scored: distance, idle time, rating and acceptance rate'),
                        ], 'hint' => __('Scored offers show each driver\'s score in the ride\'s dispatch log.')],
                        'dispatch.log_decisions' => ['label' => __('Log dispatch decisions'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('Writes every search round to storage/logs/dispatch-*.log. Turn on to look into a problem.')],
                    ]],
                    ['title' => __('Scored matching weights'), 'fields' => [
                        'dispatch.weight_distance' => ['label' => __('Distance'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,100'],
                            'hint' => __('Used only when Driver order is Scored. Weights are relative: 50 counts twice as much as 25.')],
                        'dispatch.weight_idle' => ['label' => __('Idle time'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,100'],
                            'hint' => __('Full after an hour without a trip.')],
                        'dispatch.weight_rating' => ['label' => __('Rating'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,100']],
                        'dispatch.weight_acceptance' => ['label' => __('Acceptance rate'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:0,100']],
                    ]],
                    ['title' => __('Search radius'), 'fields' => [
                        'dispatch.search_radius_km' => ['label' => __('Starting radius (km)'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:0.5,50']],
                        'dispatch.radius_step_km' => ['label' => __('Grow each round by (km)'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:0,50']],
                        'dispatch.max_search_radius_km' => ['label' => __('Maximum radius (km)'), 'type' => 'float',
                            'rules' => ['required', 'numeric', 'max:100', 'gte:settings.dispatch.search_radius_km']],
                    ]],
                    ['title' => __('Rounds & scheduled rides'), 'fields' => [
                        'dispatch.max_rounds' => ['label' => __('Search rounds'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,10']],
                        'dispatch.max_total_seconds' => ['label' => __('Give up after (seconds)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:30,1800'],
                            'hint' => __('The rider is told no driver was found.')],
                        'dispatch.scheduled_lead_minutes' => ['label' => __('Scheduled rides: start searching (minutes before pickup)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:5,120']],
                        'dispatch.scheduled_expire_minutes' => ['label' => __('Scheduled rides: cancel if not started (minutes after pickup)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:10,1440']],
                    ]],
                    ['title' => __('Destination mode'), 'fields' => [
                        'dispatch.destination_mode' => ['label' => __('Drivers can set a destination'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('A driver heading somewhere (e.g. home after a shift) only gets trips that end closer to it. It ends when they go offline or arrive.')],
                        'dispatch.destination_daily_limit' => ['label' => __('Destinations per driver per day'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:1,20']],
                    ]],
                    ['title' => __('Driver location'), 'fields' => [
                        'tracking.location_interval_seconds' => ['label' => __('Driver app sends its location every (seconds)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:2,60'],
                            'hint' => __('During a ride: on the way to the pickup and on the trip.')],
                        'tracking.idle_interval_seconds' => ['label' => __('Online without a ride, every (seconds)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:2,60', 'lt:settings.dispatch.location_stale_seconds'],
                            'hint' => __('Less often saves the drivers\' battery. Must stay below the skip time below.')],
                        'dispatch.location_stale_seconds' => ['label' => __('Skip drivers without a location for (seconds)'), 'type' => 'integer', 'rules' => ['required', 'integer', 'between:30,600']],
                    ]],
                ],
            ],

            'integrations' => [
                'title' => __('Maps, SMS & sign-in'),
                'description' => __('Server keys for Google Maps and text messages, and the sign-in methods the apps offer. Keys are encrypted and never shown again.'),
                'icon' => 'key',
                'groups' => [
                    ['title' => __('Maps'), 'note' => __('The apps\' Maps keys are not set here: Google reads them only from the app builds. Put them in android/secrets.properties and ios/Flutter/Secrets.xcconfig (MAPS_API_KEY) of each app, then publish new builds.'), 'fields' => [
                        'map.google_api_key_server' => ['label' => __('Google Maps server key'), 'type' => 'string', 'secret' => true, 'rules' => ['nullable', 'string', 'max:255'],
                            'hint' => __('Routes, Places and Geocoding APIs. Empty: the key in .env is used; without one, distances are estimated.')],
                        'map.autocomplete_nearby_first' => ['label' => __('Nearest places first'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('Orders place suggestions by distance from the rider.')],
                        'map.tile_url' => ['label' => __('Map tiles URL'), 'type' => 'string', 'rules' => ['required', 'string', 'max:255', 'regex:/^https:\/\/\S*\{z\}\S*\{x\}\S*\{y\}/'],
                            'hint' => __('Admin live map and trip-share page. OpenStreetMap\'s own servers are for light use only; use a tile provider in production.')],
                        // Allowlist: text, entities and plain http(s) links; the value is shown as HTML on public pages.
                        'map.tile_attribution' => ['label' => __('Map attribution'), 'type' => 'string', 'rules' => ['required', 'string', 'max:255', 'regex:/^(?:[^<>&]|&#?[a-z0-9]+;|<a href="https?:\/\/[^"<>\s]+"(?: target="_blank")?(?: rel="[a-z ]+")?>[^<>]*<\/a>)*$/i'],
                            'hint' => __('Credit shown on the map; links (<a>) are allowed.')],
                    ]],
                    ['title' => __('Social sign-in'), 'fields' => [
                        'auth.social_google_enabled' => ['label' => __('Sign in with Google'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('Needs GOOGLE_CLIENT_IDS in .env and the Google set-up in both apps (see the docs).')],
                        'auth.social_apple_enabled' => ['label' => __('Sign in with Apple'), 'type' => 'boolean', 'rules' => ['boolean'],
                            'hint' => __('iPhone only. Needs APPLE_CLIENT_IDS in .env and the Sign in with Apple capability.')],
                    ]],
                    ['title' => __('Phone verification'), 'fields' => [
                        'auth.otp_provider' => ['label' => __('Send sign-in codes with'), 'type' => 'string', 'input' => 'select', 'rules' => ['required', 'in:'.implode(',', array_keys($otpProviders))], 'options' => $otpProviders, 'hint' => __('Firebase needs the Phone sign-in method switched on in the Firebase console.')],
                    ]],
                    ['title' => __('Twilio SMS'), 'configured' => fn () => TwilioSmsSender::isConfigured(), 'fields' => [
                        'sms.twilio.sid' => ['label' => __('Account SID'), 'type' => 'string', 'secret' => true, 'rules' => ['nullable', 'string', 'max:64']],
                        'sms.twilio.token' => ['label' => __('Auth token'), 'type' => 'string', 'secret' => true, 'rules' => ['nullable', 'string', 'max:64']],
                        'sms.twilio.from' => ['label' => __('Sender'), 'type' => 'string', 'rules' => ['nullable', 'string', 'max:40'],
                            'hint' => __('Your Twilio number (+15551234567) or Messaging Service SID. Empty: TWILIO_* in .env are used.')],
                    ]],
                ],
            ],

            'referral' => [
                'title' => __('Referral rewards'),
                'description' => __('Both users are rewarded when the invited user completes a first ride.'),
                'icon' => 'gift',
                'groups' => [
                    ['title' => __('Referral rewards'), 'fields' => [
                        'referral.enabled' => ['label' => __('Refer & earn'), 'type' => 'boolean', 'rules' => ['boolean']],
                        'referral.referrer_reward' => ['label' => __('Reward for the inviter'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:0,10000']],
                        'referral.referred_reward' => ['label' => __('Reward for the new user'), 'type' => 'float', 'rules' => ['required', 'numeric', 'between:0,10000']],
                    ]],
                ],
            ],
        ];
    }

    /** Minimum version and store links of the rider or driver app. */
    private static function appVersionFields(string $app): array
    {
        return [
            "app.{$app}_min_version" => ['label' => __('Minimum version'), 'type' => 'string', 'rules' => ['required', self::VERSION],
                'hint' => __('For example 1.2.0. Keep 1.0.0 to allow every version.')],
            "app.{$app}_store_url_android" => ['label' => __('Google Play link'), 'type' => 'string', 'input' => 'url', 'rules' => ['nullable', 'url:https', 'max:255']],
            "app.{$app}_store_url_ios" => ['label' => __('App Store link'), 'type' => 'string', 'input' => 'url', 'rules' => ['nullable', 'url:https', 'max:255']],
        ];
    }
}
