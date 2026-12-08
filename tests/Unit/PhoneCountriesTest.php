<?php

namespace Tests\Unit;

use App\Support\PhoneCountries;
use Tests\TestCase;

class PhoneCountriesTest extends TestCase
{
    /** The apps' copy (with names in every app language), shipped next to the backend in the package. */
    private const APPS_LIST = '../ridex_rider/packages/ridex_core/lib/src/localization/phone_countries.dart';

    public function test_the_list_matches_the_apps_list_in_the_same_order(): void
    {
        if (! is_file($path = base_path(self::APPS_LIST))) {
            $this->markTestSkipped('The rider app is not next to the backend.');
        }
        preg_match_all("/PhoneCountry\(\s*'([A-Z]{2})',\s*'(\+\d{1,4})',\s*\[\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($path), $matches, PREG_SET_ORDER);

        $apps = [];
        foreach ($matches as [, $iso2, $code, $englishName]) {
            $apps[$iso2] = [$code, stripslashes($englishName)];
        }

        $this->assertSame($apps, PhoneCountries::ALL);
    }

    public function test_options_are_by_name_and_a_shared_code_belongs_to_its_main_country(): void
    {
        $this->assertSame(['AF' => 'Afghanistan (+93)', 'AX' => 'Åland Islands (+358)'], array_slice(PhoneCountries::options(), 0, 2, true));
        $this->assertSame('+880', PhoneCountries::callingCode('BD'));
        $this->assertNull(PhoneCountries::callingCode('XX'));
        $this->assertSame('US', PhoneCountries::mainCountry('+1'));
        $this->assertNull(PhoneCountries::mainCountry('+999'));
    }
}
