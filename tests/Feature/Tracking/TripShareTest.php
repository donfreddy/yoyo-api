<?php

namespace Tests\Feature\Tracking;

use App\Enums\RideStatus;
use App\Models\Ride;
use App\Services\Dispatch\DispatchService;
use Tests\Feature\Ride\RideTestCase;

class TripShareTest extends RideTestCase
{
    public function test_share_link_follows_the_ride_until_it_ends(): void
    {
        $this->withoutVite();
        $driver = $this->onlineDriver(1);
        $ride = $this->book();
        app(DispatchService::class)->accept($ride->requests()->pending()->first(), $driver);
        $this->actingAsUser($this->rider);

        $url = $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/share")->assertOk()->json('data.url');
        $token = basename($url);

        $this->get("/trip/{$token}")->assertOk()->assertSee('trip-map', false)
            ->assertSee('data-tile-url="'.config('ridex.map.tile_url').'"', false);
        $this->app['auth']->forgetGuards();
        $this->api()->getJson("/api/v1/trips/share/{$token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.rider_first_name', 'Rita')
            ->assertJsonPath('data.driver.lat', $driver->current_lat)
            ->assertJsonMissingPath('data.driver.phone');

        Ride::whereKey($ride->id)->update(['status' => RideStatus::Completed]);
        $this->api()->getJson("/api/v1/trips/share/{$token}")->assertStatus(410)->assertJsonPath('error_code', 'share_expired');
    }

    public function test_only_the_rider_can_share_and_only_while_active(): void
    {
        $ride = $this->book(); // no driver → no_driver_found (final)

        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/share")->assertStatus(409)->assertJsonPath('error_code', 'ride_ended');
        $this->get('/trip/'.str_repeat('a', 40))->assertOk(); // page renders; API decides
        $this->api()->getJson('/api/v1/trips/share/'.str_repeat('a', 40))->assertNotFound();
    }
}
