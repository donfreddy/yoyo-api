<?php

namespace Tests\Feature\Ride;

use App\Enums\RideStatus;
use App\Models\FarePlan;
use App\Models\Ride;
use App\Models\User;
use App\Services\Dispatch\DispatchService;

class BookingTest extends RideTestCase
{
    public function test_booking_charges_the_quoted_price_and_consumes_the_quote(): void
    {
        $this->onlineDriver(1);
        $quoteId = $this->quote();
        $quotedTotal = $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'instant', 'pickup' => self::PICKUP, 'drop' => self::DROP])->json('data.options.0.fare.total');

        $response = $this->api()->postJson('/api/v1/rider/rides', [
            'quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'Times Square', 'drop_address' => 'Wall St',
            'pickup_note' => 'Gate B', 'passenger_name' => 'Grandma', 'passenger_phone' => '+15551112222',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'searching')
            ->assertJsonPath('data.estimated_fare', $quotedTotal)
            ->assertJsonPath('data.passenger.name', 'Grandma')
            ->assertJsonPath('data.pickup.note', 'Gate B');

        $this->assertMatchesRegularExpression('/^\d{4}$/', $response->json('data.otp'));
        $this->assertDatabaseHas('ride_status_logs', ['to_status' => 'searching', 'note' => 'Booked']);

        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'x'])
            ->assertStatus(422)->assertJsonPath('error_code', 'quote_expired');
    }

    public function test_each_option_counts_the_drivers_dispatch_could_offer_it_to_now(): void
    {
        config(['ridex.features.scheduled_rides' => true]);
        $near = $this->onlineDriver(1);
        $this->onlineDriver(30); // beyond the widest search radius
        $this->actingAsUser($this->rider);
        $estimate = fn (array $trip = []) => $this->api()->postJson('/api/v1/rider/fare-estimate', $trip + ['ride_type' => 'instant', 'pickup' => self::PICKUP, 'drop' => self::DROP])
            ->assertOk()->json('data.options.0.drivers_nearby');

        $this->assertSame(1, $estimate());
        $near->update(['is_online' => false]);
        $this->assertSame(0, $estimate());
        // Who is around now says nothing about a ride later on.
        $this->assertNull($estimate(['ride_type' => 'scheduled', 'scheduled_at' => now()->addHours(2)->toIso8601String()]));
    }

    public function test_quote_belongs_to_the_rider_who_requested_it(): void
    {
        $quoteId = $this->quote();
        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550008888']));

        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'x'])
            ->assertStatus(422)->assertJsonPath('error_code', 'quote_expired');
    }

    public function test_one_active_ride_at_a_time(): void
    {
        $this->onlineDriver(1);
        $this->book();

        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $this->quote(), 'payment_method' => 'cash', 'pickup_address' => 'x'])
            ->assertStatus(409)->assertJsonPath('error_code', 'active_ride');
    }

    public function test_unsupported_payment_method(): void
    {
        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $this->quote(), 'payment_method' => 'card', 'pickup_address' => 'x'])
            ->assertStatus(422)->assertJsonPath('error_code', 'payment_method_unavailable');
    }

    public function test_stops_are_saved_in_order(): void
    {
        $ride = $this->book(['stops' => [['lat' => 40.74, 'lng' => -73.99], ['lat' => 40.72, 'lng' => -74.0]]], ['stop_addresses' => ['Chelsea', 'SoHo']]);

        $this->assertSame(['Chelsea', 'SoHo'], $ride->stops->pluck('address')->all());
    }

    public function test_rider_sees_active_ride_history_and_not_others(): void
    {
        $this->onlineDriver(1);
        $ride = $this->book();

        $this->api()->getJson('/api/v1/rider/rides/active')->assertOk()->assertJsonPath('data.uuid', $ride->uuid);
        $this->api()->getJson('/api/v1/rider/rides')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertOk();

        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550008888']));
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertNotFound();
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel")->assertNotFound();
    }

    public function test_cancel_while_searching_is_free_and_closes_offers(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->book();

        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel", ['reason' => 'Changed my mind'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancellation.fee', 0);

        $this->assertSame(0, $ride->requests()->pending()->count());
        $this->assertSame(0, $driver->fresh()->total_requests); // the withdrawn offer doesn't count against the driver
        $this->assertSame('cancelled', $ride->fresh()->payment_status->value);
    }

    public function test_cancellation_fee_after_grace_period_or_arrival(): void
    {
        $this->ridePlan->update(['cancellation_fee' => 3, 'free_cancellation_minutes' => 2]);
        $driver = $this->onlineDriver(1);

        // Within the grace period: free, and the driver is released. The app is told the fee and the free time left.
        $ride = $this->acceptedRide($driver);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertOk()
            ->assertJsonPath('data.cancellation_terms.fee', 3)->assertJsonPath('data.cancellation_terms.free_seconds_left', 120);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel")->assertOk()->assertJsonPath('data.cancellation.fee', 0);
        $this->assertFalse($driver->fresh()->is_on_trip);

        // After the grace period: fee.
        $ride = $this->acceptedRide($driver->fresh());
        $this->travel(3)->minutes();
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertJsonPath('data.cancellation_terms.free_seconds_left', 0);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel")->assertOk()->assertJsonPath('data.cancellation.fee', 3)->assertJsonPath('data.cancellation_terms', null);
    }

    public function test_an_outstation_trip_can_leave_later_and_waits_like_a_scheduled_ride(): void
    {
        FarePlan::create(['vehicle_type_id' => $this->economy->id, 'service_type' => 'outstation', 'base_fare' => 5, 'per_km' => 1, 'per_minute' => 0,
            'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0, 'outstation_settings' => ['per_km_one_way' => 1.0, 'driver_allowance_per_day' => 20]]);
        $this->onlineDriver(1);

        $ride = $this->book(['ride_type' => 'outstation', 'scheduled_at' => now()->addHours(3)->toIso8601String()]);

        $this->assertSame(RideStatus::Scheduled, $ride->status);
        $this->assertSame(0, $ride->requests()->count()); // no driver is asked until it is due
        $this->assertSame('searching', $this->book()->status->value); // and a ride now can still be booked
    }

    public function test_started_ride_cannot_be_cancelled(): void
    {
        $ride = $this->book();
        Ride::whereKey($ride->id)->update(['status' => RideStatus::Started]);

        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel")->assertStatus(409)->assertJsonPath('error_code', 'not_cancellable');
    }

    private function acceptedRide($driver): Ride
    {
        $ride = $this->book();
        app(DispatchService::class)->accept($ride->requests()->pending()->firstOrFail(), $driver);
        $this->actingAsUser($this->rider);

        return $ride->fresh();
    }
}
