<?php

namespace Tests\Unit;

use App\Support\Currencies;
use Tests\TestCase;

class CurrenciesTest extends TestCase
{
    /** The currency.symbol setting's limit. */
    private const SYMBOL_MAX_LENGTH = 8;

    public function test_every_currency_has_a_name_and_its_code_among_its_symbols(): void
    {
        foreach (Currencies::ALL as $code => [$name, $symbols]) {
            $this->assertMatchesRegularExpression('/^[A-Z]{3}$/', $code);
            $this->assertNotSame('', $name, $code);
            $this->assertContains($code, $symbols, $code);
            $this->assertSame(array_values(array_unique($symbols)), $symbols, "{$code} lists a symbol twice");
            foreach ($symbols as $symbol) {
                $this->assertLessThanOrEqual(self::SYMBOL_MAX_LENGTH, mb_strlen($symbol), "{$code}: {$symbol}");
            }
        }
    }

    public function test_options_are_by_code_and_the_usual_symbol_comes_first(): void
    {
        $this->assertSame(['AED' => 'AED — United Arab Emirates Dirham', 'AFN' => 'AFN — Afghan Afghani'], array_slice(Currencies::options(), 0, 2, true));
        $this->assertSame(['৳' => '৳', 'BDT' => 'BDT'], Currencies::symbolOptions()['BDT']);
        $this->assertSame(['$', 'US$', 'USD'], array_keys(Currencies::symbolOptions()['USD']));
        // Without an English symbol, the one written in its countries (in Latin letters), else the code.
        $this->assertSame(['Ksh', 'S/', 'AED'], [Currencies::ALL['KES'][1][0], Currencies::ALL['PEN'][1][0], Currencies::ALL['AED'][1][0]]);
        // Croatia and Bulgaria use the euro now.
        $this->assertArrayNotHasKey('HRK', Currencies::ALL);
        $this->assertArrayNotHasKey('BGN', Currencies::ALL);
    }
}
