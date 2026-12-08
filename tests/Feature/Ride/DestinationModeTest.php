<?php

namespace Tests\Feature\Ride;

use App\Models\Driver;
use App\Models\Ride;
use App\Services\Driver\DestinationService;
use Illuminate\Support\Facades\Http;

class DestinationModeTest extends RideTestCase
{
    // North of the Times Square pickup, and south of it next to the Wall St drop-off.
    private const HARLEM = ['address' => 'Harlem, New York', 'lat' => 40.8116, 'lng' => -73.9465];

    private const BATTERY_PARK = ['address' => 'Battery Park, New York', 'lat' => 40.7033, 'lng' => -74.017];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.dispatch.destination_mode' => true, 'ridex.dispatch.destination_daily_limit' => 2]);
    }

    private function headTo(Driver $driver, array $place): void
    {
        $this->actingAsDriver($driver);
        $this->api()->putJson('/api/v1/driver/destination', $place)->assertOk();
    }

    public function test_a_driver_heading_somewhere_only_gets_trips_that_end_closer_to_it(): void
    {
        config(['ridex.dispatch.mode' => 'broadcast']);
        $headingNorth = $this->onlineDriver(0.5);
        $headingSouth = $this->onlineDriver(1);
        $free = $this->onlineDriver(1.5);
        $this->headTo($headingNorth, self::HARLEM);
        $this->headTo($headingSouth, self::BATTERY_PARK);

        $ride = $this->book(); // Times Square to Wall St, i.e. south

        $this->assertEqualsCanonicalizing([$headingSouth->id, $free->id], $ride->requests()->pluck('driver_id')->all());
        // Rentals have no drop-off to judge by, so they skip drivers heading somewhere.
        $this->assertFalse(app(DestinationService::class)->allows($headingSouth->load('activeDestination'), new Ride(['drop_lat' => null])));
    }

    public function test_one_destination_at_a_time_up_to_the_daily_limit_and_only_while_online(): void
    {
        $driver = $this->onlineDriver(1);
        $this->actingAsDriver($driver);

        $this->api()->putJson('/api/v1/driver/destination', self::HARLEM)->assertOk()
            ->assertJsonPath('data.destination.address', 'Harlem, New York')->assertJsonPath('data.uses_left', 1);
        $this->api()->putJson('/api/v1/driver/destination', self::BATTERY_PARK)->assertOk()
            ->assertJsonPath('data.destination.address', 'Battery Park, New York')->assertJsonPath('data.uses_left', 0);
        $this->assertSame(1, $driver->destinations()->whereNull('ended_at')->count());
        $this->api()->putJson('/api/v1/driver/destination', self::HARLEM)->assertStatus(422)->assertJsonPath('error_code', 'destination_limit_reached');

        $this->api()->deleteJson('/api/v1/driver/destination')->assertOk()->assertJsonPath('data.destination', null);
        $this->api()->getJson('/api/v1/driver/home')->assertOk()
            ->assertJsonPath('data.destination_mode.destination', null)->assertJsonPath('data.destination_mode.uses_left', 0);

        $here = $this->onlineDriver(3);
        $this->actingAsDriver($here);
        $this->api()->putJson('/api/v1/driver/destination', ['address' => 'Right here', 'lat' => $here->current_lat, 'lng' => $here->current_lng])
            ->assertStatus(422)->assertJsonPath('error_code', 'destination_too_close');
        $this->assertSame(0, $here->destinations()->count());

        $offline = $this->onlineDriver(2, ['is_online' => false]);
        $this->actingAsDriver($offline);
        $this->api()->putJson('/api/v1/driver/destination', self::HARLEM)->assertStatus(409)->assertJsonPath('error_code', 'offline');
    }

    public function test_the_admin_can_turn_destination_mode_off(): void
    {
        config(['ridex.dispatch.destination_mode' => false]);
        $driver = $this->onlineDriver(1);
        $this->actingAsDriver($driver);

        $this->api()->putJson('/api/v1/driver/destination', self::HARLEM)->assertForbidden()->assertJsonPath('error_code', 'destination_mode_disabled');
        $this->api()->getJson('/api/v1/driver/home')->assertOk()->assertJsonPath('data.destination_mode', null);
    }

    public function test_the_destination_ends_on_arrival_or_when_the_driver_goes_offline(): void
    {
        $driver = $this->onlineDriver(1);
        $this->headTo($driver, self::BATTERY_PARK);

        $this->completeRide($driver); // ends at Wall St, under a kilometre from Battery Park
        $this->assertFalse($driver->activeDestination()->exists());

        $this->headTo($driver, self::HARLEM);
        $this->api()->postJson('/api/v1/driver/status', ['online' => false])->assertOk();
        $this->assertFalse($driver->activeDestination()->exists());
    }

    public function test_drivers_search_places_for_their_destination_through_the_backend(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        Http::fake(['places.googleapis.com/v1/places:autocomplete' => Http::response(['suggestions' => [['placePrediction' => [
            'placeId' => 'harlem', 'text' => ['text' => 'Harlem, New York'], 'structuredFormat' => ['mainText' => ['text' => 'Harlem']],
        ]]]])]);
        $this->actingAsDriver($this->onlineDriver(1));

        $this->api()->getJson('/api/v1/driver/places/autocomplete?q=harlem')->assertOk()->assertJsonPath('data.0.title', 'Harlem');
    }
}
