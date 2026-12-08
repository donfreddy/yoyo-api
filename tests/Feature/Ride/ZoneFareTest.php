<?php

namespace Tests\Feature\Ride;

use App\Models\SurgeSetting;
use App\Models\VehicleType;
use App\Models\ZoneFare;

class ZoneFareTest extends RideTestCase
{
    private const AIRPORT_POINT = ['lat' => 40.64, 'lng' => -73.78];

    private function estimate(array $pickup, array $drop): array
    {
        $this->actingAsUser($this->rider);

        return $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'instant', 'pickup' => $pickup, 'drop' => $drop])
            ->assertOk()->json('data.options.0.fare');
    }

    public function test_a_fixed_fare_replaces_the_distance_and_time_charge_both_ways(): void
    {
        ZoneFare::create(['pickup_zone_id' => $this->zone->id, 'drop_zone_id' => $this->airport->id, 'amount' => 30, 'both_ways' => true]);

        $there = $this->estimate(self::PICKUP, self::AIRPORT_POINT);
        $items = collect($there['items'])->keyBy('key');
        $this->assertSame(30.0, (float) $items['package_fare']['amount']);
        $this->assertSame('Fixed fare', $items['package_fare']['label']);
        $this->assertFalse($items->has('distance_fare'));
        // 30 + booking fee 1 + airport fee 5, +10% tax.
        $this->assertSame(39.6, (float) $there['total']);

        $back = collect($this->estimate(self::AIRPORT_POINT, self::PICKUP)['items'])->keyBy('key');
        $this->assertSame(30.0, (float) $back['package_fare']['amount']);
    }

    public function test_one_way_type_specific_and_surge_rules(): void
    {
        $premium = VehicleType::create(['name' => 'Premium', 'slug' => 'premium', 'service_types' => ['ride']]);
        ZoneFare::create(['pickup_zone_id' => $this->zone->id, 'drop_zone_id' => $this->airport->id, 'amount' => 30, 'both_ways' => false]);
        ZoneFare::create(['pickup_zone_id' => $this->zone->id, 'drop_zone_id' => $this->airport->id, 'vehicle_type_id' => $this->economy->id, 'amount' => 25, 'both_ways' => false]);
        ZoneFare::create(['pickup_zone_id' => $this->zone->id, 'drop_zone_id' => $this->airport->id, 'vehicle_type_id' => $premium->id, 'amount' => 50, 'is_active' => false]);

        $this->assertSame(25.0, (float) collect($this->estimate(self::PICKUP, self::AIRPORT_POINT)['items'])->firstWhere('key', 'package_fare')['amount']);
        // One way only: the way back is priced by distance.
        $this->assertNull(collect($this->estimate(self::AIRPORT_POINT, self::PICKUP)['items'])->firstWhere('key', 'package_fare'));

        SurgeSetting::create(['name' => 'All day', 'type' => 'manual', 'multiplier' => 2, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_active' => true]);
        $this->assertSame(1.0, (float) $this->estimate(self::PICKUP, self::AIRPORT_POINT)['surge_multiplier']);
        ZoneFare::where('amount', 25)->update(['apply_surge' => true]);
        $this->assertSame(2.0, (float) $this->estimate(self::PICKUP, self::AIRPORT_POINT)['surge_multiplier']);
    }

    public function test_a_booked_ride_keeps_its_fixed_fare_when_the_admin_changes_it(): void
    {
        $fare = ZoneFare::create(['pickup_zone_id' => $this->zone->id, 'drop_zone_id' => $this->airport->id, 'amount' => 30]);
        $driver = $this->onlineDriver(1);
        $ride = $this->acceptRide($driver, ['drop' => self::AIRPORT_POINT]);
        $fare->update(['amount' => 80]);

        $this->arriveAtPickup($driver, $ride);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk();
        // Far off the estimated distance: a distance-priced ride would be re-billed, a fixed fare isn't.
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => $ride->estimated_distance_km * 2])->assertOk();

        $this->assertSame((float) $ride->estimated_fare, (float) $ride->fresh()->total_fare);
    }

    public function test_no_fixed_fare_means_no_change(): void
    {
        $items = collect($this->estimate(self::PICKUP, self::DROP)['items'])->keyBy('key');
        $this->assertTrue($items->has('distance_fare'));
        $this->assertFalse($items->has('package_fare'));
    }
}
