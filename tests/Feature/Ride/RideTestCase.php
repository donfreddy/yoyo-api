<?php

namespace Tests\Feature\Ride;

use App\Models\Driver;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Pricing\PricingTestCase;

/** Pickup at Times Square inside the fixture zone; 0.01° latitude ≈ 1.1 km. */
abstract class RideTestCase extends PricingTestCase
{
    protected const PICKUP = ['lat' => 40.758, 'lng' => -73.9855];

    protected const DROP = ['lat' => 40.7069, 'lng' => -74.0113];

    protected User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // timeout/retry jobs are asserted, then driven explicitly
        config([
            'services.google_maps.server_key' => null,
            'ridex.dispatch.mode' => 'sequential',
            'ridex.dispatch.search_radius_km' => 5,
            'ridex.dispatch.radius_step_km' => 2.5,
            'ridex.dispatch.max_search_radius_km' => 10,
            'ridex.dispatch.max_rounds' => 3,
            'ridex.dispatch.max_total_seconds' => 180,
            'ridex.dispatch.request_timeout_seconds' => 20,
            'ridex.ride.otp_enabled' => true,
        ]);
        $this->rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000001', 'name' => 'Rita', 'phone_verified_at' => now()]);
    }

    /** Approved, online Economy driver $kmNorth of the pickup. */
    protected function onlineDriver(float $kmNorth, array $driverAttributes = [], array $vehicleAttributes = []): Driver
    {
        static $n = 100;
        $n++;
        $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '555000'.$n, 'name' => "Driver {$n}"]);
        $driver = $user->driver()->create(['approval_status' => 'approved']);
        $vehicle = $driver->vehicles()->create($vehicleAttributes + [
            'vehicle_type_id' => $this->economy->id, 'make' => 'Toyota', 'model' => 'Prius', 'plate_number' => "P{$n}", 'status' => 'approved', 'is_default' => true,
        ]);
        $driver->forceFill($driverAttributes + [
            'current_vehicle_id' => $vehicle->id, 'is_online' => true, 'is_on_trip' => false,
            'current_lat' => self::PICKUP['lat'] + $kmNorth / 111, 'current_lng' => self::PICKUP['lng'], 'location_updated_at' => now(),
        ])->save();

        return $driver->fresh();
    }

    protected function quote(array $trip = []): string
    {
        $this->actingAsUser($this->rider);

        return $this->api()->postJson('/api/v1/rider/fare-estimate', $trip + ['ride_type' => 'instant', 'pickup' => self::PICKUP, 'drop' => self::DROP])
            ->assertOk()->json('data.options.0.quote_id');
    }

    protected function book(array $trip = [], array $booking = []): Ride
    {
        $uuid = $this->api()->postJson('/api/v1/rider/rides', $booking + [
            'quote_id' => $this->quote($trip), 'payment_method' => 'cash', 'pickup_address' => 'Times Square', 'drop_address' => 'Wall St',
        ])->assertCreated()->json('data.uuid');

        return Ride::firstWhere('uuid', $uuid);
    }

    protected function actingAsDriver(Driver $driver): static
    {
        return $this->actingAsUser($driver->user);
    }

    /** Books a ride and has $driver accept its offer. */
    protected function acceptRide(Driver $driver, array $trip = [], array $booking = []): Ride
    {
        $ride = $this->book($trip, $booking);
        $offer = $ride->requests()->pending()->firstOrFail();

        $this->actingAsDriver($driver);
        $this->api()->postJson("/api/v1/driver/ride-requests/{$offer->id}/accept")->assertOk();

        return $ride->fresh();
    }

    /** Drives the whole trip through the driver API at the upfront price. */
    protected function completeRide(Driver $driver, array $trip = [], array $booking = []): Ride
    {
        $ride = $this->acceptRide($driver, $trip, $booking);
        $this->arriveAtPickup($driver, $ride);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => $ride->estimated_distance_km])->assertOk();

        return $ride->fresh();
    }

    protected function arriveAtPickup(Driver $driver, Ride $ride): void
    {
        $driver->update(['current_lat' => self::PICKUP['lat'], 'current_lng' => self::PICKUP['lng'], 'location_updated_at' => now()]);
        $this->actingAsDriver($driver);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived")->assertOk();
    }
}
