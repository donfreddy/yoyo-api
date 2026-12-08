<?php

namespace Tests\Feature\Ride;

use App\Enums\RideStatus;
use App\Models\Driver;
use App\Models\PromoCode;
use App\Models\Ride;
use App\Models\Setting;

class TripFlowTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->onlineDriver(1);
    }

    /** Book, then accept through the driver API. */
    private function acceptedRide(array $trip = [], array $booking = []): Ride
    {
        $ride = $this->book($trip, $booking);
        $offer = $ride->requests()->pending()->firstOrFail();

        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/ride-requests/current')
            ->assertOk()->assertJsonPath('data.id', $offer->id)->assertJsonPath('data.timeout_seconds', 20)
            ->assertJsonPath('data.ride.pickup.address', 'Times Square');
        $this->api()->postJson("/api/v1/driver/ride-requests/{$offer->id}/accept")
            ->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonMissingPath('data.otp');

        return $ride->fresh();
    }

    public function test_the_ride_request_shows_the_riders_name_rating_and_photo(): void
    {
        $this->rider->update(['avatar' => 'avatars/rita.jpg']);
        $this->book();

        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/ride-requests/current')->assertOk()
            ->assertJsonPath('data.ride.rider.name', 'Rita')
            ->assertJsonPath('data.ride.rider.rating', 5)
            ->assertJsonPath('data.ride.rider.avatar_url', $this->rider->fresh()->avatar_url);
    }

    public function test_the_time_to_accept_set_in_the_admin_panel_is_the_drivers_countdown(): void
    {
        Setting::updateOrCreate(['key' => 'dispatch.request_timeout_seconds'], ['group' => 'dispatch', 'value' => 45, 'type' => 'integer']);
        Setting::flushCache();

        $offer = $this->book()->requests()->pending()->firstOrFail();

        $this->assertEqualsWithDelta(now()->addSeconds(45)->timestamp, $offer->expires_at->timestamp, 1);
        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/ride-requests/current')->assertOk()->assertJsonPath('data.timeout_seconds', 45);
    }

    public function test_the_driver_app_knows_how_many_digits_the_ride_pin_has(): void
    {
        Setting::updateOrCreate(['key' => 'ride.otp_length'], ['group' => 'ride', 'value' => 6, 'type' => 'integer']);
        Setting::flushCache();

        $this->assertSame(6, $this->getJson('/api/v1/config')->assertOk()->json('data.settings.ride.otp_length'));
        $this->assertSame(6, strlen($this->book()->otp));
    }

    private function moveDriverToPickup(): void
    {
        $this->driver->update(['current_lat' => self::PICKUP['lat'], 'current_lng' => self::PICKUP['lng'], 'location_updated_at' => now()]);
        $this->actingAsDriver($this->driver); // fresh auth user, as a real request would load
    }

    public function test_complete_trip_flow_at_upfront_price(): void
    {
        $ride = $this->acceptedRide();
        $quoted = (float) $ride->estimated_fare;

        // Rider sees the driver, vehicle and PIN.
        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")
            ->assertJsonPath('data.driver.vehicle.plate_number', $this->driver->currentVehicle->plate_number)
            ->assertJsonPath('data.otp', $ride->otp);

        $this->actingAsDriver($this->driver);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived")->assertStatus(422)->assertJsonPath('error_code', 'too_far_from_pickup');
        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived")->assertOk()->assertJsonPath('data.status', 'arrived')->assertJsonPath('data.requires_otp', true);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp === '0000' ? '1111' : '0000'])
            ->assertStatus(422)->assertJsonPath('error_code', 'invalid_otp');
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk()->assertJsonPath('data.status', 'started');

        $this->travel(25)->minutes();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => $ride->estimated_distance_km * 1.1])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.total_fare', $quoted);

        $driver = $this->driver->fresh();
        $this->assertFalse($driver->is_on_trip);
        $this->assertSame(1, $driver->total_trips);
        $this->assertEquals($ride->fresh()->driver_earning, $driver->total_earnings);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/collect-cash")->assertOk()->assertJsonPath('data.payment_status', 'paid');
        $this->assertDatabaseHas('payments', ['ride_id' => $ride->id, 'method' => 'cash', 'status' => 'paid']);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/collect-cash")->assertStatus(409);

        $this->assertSame(
            ['searching', 'accepted', 'arrived', 'started', 'completed'],
            $ride->statusLogs()->pluck('to_status')->all()
        );
    }

    public function test_long_detour_is_billed_on_actual_distance_but_capped(): void
    {
        $ride = $this->acceptedRide();
        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived");
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp]);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => 500])->assertOk();

        $ride->refresh();
        $cap = round($ride->estimated_distance_km * 2.5 + 5, 2);
        $this->assertEquals($cap, $ride->actual_distance_km);
        $this->assertGreaterThan((float) $ride->estimated_fare, (float) $ride->total_fare);
    }

    public function test_waiting_time_is_charged_on_top(): void
    {
        $ride = $this->acceptedRide();
        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived");
        $this->travel(8)->minutes(); // 3 free + 5 × 0.50
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp]);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => $ride->estimated_distance_km])->assertOk();

        $this->assertSame(2.5, $ride->fresh()->fare_breakdown['waiting_charge']);
    }

    public function test_both_apps_see_the_free_waiting_time_until_pickup(): void
    {
        $ride = $this->acceptedRide();
        $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")
            ->assertJsonPath('data.waiting.free_minutes', 3)
            ->assertJsonPath('data.waiting.charge_per_minute', 0.5)
            ->assertJsonPath('data.waiting.seconds_waited', null);

        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived")->assertOk();
        $this->travel(90)->seconds();
        $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")->assertJsonPath('data.waiting.seconds_waited', 90);
        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertJsonPath('data.waiting.seconds_waited', 90);

        // Once the trip starts the waiting is settled in the fare.
        $this->actingAsDriver($this->driver);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk();
        $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")->assertJsonMissingPath('data.waiting');
    }

    public function test_driver_drop_out_redispatches_to_someone_else(): void
    {
        $backup = $this->onlineDriver(2);
        $ride = $this->acceptedRide();

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/cancel", ['reason' => 'Flat tyre'])
            ->assertOk()->assertJsonPath('data.ride_status', 'searching');

        $ride->refresh();
        $this->assertNull($ride->driver_id);
        $this->assertFalse($this->driver->fresh()->is_on_trip);
        $this->assertSame(1, $this->driver->fresh()->cancelled_trips);
        $this->assertSame([$backup->id], $ride->requests()->pending()->pluck('driver_id')->all());
    }

    public function test_rider_no_show(): void
    {
        $this->ridePlan->update(['cancellation_fee' => 4, 'free_waiting_minutes' => 3]);
        $ride = $this->acceptedRide();
        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived");

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/cancel", ['reason' => 'No show', 'rider_no_show' => true])
            ->assertStatus(422)->assertJsonPath('error_code', 'no_show_too_early');

        $this->travel(4)->minutes();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/cancel", ['reason' => 'No show', 'rider_no_show' => true])->assertOk();

        $ride->refresh();
        $this->assertSame(RideStatus::Cancelled, $ride->status);
        $this->assertSame('driver', $ride->cancelled_by->value);
        $this->assertEquals(4, $ride->cancellation_fee);
    }

    public function test_promo_usage_is_recorded_on_completion(): void
    {
        $promo = PromoCode::create(['code' => 'FIVE', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 5]);
        $ride = $this->acceptedRide(['promo_code' => 'FIVE']);
        $this->assertSame($promo->id, $ride->promo_code_id);

        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived");
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp]);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => $ride->estimated_distance_km])->assertOk();

        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertDatabaseHas('promo_code_usages', ['promo_code_id' => $promo->id, 'user_id' => $this->rider->id, 'discount_amount' => 5]);
    }

    public function test_multi_stop_arrivals(): void
    {
        $ride = $this->acceptedRide(['stops' => [['lat' => 40.74, 'lng' => -73.99]]], ['stop_addresses' => ['Chelsea']]);
        $stop = $ride->stops->first();
        $this->moveDriverToPickup();
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived");
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp]);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/stops/{$stop->id}/arrived")->assertOk()->assertJsonPath('data.address', 'Chelsea');
        $this->assertNotNull($stop->fresh()->arrived_at);
    }

    public function test_other_drivers_cannot_touch_the_trip_or_offer(): void
    {
        $ride = $this->acceptedRide();
        $stranger = $this->onlineDriver(3);
        $this->actingAsDriver($stranger);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/arrived")->assertNotFound();
        $this->api()->postJson('/api/v1/driver/ride-requests/'.$ride->requests()->first()->id.'/accept')->assertNotFound();
    }

    public function test_expired_offer_cannot_be_accepted(): void
    {
        $ride = $this->book();
        $offer = $ride->requests()->pending()->firstOrFail();
        $this->travel(25)->seconds();

        $this->actingAsDriver($this->driver);
        $this->api()->postJson("/api/v1/driver/ride-requests/{$offer->id}/accept")->assertStatus(409)->assertJsonPath('error_code', 'offer_expired');
    }
}
