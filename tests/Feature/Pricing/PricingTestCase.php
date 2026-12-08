<?php

namespace Tests\Feature\Pricing;

use App\Models\City;
use App\Models\Country;
use App\Models\FarePlan;
use App\Models\VehicleType;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deterministic fixtures (New York city, square + airport zones, round-number "Economy" tariffs)
 * so expected totals are easy to verify by hand.
 */
abstract class PricingTestCase extends TestCase
{
    use RefreshDatabase;

    protected City $city;

    protected Zone $zone;

    protected Zone $airport;

    protected VehicleType $economy;

    protected FarePlan $ridePlan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.surge.enabled' => true, 'ridex.surge.max_multiplier' => 3.0, 'ridex.currency.code' => 'USD', 'ridex.currency.decimals' => 2, 'ridex.pricing.require_zone' => true]);

        $country = Country::create(['name' => 'US', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$', 'timezone' => 'America/New_York']);
        $this->city = City::create(['country_id' => $country->id, 'name' => 'New York', 'latitude' => 40.75, 'longitude' => -73.98, 'timezone' => 'America/New_York']);
        $this->zone = Zone::create(['city_id' => $this->city->id, 'name' => 'City', 'coordinates' => [
            ['lat' => 40.70, 'lng' => -74.05], ['lat' => 40.80, 'lng' => -74.05], ['lat' => 40.80, 'lng' => -73.90], ['lat' => 40.70, 'lng' => -73.90],
        ]]);
        $this->airport = Zone::create(['city_id' => $this->city->id, 'name' => 'Airport', 'is_airport' => true, 'priority' => 10, 'settings' => ['airport_fee' => 5],
            'coordinates' => [['lat' => 40.62, 'lng' => -73.82], ['lat' => 40.66, 'lng' => -73.82], ['lat' => 40.66, 'lng' => -73.75], ['lat' => 40.62, 'lng' => -73.75]]]);

        $this->economy = VehicleType::create(['name' => 'Economy', 'slug' => 'economy', 'service_types' => ['ride', 'rental', 'outstation']]);
        $this->ridePlan = FarePlan::create([
            'vehicle_type_id' => $this->economy->id, 'service_type' => 'ride',
            'base_fare' => 2.00, 'base_distance_km' => 1, 'per_km' => 1.00, 'per_minute' => 0.20,
            'minimum_fare' => 5.00, 'booking_fee' => 1.00, 'tax_percent' => 10,
            'free_waiting_minutes' => 3, 'waiting_charge_per_minute' => 0.50,
            'commission_type' => 'percentage', 'commission_value' => 20,
        ]);
    }
}
