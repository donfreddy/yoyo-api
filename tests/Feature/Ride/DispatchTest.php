<?php

namespace Tests\Feature\Ride;

use App\Enums\RideStatus;
use App\Exceptions\ApiException;
use App\Jobs\ContinueDispatch;
use App\Jobs\ExpireRideRequest;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Dispatch\DispatchService;
use Illuminate\Support\Facades\Queue;

class DispatchTest extends RideTestCase
{
    private function dispatcher(): DispatchService
    {
        return app(DispatchService::class);
    }

    private function pendingOffers($ride)
    {
        return $ride->requests()->pending()->get();
    }

    public function test_sequential_offers_nearest_driver_only(): void
    {
        $far = $this->onlineDriver(3);
        $near = $this->onlineDriver(1);

        $ride = $this->book();

        $this->assertSame(RideStatus::Searching, $ride->status);
        $this->assertSame([$near->id], $this->pendingOffers($ride)->pluck('driver_id')->all());
        $this->assertSame(1, $near->fresh()->total_requests);
        Queue::assertPushed(ExpireRideRequest::class);
    }

    public function test_reject_and_timeout_move_to_next_driver(): void
    {
        $first = $this->onlineDriver(1);
        $second = $this->onlineDriver(2);
        $third = $this->onlineDriver(3);
        $ride = $this->book();

        $this->dispatcher()->reject($this->pendingOffers($ride)->first(), 'Too far');
        $this->assertSame([$second->id], $this->pendingOffers($ride)->pluck('driver_id')->all());

        // Timeout only applies once the countdown has passed.
        $offer = $this->pendingOffers($ride)->first();
        $this->dispatcher()->expire($offer);
        $this->assertSame('pending', $offer->fresh()->status->value);

        $this->travel(21)->seconds();
        $this->dispatcher()->expire($offer);
        $this->assertSame('timeout', $offer->fresh()->status->value);
        $this->assertSame([$third->id], $this->pendingOffers($ride)->pluck('driver_id')->all());
    }

    public function test_broadcast_first_accept_wins(): void
    {
        config(['ridex.dispatch.mode' => 'broadcast', 'ridex.dispatch.broadcast_batch_size' => 3]);
        $drivers = collect([1, 2, 3, 4])->map(fn ($km) => $this->onlineDriver($km));
        $ride = $this->book();

        $offers = $this->pendingOffers($ride);
        $this->assertCount(3, $offers);

        $winner = $offers->firstWhere('driver_id', $drivers[1]->id);
        $this->dispatcher()->accept($winner, $drivers[1]);

        $ride->refresh();
        $this->assertSame(RideStatus::Accepted, $ride->status);
        $this->assertSame($drivers[1]->id, $ride->driver_id);
        $this->assertTrue($drivers[1]->fresh()->is_on_trip);
        $this->assertSame(0, $ride->requests()->pending()->count());

        // Offers taken by another driver don't count against the other drivers' acceptance rate.
        $this->assertSame([0, 1, 0, 0], $drivers->map(fn ($driver) => $driver->fresh()->total_requests)->all());
        $this->assertSame(100.0, $drivers[1]->fresh()->acceptance_rate);

        // The losing driver tapping "accept" a moment later gets a clean error.
        try {
            $this->dispatcher()->accept($offers->firstWhere('driver_id', $drivers[0]->id), $drivers[0]);
            $this->fail('Second accept must fail');
        } catch (ApiException $e) {
            $this->assertSame('offer_expired', $e->errorCode);
        }
    }

    public function test_ineligible_drivers_are_never_offered(): void
    {
        $xl = VehicleType::create(['name' => 'XL', 'slug' => 'xl', 'service_types' => ['ride']]);
        $this->onlineDriver(0.5, vehicleAttributes: ['vehicle_type_id' => $xl->id]);          // wrong type
        $this->onlineDriver(0.6, ['location_updated_at' => now()->subHour()]);                  // stale GPS
        $this->onlineDriver(0.7, ['is_on_trip' => true]);                                       // busy
        $this->onlineDriver(0.8, ['is_online' => false]);                                       // offline
        $this->onlineDriver(0.9, vehicleAttributes: ['status' => 'pending']);                   // vehicle not approved
        $this->onlineDriver(1.0, ['approval_status' => 'under_review']);                        // not approved
        $this->onlineDriver(1.1)->user->forceFill(['wallet_balance' => -500])->save();          // cash debt too high
        $eligible = $this->onlineDriver(4);

        $ride = $this->book();

        $this->assertSame([$eligible->id], $this->pendingOffers($ride)->pluck('driver_id')->all());
    }

    public function test_driver_with_open_offer_is_not_double_booked(): void
    {
        $driver = $this->onlineDriver(1);
        $other = $this->onlineDriver(2);
        $this->book();

        $secondRider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550009999', 'name' => 'Sam']);
        $this->rider = $secondRider;
        $ride2 = $this->book();

        $this->assertSame([$other->id], $this->pendingOffers($ride2)->pluck('driver_id')->all());
    }

    public function test_radius_widens_each_round(): void
    {
        $driver = $this->onlineDriver(7); // outside 5 km, inside round 2 (7.5 km)

        $ride = $this->book();

        $this->assertSame(2, $ride->fresh()->dispatch_round);
        $this->assertSame([$driver->id], $this->pendingOffers($ride)->pluck('driver_id')->all());
    }

    public function test_no_driver_found_when_every_radius_is_empty(): void
    {
        $ride = $this->book(); // nobody online; 3 rounds = 5, 7.5, 10 km

        $this->assertSame(RideStatus::NoDriverFound, $ride->fresh()->status);
        Queue::assertNotPushed(ContinueDispatch::class);
    }

    public function test_retries_at_max_radius_until_rounds_run_out(): void
    {
        config(['ridex.dispatch.max_rounds' => 4]);
        $ride = $this->book();

        // Round 4 can't widen past 10 km, so the search waits for new drivers instead of giving up.
        Queue::assertPushed(ContinueDispatch::class);
        $this->assertSame(RideStatus::Searching, $ride->fresh()->status);

        $late = $this->onlineDriver(9);
        $this->dispatcher()->dispatchNext($ride);
        $this->assertSame([$late->id], $this->pendingOffers($ride)->pluck('driver_id')->all());
    }

    public function test_search_gives_up_after_max_total_time(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->book();
        $this->onlineDriver(2);

        $this->travel(181)->seconds();
        $this->dispatcher()->expire($this->pendingOffers($ride)->first());

        $this->assertSame(RideStatus::NoDriverFound, $ride->fresh()->status);
        $this->assertSame(0, $ride->requests()->pending()->count());
    }

    public function test_longest_idle_driver_wins_among_equally_close(): void
    {
        $busy = $this->onlineDriver(1.0, ['last_trip_ended_at' => now()->subMinutes(2)]);
        $idle = $this->onlineDriver(1.2, ['last_trip_ended_at' => now()->subHour()]);

        $ride = $this->book();

        $this->assertSame([$idle->id], $this->pendingOffers($ride)->pluck('driver_id')->all());
    }

    public function test_tick_releases_due_scheduled_rides_and_sweeps_offers(): void
    {
        config(['ridex.dispatch.scheduled_lead_minutes' => 15]);
        $driver = $this->onlineDriver(1);
        $ride = $this->book(['ride_type' => 'scheduled', 'scheduled_at' => now()->addHour()->toIso8601String()]);

        $this->assertSame(RideStatus::Scheduled, $ride->status);
        $this->artisan('ridex:dispatch-tick')->assertSuccessful();
        $this->assertSame(RideStatus::Scheduled, $ride->fresh()->status); // not due yet

        $this->travel(46)->minutes();
        $driver->update(['location_updated_at' => now()]);
        $this->artisan('ridex:dispatch-tick')->assertSuccessful();
        $this->assertSame(RideStatus::Searching, $ride->fresh()->status);
        $offer = $this->pendingOffers($ride)->first();
        $this->assertSame($driver->id, $offer->driver_id);

        // Lost timeout job: the tick expires the offer.
        $this->travel(30)->seconds();
        $this->artisan('ridex:dispatch-tick')->assertSuccessful();
        $this->assertSame('timeout', $offer->fresh()->status->value);
    }
}
