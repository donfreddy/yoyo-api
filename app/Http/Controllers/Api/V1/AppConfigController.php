<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Language;
use App\Models\Setting;
use App\Models\VehicleType;
use App\Support\PhoneCountries;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/config – first call on app launch. Delivers branding, currency, languages,
 * feature flags and public keys so admin-panel rebrands apply without a new app build.
 */
class AppConfigController extends ApiController
{
    /** No sign-in needed: branding, currency, languages, phone country, active vehicle types, code lengths and every public setting. */
    public function __invoke(): JsonResponse
    {
        $settings = Setting::publicSettings();
        // Digits in a texted sign-in code (OTP_LENGTH): the apps draw one box per digit.
        $settings['auth']['otp_length'] = (int) config('ridex.auth.otp_length');
        // Digits in the ride PIN the rider gives the driver at pickup: the driver app draws one box per digit.
        $settings['ride']['otp_length'] = (int) setting('ride.otp_length');
        $phoneCountry = setting('localization.default_country');

        return $this->success([
            'branding' => array_merge([
                'app_name' => setting('branding.app_name'),
                // Uploaded in Admin → Settings, or the bundled public/images/logo.png
                'logo_url' => setting_file_url('branding.logo'),
                'primary_color' => setting('branding.primary_color'),
                'secondary_color' => setting('branding.secondary_color'),
                'support_email' => setting('branding.support_email'),
                'support_phone' => setting('branding.support_phone'),
            ], $settings['branding'] ?? []),
            'currency' => [
                'code' => setting('currency.code'),
                'symbol' => setting('currency.symbol'),
                'position' => setting('currency.position'),
                'decimals' => (int) setting('currency.decimals'),
            ],
            'localization' => [
                'default_language' => setting('localization.default_language'),
                // The phone fields' starting country; its code alone can't tell apart countries sharing one (+1).
                'default_country' => $phoneCountry,
                'default_country_code' => PhoneCountries::callingCode($phoneCountry),
                'distance_unit' => setting('localization.distance_unit'),
                'languages' => Language::active()->get(['code', 'name', 'native_name', 'direction', 'flag', 'is_default']),
            ],
            'vehicle_types' => VehicleType::active()->get(['id', 'name', 'slug', 'description', 'icon', 'image', 'capacity', 'service_types']),
            // Everything else the admin flagged as public (feature flags, map keys, app versions...).
            'settings' => collect($settings)->except(['branding'])->all(),
        ]);
    }
}
