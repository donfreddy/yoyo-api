<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Existing values are never overwritten, so re-seeding is safe. Defaults come from config/ridex.php.
 * Row format: key => [group, type, is_public, is_encrypted, default]
 */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $c = config('ridex');
        $services = config('services');

        $settings = [
            // Branding (white-label) – public: the apps theme themselves from these
            'branding.app_name' => ['branding', 'string', true, false, $c['branding']['app_name']],
            'branding.rider_app_name' => ['branding', 'string', true, false, $c['branding']['rider_app_name']],
            'branding.driver_app_name' => ['branding', 'string', true, false, $c['branding']['driver_app_name']],
            'branding.logo' => ['branding', 'file', false, false, null],
            'branding.favicon' => ['branding', 'file', false, false, null],
            'branding.primary_color' => ['branding', 'string', true, false, $c['branding']['primary_color']],
            'branding.secondary_color' => ['branding', 'string', true, false, $c['branding']['secondary_color']],
            'branding.support_email' => ['branding', 'string', true, false, $c['branding']['support_email']],
            'branding.support_phone' => ['branding', 'string', true, false, $c['branding']['support_phone']],

            // Currency & localization
            'currency.code' => ['currency', 'string', true, false, $c['currency']['code']],
            'currency.symbol' => ['currency', 'string', true, false, $c['currency']['symbol']],
            'currency.position' => ['currency', 'string', true, false, $c['currency']['position']],
            'currency.decimals' => ['currency', 'integer', true, false, $c['currency']['decimals']],
            'localization.default_language' => ['localization', 'string', true, false, $c['localization']['default_language']],
            'localization.default_country' => ['localization', 'string', true, false, $c['localization']['default_country']],
            'localization.distance_unit' => ['localization', 'string', true, false, $c['localization']['distance_unit']],

            // Dispatch engine
            'dispatch.mode' => ['dispatch', 'string', false, false, $c['dispatch']['mode']],
            'dispatch.ranking' => ['dispatch', 'string', false, false, $c['dispatch']['ranking']],
            'dispatch.weight_distance' => ['dispatch', 'integer', false, false, $c['dispatch']['weight_distance']],
            'dispatch.weight_idle' => ['dispatch', 'integer', false, false, $c['dispatch']['weight_idle']],
            'dispatch.weight_rating' => ['dispatch', 'integer', false, false, $c['dispatch']['weight_rating']],
            'dispatch.weight_acceptance' => ['dispatch', 'integer', false, false, $c['dispatch']['weight_acceptance']],
            'dispatch.log_decisions' => ['dispatch', 'boolean', false, false, $c['dispatch']['log_decisions']],
            'dispatch.search_radius_km' => ['dispatch', 'float', false, false, $c['dispatch']['search_radius_km']],
            'dispatch.max_search_radius_km' => ['dispatch', 'float', false, false, $c['dispatch']['max_search_radius_km']],
            'dispatch.radius_step_km' => ['dispatch', 'float', false, false, $c['dispatch']['radius_step_km']],
            'dispatch.request_timeout_seconds' => ['dispatch', 'integer', true, false, $c['dispatch']['request_timeout_seconds']],
            'dispatch.broadcast_batch_size' => ['dispatch', 'integer', false, false, $c['dispatch']['broadcast_batch_size']],
            'dispatch.max_rounds' => ['dispatch', 'integer', false, false, $c['dispatch']['max_rounds']],
            'dispatch.max_total_seconds' => ['dispatch', 'integer', false, false, $c['dispatch']['max_total_seconds']],
            'dispatch.location_stale_seconds' => ['dispatch', 'integer', false, false, $c['dispatch']['location_stale_seconds']],
            'dispatch.scheduled_lead_minutes' => ['dispatch', 'integer', false, false, $c['dispatch']['scheduled_lead_minutes']],
            'dispatch.scheduled_expire_minutes' => ['dispatch', 'integer', false, false, $c['dispatch']['scheduled_expire_minutes']],
            'dispatch.destination_mode' => ['dispatch', 'boolean', false, false, $c['dispatch']['destination_mode']],
            'dispatch.destination_daily_limit' => ['dispatch', 'integer', false, false, $c['dispatch']['destination_daily_limit']],

            // Rides & surge
            'ride.otp_enabled' => ['ride', 'boolean', true, false, $c['ride']['otp_enabled']],
            'ride.otp_length' => ['ride', 'integer', false, false, $c['ride']['otp_length']],
            'ride.max_stops' => ['ride', 'integer', true, false, $c['ride']['max_stops']],
            'ride.booking_prefix' => ['ride', 'string', false, false, $c['ride']['booking_prefix']],
            'ride.max_luggage' => ['ride', 'integer', true, false, $c['ride']['max_luggage']],
            'ride.max_scheduled_per_rider' => ['ride', 'integer', false, false, $c['ride']['max_scheduled_per_rider']],
            'ride.waiting_rounding' => ['ride', 'string', true, false, $c['ride']['waiting_rounding']],
            'no_show.rider_fee_mode' => ['no_show', 'string', false, false, $c['no_show']['rider_fee_mode']],
            'no_show.rider_fee' => ['no_show', 'float', false, false, $c['no_show']['rider_fee']],
            'no_show.rider_min_wait_minutes' => ['no_show', 'integer', true, false, $c['no_show']['rider_min_wait_minutes']],
            'no_show.require_at_pickup' => ['no_show', 'boolean', false, false, $c['no_show']['require_at_pickup']],
            'no_show.driver_reports' => ['no_show', 'boolean', true, false, $c['no_show']['driver_reports']],
            'no_show.driver_wait_minutes' => ['no_show', 'integer', true, false, $c['no_show']['driver_wait_minutes']],
            'no_show.driver_penalty' => ['no_show', 'float', false, false, $c['no_show']['driver_penalty']],
            'ride.scheduled_min_minutes_ahead' => ['ride', 'integer', true, false, $c['ride']['scheduled_min_minutes_ahead']],
            'ride.scheduled_max_days_ahead' => ['ride', 'integer', true, false, $c['ride']['scheduled_max_days_ahead']],
            'surge.enabled' => ['surge', 'boolean', false, false, $c['surge']['enabled']],
            'surge.max_multiplier' => ['surge', 'float', false, false, $c['surge']['max_multiplier']],
            'surge.demand_window_minutes' => ['surge', 'integer', false, false, $c['surge']['demand_window_minutes']],
            'pricing.require_zone' => ['pricing', 'boolean', false, false, $c['pricing']['require_zone']],
            'pricing.quote_ttl_minutes' => ['pricing', 'integer', false, false, $c['pricing']['quote_ttl_minutes']],
            'map.fallback_road_factor' => ['map', 'float', false, false, $c['map']['fallback_road_factor']],
            'map.fallback_speed_kmh' => ['map', 'float', false, false, $c['map']['fallback_speed_kmh']],

            // Wallet & referral
            'wallet.min_topup' => ['wallet', 'float', true, false, $c['wallet']['min_topup']],
            'wallet.max_balance' => ['wallet', 'float', true, false, $c['wallet']['max_balance']],
            'wallet.min_withdrawal' => ['wallet', 'float', true, false, $c['wallet']['min_withdrawal']],
            'wallet.driver_min_balance' => ['wallet', 'float', false, false, $c['wallet']['driver_min_balance']],
            'referral.enabled' => ['referral', 'boolean', true, false, $c['referral']['enabled']],
            'referral.referrer_reward' => ['referral', 'float', true, false, $c['referral']['referrer_reward']],
            'referral.referred_reward' => ['referral', 'float', true, false, $c['referral']['referred_reward']],

            // Feature flags (public – the apps show/hide screens)
            'features.scheduled_rides' => ['features', 'boolean', true, false, $c['features']['scheduled_rides']],
            'features.rental_rides' => ['features', 'boolean', true, false, $c['features']['rental_rides']],
            'features.outstation_rides' => ['features', 'boolean', true, false, $c['features']['outstation_rides']],
            'features.multiple_stops' => ['features', 'boolean', true, false, $c['features']['multiple_stops']],
            'features.book_for_others' => ['features', 'boolean', true, false, $c['features']['book_for_others']],
            'features.passenger_details' => ['features', 'boolean', true, false, $c['features']['passenger_details']],
            'features.in_app_chat' => ['features', 'boolean', true, false, $c['features']['in_app_chat']],
            'features.masked_calling' => ['features', 'boolean', true, false, $c['features']['masked_calling']],
            'features.tips' => ['features', 'boolean', true, false, $c['features']['tips']],

            // App versions (force-update prompt)
            'app.rider_min_version' => ['app', 'string', true, false, '1.0.0'],
            'app.driver_min_version' => ['app', 'string', true, false, '1.0.0'],
            'app.rider_store_url_android' => ['app', 'string', true, false, null],
            'app.rider_store_url_ios' => ['app', 'string', true, false, null],
            'app.driver_store_url_android' => ['app', 'string', true, false, null],
            'app.driver_store_url_ios' => ['app', 'string', true, false, null],

            // Payments (Admin → Payment Configuration) – switches public, gateway secrets encrypted & private
            'payment.cash.enabled' => ['payment', 'boolean', true, false, $c['payment']['cash']['enabled']],
            'payment.wallet.enabled' => ['payment', 'boolean', true, false, $c['payment']['wallet']['enabled']],
            'payment.card.enabled' => ['payment', 'boolean', true, false, $c['payment']['card']['enabled']],
            'payment.online.enabled' => ['payment', 'boolean', true, false, $c['payment']['online']['enabled']],
            'payment.checkout_ttl_minutes' => ['payment', 'integer', false, false, $c['payment']['checkout_ttl_minutes']],
            'payment.max_tip' => ['payment', 'float', false, false, $c['payment']['max_tip']],
            'payment.stripe.enabled' => ['payment', 'boolean', true, false, $c['payment']['stripe']['enabled']],
            'payment.stripe.publishable_key' => ['payment', 'string', true, false, $c['payment']['stripe']['publishable_key']],
            'payment.stripe.secret_key' => ['payment', 'string', false, true, $c['payment']['stripe']['secret_key']],
            'payment.stripe.webhook_secret' => ['payment', 'string', false, true, $c['payment']['stripe']['webhook_secret']],
            'payment.razorpay.enabled' => ['payment', 'boolean', true, false, $c['payment']['razorpay']['enabled']],
            'payment.razorpay.key_id' => ['payment', 'string', true, false, $c['payment']['razorpay']['key_id']],
            'payment.razorpay.key_secret' => ['payment', 'string', false, true, $c['payment']['razorpay']['key_secret']],
            'payment.razorpay.webhook_secret' => ['payment', 'string', false, true, $c['payment']['razorpay']['webhook_secret']],
            'payment.paypal.enabled' => ['payment', 'boolean', true, false, $c['payment']['paypal']['enabled']],
            'payment.paypal.mode' => ['payment', 'string', false, false, $c['payment']['paypal']['mode']],
            'payment.paypal.client_id' => ['payment', 'string', true, false, $c['payment']['paypal']['client_id']],
            'payment.paypal.client_secret' => ['payment', 'string', false, true, $c['payment']['paypal']['client_secret']],
            'payment.paypal.webhook_id' => ['payment', 'string', false, false, $c['payment']['paypal']['webhook_id']],
            'payment.flutterwave.enabled' => ['payment', 'boolean', true, false, $c['payment']['flutterwave']['enabled']],
            'payment.flutterwave.public_key' => ['payment', 'string', true, false, $c['payment']['flutterwave']['public_key']],
            'payment.flutterwave.secret_key' => ['payment', 'string', false, true, $c['payment']['flutterwave']['secret_key']],
            'payment.flutterwave.webhook_hash' => ['payment', 'string', false, true, $c['payment']['flutterwave']['webhook_hash']],
            'payment.bkash.enabled' => ['payment', 'boolean', true, false, $c['payment']['bkash']['enabled']],
            'payment.bkash.mode' => ['payment', 'string', false, false, $c['payment']['bkash']['mode']],
            'payment.bkash.app_key' => ['payment', 'string', false, false, $c['payment']['bkash']['app_key']],
            'payment.bkash.app_secret' => ['payment', 'string', false, true, $c['payment']['bkash']['app_secret']],
            'payment.bkash.username' => ['payment', 'string', false, false, $c['payment']['bkash']['username']],
            'payment.bkash.password' => ['payment', 'string', false, true, $c['payment']['bkash']['password']],

            // Maps & Firebase
            'map.google_api_key_server' => ['map', 'string', false, true, $services['google_maps']['server_key']],
            'map.tile_url' => ['map', 'string', false, false, $c['map']['tile_url']],
            'map.tile_attribution' => ['map', 'string', false, false, $c['map']['tile_attribution']],
            'map.autocomplete_nearby_first' => ['map', 'boolean', false, false, $c['map']['autocomplete_nearby_first']],
            'firebase.project_id' => ['firebase', 'string', true, false, $services['firebase']['project_id']],
            'firebase.database_url' => ['firebase', 'string', true, false, $services['firebase']['database_url']],
            'tracking.location_interval_seconds' => ['tracking', 'integer', true, false, $c['tracking']['location_interval_seconds']],
            'tracking.idle_interval_seconds' => ['tracking', 'integer', true, false, $c['tracking']['idle_interval_seconds']],

            // Safety & in-ride chat – public: the SOS screen dials the emergency number, chat polls at this pace
            'safety.emergency_number' => ['safety', 'string', true, false, $c['safety']['emergency_number']],
            'safety.max_emergency_contacts' => ['safety', 'integer', true, false, $c['safety']['max_emergency_contacts']],
            'safety.sos_repeat_minutes' => ['safety', 'integer', false, false, $c['safety']['sos_repeat_minutes']],
            'security.device_integrity_mode' => ['security', 'string', false, false, $c['security']['device_integrity_mode']],
            'chat.poll_seconds' => ['chat', 'integer', true, false, $c['chat']['poll_seconds']],
            'chat.max_length' => ['chat', 'integer', false, false, $c['chat']['max_length']],
            'support.message_max_length' => ['support', 'integer', false, false, $c['support']['message_max_length']],
            'lost_items.report_window_days' => ['lost_items', 'integer', false, false, $c['lost_items']['report_window_days']],

            // SMS (OTP) – Twilio
            // Public so the apps know whether to run Firebase Phone Auth or call /auth/otp/send
            'auth.otp_provider' => ['auth', 'string', true, false, $c['auth']['otp_provider']],
            'auth.social_google_enabled' => ['auth', 'boolean', true, false, $c['auth']['social_google_enabled']],
            'auth.social_apple_enabled' => ['auth', 'boolean', true, false, $c['auth']['social_apple_enabled']],
            'sms.twilio.sid' => ['sms', 'string', false, true, $services['twilio']['sid']],
            'sms.twilio.token' => ['sms', 'string', false, true, $services['twilio']['token']],
            'sms.twilio.from' => ['sms', 'string', false, false, $services['twilio']['from']],
        ];

        foreach ($settings as $key => [$group, $type, $isPublic, $encrypted, $default]) {
            if (Setting::where('key', $key)->exists()) {
                continue; // keep admin-customised values
            }
            $setting = new Setting(['key' => $key, 'group' => $group, 'type' => $type, 'is_public' => $isPublic, 'is_encrypted' => $encrypted]);
            $setting->value = $setting->serialize($default);
            $setting->save();
        }
    }
}
