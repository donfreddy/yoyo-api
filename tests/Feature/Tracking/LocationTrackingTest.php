<?php

namespace Tests\Feature\Tracking;

use App\Enums\RideStatus;
use App\Events\DriverLocationUpdated;
use App\Models\Driver;
use App\Models\Ride;
use App\Services\Dispatch\DispatchService;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Ride\RideTestCase;

class LocationTrackingTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->onlineDriver(1);
        $this->actingAsDriver($this->driver);
    }

    private function ping(array $payload)
    {
        return $this->api()->postJson('/api/v1/driver/location', $payload);
    }

    public function test_single_fix_updates_position_and_zone(): void
    {
        $this->travel(2)->minutes(); // ~2 km from the stored fix: plausible after 2 minutes
        $this->ping(['lat' => 40.75, 'lng' => -73.99, 'heading' => 90])->assertOk()->assertJsonPath('data.accepted', 1);

        $driver = $this->driver->fresh();
        $this->assertSame(40.75, $driver->current_lat);
        $this->assertSame(90, $driver->heading);
        $this->assertSame($this->zone->id, $driver->zone_id);
    }

    public function test_batch_is_sorted_and_stale_or_teleporting_points_are_dropped(): void
    {
        $this->travel(1)->minutes();
        $base = now();

        $this->ping(['points' => [
            ['lat' => 40.7700, 'lng' => -73.9855, 'recorded_at' => $base->copy()->subSeconds(10)->toIso8601String()],
            ['lat' => 40.7690, 'lng' => -73.9855, 'recorded_at' => $base->copy()->subSeconds(20)->toIso8601String()],
            ['lat' => 41.9000, 'lng' => -73.9855, 'recorded_at' => $base->copy()->subSeconds(5)->toIso8601String()], // 125 km in 5 s
            ['lat' => 40.7690, 'lng' => -73.9855, 'recorded_at' => $base->copy()->subHours(2)->toIso8601String()],   // older than stored
        ]])->assertOk()->assertJsonPath('data.accepted', 2);

        $this->assertSame(40.77, $this->driver->fresh()->current_lat);
    }

    public function test_mock_location_is_rejected_and_flagged(): void
    {
        $this->ping(['lat' => 40.75, 'lng' => -73.99, 'is_mock' => true])->assertStatus(422)->assertJsonPath('error_code', 'mock_location');

        $this->assertSame(1, $this->driver->fresh()->gps_spoof_flags);
        $this->assertDatabaseHas('activity_logs', ['action' => 'gps_spoof', 'subject_id' => $this->driver->id]);
    }

    public function test_mock_location_is_accepted_when_blocking_is_disabled(): void
    {
        config(['ridex.tracking.block_mock_locations' => false]);
        $this->travel(2)->minutes();

        $this->ping(['lat' => 40.75, 'lng' => -73.99, 'is_mock' => true])->assertOk()->assertJsonPath('data.accepted', 1);

        $this->assertSame(0, $this->driver->fresh()->gps_spoof_flags);
    }

    public function test_validation(): void
    {
        $this->ping(['lat' => 95])->assertJsonValidationErrors(['lat', 'lng']);
        $this->ping(['points' => array_fill(0, 51, ['lat' => 1, 'lng' => 1])])->assertJsonValidationErrors('points');
    }

    public function test_trail_is_recorded_during_trip_and_bills_the_real_distance(): void
    {
        Event::fake([DriverLocationUpdated::class]);
        $ride = $this->startedRide();

        // Drive ~12 km north in 13 pings (0.01° ≈ 1.11 km), every 30 s.
        for ($i = 1; $i <= 13; $i++) {
            $this->travel(30)->seconds();
            $this->ping(['lat' => self::PICKUP['lat'] + $i * 0.009, 'lng' => self::PICKUP['lng']])->assertOk();
        }
        Event::assertDispatched(DriverLocationUpdated::class);

        $this->assertSame(13, $ride->locations()->count());
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => 3])->assertOk();

        $ride->refresh();
        $this->assertEqualsWithDelta(12 * 1.0, $ride->actual_distance_km, 0.3); // trail wins over the 3 km claim
        $this->assertDatabaseHas('ride_status_logs', ['ride_id' => $ride->id, 'to_status' => 'completed', 'note' => "Distance from GPS trail: {$ride->actual_distance_km} km"]);
    }

    public function test_sparse_trail_falls_back_to_reported_distance(): void
    {
        $ride = $this->startedRide();
        $this->travel(30)->seconds();
        $this->ping(['lat' => self::PICKUP['lat'] + 0.01, 'lng' => self::PICKUP['lng']]);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => 8])->assertOk();

        $this->assertEquals(8, $ride->fresh()->actual_distance_km);
    }

    public function test_points_outside_a_trip_are_not_stored_in_any_trail(): void
    {
        $this->ping(['lat' => 40.75, 'lng' => -73.99])->assertOk();

        $this->assertDatabaseCount('ride_locations', 0);
    }

    private function startedRide(): Ride
    {
        $this->driver->update(['current_lat' => self::PICKUP['lat'], 'current_lng' => self::PICKUP['lng'], 'location_updated_at' => now()]);
        $ride = $this->book();
        app(DispatchService::class)->accept($ride->requests()->pending()->firstOrFail(), $this->driver->fresh());
        Ride::whereKey($ride->id)->update(['status' => RideStatus::Started, 'started_at' => now(), 'arrived_at' => now()]);
        $this->actingAsDriver($this->driver);

        return $ride->fresh();
    }
}
