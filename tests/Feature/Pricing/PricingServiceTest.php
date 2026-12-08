<?php

namespace Tests\Feature\Pricing;

use App\Enums\ServiceType;
use App\Exceptions\ApiException;
use App\Models\FarePlan;
use App\Models\PromoCode;
use App\Models\SurgeSetting;
use App\Services\Pricing\FareBreakdown;
use App\Services\Pricing\FareInput;
use App\Services\Pricing\PricingService;
use Carbon\CarbonImmutable;

/** The pricing formula, verified line by line against hand calculations. */
class PricingServiceTest extends PricingTestCase
{
    private function price(array $overrides = []): FareBreakdown
    {
        return app(PricingService::class)->calculate(new FareInput(...$overrides + [
            'vehicleType' => $this->economy,
            'service' => ServiceType::Ride,
            'distanceKm' => 10.0,
            'durationMin' => 20,
            'at' => CarbonImmutable::parse('2026-09-23 14:00', 'America/New_York'), // Wednesday afternoon, no surge rules
            'pickupZone' => $this->zone,
        ]));
    }

    public function test_city_ride_formula(): void
    {
        $fare = $this->price();

        // base 2 + (10 − 1) × 1 + 20 × 0.20 = 15.00 ; + booking 1 = 16.00 ; tax 10% = 1.60 ; total 17.60
        $this->assertSame(2.0, $fare->baseFare);
        $this->assertSame(9.0, $fare->distanceFare);
        $this->assertSame(4.0, $fare->timeFare);
        $this->assertSame(16.0, $fare->subtotal);
        $this->assertSame(1.6, $fare->tax);
        $this->assertSame(17.6, $fare->total);
        // Commission on the 15.00 trip fare only
        $this->assertSame(3.0, $fare->commission);
        $this->assertSame(12.0, $fare->driverEarning);
        $this->assertSame($this->ridePlan->id, $fare->farePlanId);
    }

    public function test_minimum_fare_tops_up_short_trips(): void
    {
        $fare = $this->price(['distanceKm' => 0.5, 'durationMin' => 2]); // 2 + 0 + 0.40 = 2.40 < 5

        $this->assertSame(2.6, $fare->minimumFareAdjustment);
        $this->assertSame(6.0, $fare->subtotal); // 5 + booking 1
        $this->assertSame(1.0, $fare->commission); // 20% of the 5.00 minimum
    }

    public function test_waiting_charge_after_free_minutes_and_not_surged(): void
    {
        $this->assertSame(1.0, $this->price(['waitingMin' => 5])->waitingCharge); // (5 − 3) × 0.50
        $this->assertSame(0.0, $this->price(['waitingMin' => 3])->waitingCharge);

        $surged = $this->price(['waitingMin' => 5, 'lockedSurgeMultiplier' => 2.0]);
        $this->assertSame(15.0, $surged->surgeAmount); // only the 15.00 trip charge doubles
        $this->assertSame(1.0, $surged->waitingCharge);
    }

    public function test_tolls_pass_through_untaxed_to_driver(): void
    {
        $fare = $this->price(['tolls' => 6.5]);

        $this->assertSame(1.6, $fare->tax);           // unchanged
        $this->assertSame(24.1, $fare->total);        // 17.60 + 6.50
        $this->assertSame(18.5, $fare->driverEarning); // 12.00 + 6.50
    }

    public function test_promo_is_platform_funded(): void
    {
        $promo = PromoCode::create(['code' => 'HALF', 'title' => 'Half', 'discount_type' => 'percentage', 'discount_value' => 50, 'max_discount' => 5]);

        $fare = $this->price(['promo' => $promo]);

        $this->assertSame(5.0, $fare->discount);        // 50% of 16 = 8, capped at 5
        $this->assertSame(1.1, $fare->tax);             // 10% of (16 − 5)
        $this->assertSame(12.1, $fare->total);
        $this->assertSame(12.0, $fare->driverEarning);  // driver unaffected
        $this->assertSame('HALF', $fare->promoCode);
    }

    public function test_airport_fee_for_pickup_or_drop_in_airport_zone(): void
    {
        $this->assertSame(5.0, $this->price(['dropZone' => $this->airport])->airportFee);
        $this->assertSame(0.0, $this->price()->airportFee);
    }

    public function test_peak_hour_surge_uses_city_local_time(): void
    {
        SurgeSetting::create(['name' => 'Evening', 'type' => 'peak_hour', 'multiplier' => 1.5, 'days_of_week' => [3], 'start_time' => '17:00:00', 'end_time' => '19:00:00']);

        // 18:00 New York = 22:00 UTC – inside the window in local time.
        $fare = $this->price(['at' => CarbonImmutable::parse('2026-09-23 22:00', 'UTC')]);
        $this->assertSame(1.5, $fare->surgeMultiplier);
        $this->assertSame(7.5, $fare->surgeAmount);
        $this->assertSame('Evening', $fare->surgeRule);

        // 18:00 UTC = 14:00 New York – outside.
        $this->assertSame(1.0, $this->price(['at' => CarbonImmutable::parse('2026-09-23 18:00', 'UTC')])->surgeMultiplier);
    }

    public function test_highest_rule_wins_and_cap_applies(): void
    {
        config(['ridex.surge.max_multiplier' => 2.0]);
        $at = CarbonImmutable::parse('2026-12-31 23:30', 'America/New_York');
        SurgeSetting::create(['name' => 'Low', 'type' => 'manual', 'multiplier' => 1.2, 'starts_at' => $at->subHour(), 'ends_at' => $at->addHour()]);
        SurgeSetting::create(['name' => 'NYE', 'type' => 'manual', 'multiplier' => 2.8, 'starts_at' => $at->subHour(), 'ends_at' => $at->addHour()]);

        $fare = $this->price(['at' => $at]);
        $this->assertSame(2.0, $fare->surgeMultiplier);
        $this->assertSame('NYE', $fare->surgeRule);
    }

    public function test_overnight_window(): void
    {
        SurgeSetting::create(['name' => 'Late', 'type' => 'peak_hour', 'multiplier' => 1.3, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'start_time' => '23:00:00', 'end_time' => '03:00:00']);

        $this->assertSame(1.3, $this->price(['at' => CarbonImmutable::parse('2026-09-23 01:30', 'America/New_York')])->surgeMultiplier);
        $this->assertSame(1.3, $this->price(['at' => CarbonImmutable::parse('2026-09-23 23:30', 'America/New_York')])->surgeMultiplier);
        $this->assertSame(1.0, $this->price(['at' => CarbonImmutable::parse('2026-09-23 12:00', 'America/New_York')])->surgeMultiplier);
    }

    public function test_surge_disabled_globally(): void
    {
        config(['ridex.surge.enabled' => false]);
        SurgeSetting::create(['name' => 'Always', 'type' => 'peak_hour', 'multiplier' => 2, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'start_time' => '00:00:00', 'end_time' => '23:59:59']);

        $this->assertSame(1.0, $this->price()->surgeMultiplier);
    }

    public function test_locked_multiplier_ignores_current_rules(): void
    {
        SurgeSetting::create(['name' => 'Always', 'type' => 'peak_hour', 'multiplier' => 2, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'start_time' => '00:00:00', 'end_time' => '23:59:59']);

        $this->assertSame(1.2, $this->price(['lockedSurgeMultiplier' => 1.2])->surgeMultiplier);
    }

    public function test_zone_plan_overrides_default(): void
    {
        FarePlan::create(['vehicle_type_id' => $this->economy->id, 'zone_id' => $this->zone->id, 'service_type' => 'ride',
            'base_fare' => 10, 'per_km' => 0, 'per_minute' => 0, 'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0]);

        $this->assertSame(10.0, $this->price()->total);
        $this->assertSame(17.6, $this->price(['pickupZone' => null])->total); // outside → default plan
    }

    public function test_rental_package_and_overage(): void
    {
        FarePlan::create(['vehicle_type_id' => $this->economy->id, 'service_type' => 'rental', 'base_fare' => 0, 'per_km' => 1, 'per_minute' => 0.2,
            'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0,
            'rental_packages' => [['hours' => 2, 'km' => 20, 'price' => 40, 'extra_km' => 1.5, 'extra_minute' => 0.25]]]);

        $estimate = $this->price(['service' => ServiceType::Rental, 'distanceKm' => 0, 'durationMin' => 0, 'rentalHours' => 2]);
        $this->assertSame(40.0, $estimate->total);

        // Actual usage: 30 km (10 over) and 150 min (30 over)
        $final = $this->price(['service' => ServiceType::Rental, 'distanceKm' => 30, 'durationMin' => 150, 'rentalHours' => 2]);
        $this->assertSame(15.0, $final->distanceFare);
        $this->assertSame(7.5, $final->timeFare);
        $this->assertSame(62.5, $final->total);

        $this->expectException(ApiException::class);
        $this->price(['service' => ServiceType::Rental, 'distanceKm' => 0, 'durationMin' => 0, 'rentalHours' => 5]);
    }

    public function test_rentals_are_never_surged(): void
    {
        FarePlan::create(['vehicle_type_id' => $this->economy->id, 'service_type' => 'rental', 'base_fare' => 0, 'per_km' => 0, 'per_minute' => 0,
            'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0, 'rental_packages' => [['hours' => 1, 'km' => 10, 'price' => 20, 'extra_km' => 1, 'extra_minute' => 0.1]]]);
        SurgeSetting::create(['name' => 'Always', 'type' => 'peak_hour', 'multiplier' => 2, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'start_time' => '00:00:00', 'end_time' => '23:59:59']);

        $this->assertSame(20.0, $this->price(['service' => ServiceType::Rental, 'distanceKm' => 0, 'durationMin' => 0, 'rentalHours' => 1])->total);
    }

    public function test_outstation_one_way_and_round_trip(): void
    {
        FarePlan::create(['vehicle_type_id' => $this->economy->id, 'service_type' => 'outstation', 'base_fare' => 5, 'per_km' => 1, 'per_minute' => 0,
            'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0,
            'outstation_settings' => ['per_km_one_way' => 1.0, 'per_km_round_trip' => 0.8, 'driver_allowance_per_day' => 20, 'night_charge' => 10, 'min_km_per_day' => 250]]);
        $day = CarbonImmutable::parse('2026-09-23 10:00', 'America/New_York');
        $o = fn (array $x) => $this->price($x + ['service' => ServiceType::Outstation, 'distanceKm' => 100, 'durationMin' => 120, 'at' => $day]);

        // One way: 5 + 100 × 1.0 + 20 allowance = 125
        $this->assertSame(125.0, $o([])->total);
        // Round trip, 1 day: billable max(200, 250) = 250 × 0.8 = 200 ; + 5 + 20 = 225
        $this->assertSame(225.0, $o(['roundTrip' => true])->total);
        // Round trip, 2 days: max(200, 500) = 500 × 0.8 = 400 ; + 5 + 40 = 445
        $this->assertSame(445.0, $o(['roundTrip' => true, 'outstationDays' => 2])->total);
        // Night start (23:00 local) adds the night charge
        $this->assertSame(135.0, $o(['at' => CarbonImmutable::parse('2026-09-23 23:00', 'America/New_York')])->total);
    }

    public function test_fixed_commission_never_exceeds_fare(): void
    {
        $this->ridePlan->update(['commission_type' => 'fixed', 'commission_value' => 100]);

        $fare = $this->price();
        $this->assertSame(15.0, $fare->commission);
        $this->assertSame(0.0, $fare->driverEarning);
    }

    public function test_items_add_up_to_total(): void
    {
        $promo = PromoCode::create(['code' => 'P', 'title' => 'P', 'discount_type' => 'fixed', 'discount_value' => 3.33]);
        $fare = $this->price(['distanceKm' => 7.77, 'durationMin' => 13, 'waitingMin' => 7, 'tolls' => 2.22, 'dropZone' => $this->airport, 'promo' => $promo, 'lockedSurgeMultiplier' => 1.37]);

        $sum = round(array_sum(array_column($fare->toRiderArray()['items'], 'amount')), 2);
        $this->assertSame($fare->total, $sum);
    }

    public function test_no_plan_for_service_throws(): void
    {
        try {
            $this->price(['service' => ServiceType::Outstation]);
            $this->fail('Expected no_fare_plan');
        } catch (ApiException $e) {
            $this->assertSame('no_fare_plan', $e->errorCode);
        }
    }
}
