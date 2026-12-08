<?php

use App\Models\Setting;
use App\Support\PhoneCountries;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The default phone country is now a country, not a bare dialling code that several countries can share (+1).
// A saved code becomes the first of your countries (Zones → Countries) using it, else the code's main country.
return new class extends Migration
{
    private const CODE_KEY = 'localization.default_country_code';

    private const COUNTRY_KEY = 'localization.default_country';

    public function up(): void
    {
        $code = Setting::firstWhere('key', self::CODE_KEY)?->typedValue();
        $iso2 = DB::table('countries')->where('phone_code', $code)->orderBy('id')->value('iso2') ?? PhoneCountries::mainCountry($code);
        if ($iso2 !== null && ! Setting::where('key', self::COUNTRY_KEY)->exists()) {
            Setting::setValue(self::COUNTRY_KEY, $iso2, 'localization', isPublic: true);
        }
        DB::table('settings')->where('key', self::CODE_KEY)->delete();
        Setting::flushCache();
    }

    public function down(): void
    {
        $code = PhoneCountries::callingCode(Setting::firstWhere('key', self::COUNTRY_KEY)?->typedValue());
        if ($code !== null) {
            Setting::setValue(self::CODE_KEY, $code, 'localization', isPublic: true);
        }
        DB::table('settings')->where('key', self::COUNTRY_KEY)->delete();
        Setting::flushCache();
    }
};
