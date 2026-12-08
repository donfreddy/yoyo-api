<?php

namespace Tests\Feature\Ride;

use App\Http\Resources\RideReceiptResource;
use App\Models\Ride;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

class RideAddressesTest extends RideTestCase
{
    private const GEOCODED = '1560 Broadway, New York';

    /** What the faked reverse lookup answers now (null = no result); fakes registered later never override earlier ones. */
    private ?string $geocodeAnswer = null;

    /** Turns the server key on with Google's reverse lookup answering $address (null = no result). */
    private function geocodeAnswers(?string $address): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        $this->geocodeAnswer = $address;
        Http::fake(['maps.googleapis.com/maps/api/geocode/*' => fn () => Http::response($this->geocodeAnswer
            ? ['status' => 'OK', 'results' => [['formatted_address' => $this->geocodeAnswer]]]
            : ['status' => 'ZERO_RESULTS', 'results' => []])]);
    }

    private function bookWith(array $booking, array $trip = []): TestResponse
    {
        $quoteId = $this->quote($trip);
        $this->geocodeAnswers(self::GEOCODED);

        return $this->api()->postJson('/api/v1/rider/rides', $booking + ['quote_id' => $quoteId, 'payment_method' => 'cash']);
    }

    public function test_a_missing_or_coordinate_address_is_looked_up_and_a_real_one_is_kept(): void
    {
        $this->bookWith(['pickup_address' => '', 'drop_address' => '40.7069,-74.0113'])->assertCreated()
            ->assertJsonPath('data.pickup.address', self::GEOCODED)
            ->assertJsonPath('data.drop.address', self::GEOCODED);

        Ride::query()->update(['status' => 'cancelled']);
        $this->bookWith(['pickup_address' => 'Times Square', 'drop_address' => 'Wall St'])->assertCreated()
            ->assertJsonPath('data.pickup.address', 'Times Square')
            ->assertJsonPath('data.drop.address', 'Wall St');
    }

    public function test_an_address_nobody_knows_stays_empty_instead_of_being_made_up(): void
    {
        $quoteId = $this->quote(['stops' => [['lat' => 40.73, 'lng' => -73.99]]]);
        // No server key: nothing is looked up, and the coordinates are not stored as if they were an address.
        $uuid = $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => null, 'stop_addresses' => [null]])
            ->assertCreated()
            ->assertJsonPath('data.pickup.address', '')
            ->assertJsonPath('data.drop.address', '')
            ->assertJsonPath('data.stops.0.address', '')
            ->json('data.uuid');

        // The drop-off is still there, just unnamed: the receipt keeps its row ("Address not available" in the app).
        $ride = Ride::firstWhere('uuid', $uuid);
        $this->assertSame('', $ride->drop_address);
        $this->assertSame('', (new RideReceiptResource($ride))->resolve()['drop_address']);
    }

    public function test_an_old_ride_without_a_drop_address_still_reads_as_text(): void
    {
        $ride = $this->book();
        $ride->forceFill(['drop_address' => null])->save();

        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertOk()->assertJsonPath('data.drop.address', '');
    }

    public function test_passengers_and_luggage_reach_the_driver_the_receipt_and_the_history(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->completeRide($driver, [], ['passenger_count' => 3, 'luggage_count' => 2]);

        $this->assertSame([3, 2], [$ride->passenger_count, $ride->luggage_count]);
        $this->api()->getJson('/api/v1/driver/trips')->assertOk()->assertJsonPath('data.0.passenger_count', 3);

        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}/receipt")->assertOk()
            ->assertJsonPath('data.passenger_count', 3)
            ->assertJsonPath('data.luggage_count', 2)
            ->assertJsonPath('data.stops', []);
    }

    public function test_the_offer_shows_the_driver_how_many_people_and_bags(): void
    {
        $driver = $this->onlineDriver(1);
        $this->book([], ['passenger_count' => 2, 'luggage_count' => 1]);

        $this->actingAsDriver($driver);
        $this->api()->getJson('/api/v1/driver/ride-requests/current')->assertOk()
            ->assertJsonPath('data.ride.passenger_count', 2)
            ->assertJsonPath('data.ride.luggage_count', 1);
    }

    public function test_passengers_must_fit_the_vehicle_and_the_fields_follow_the_switch(): void
    {
        $this->economy->update(['capacity' => 4]);
        $this->bookWith(['pickup_address' => 'Times Square', 'passenger_count' => 5])
            ->assertStatus(422)->assertJsonPath('error_code', 'too_many_passengers');

        config(['ridex.ride.max_luggage' => 3]);
        $this->bookWith(['pickup_address' => 'Times Square', 'luggage_count' => 4])->assertStatus(422)->assertJsonValidationErrors('luggage_count');

        config(['ridex.features.passenger_details' => false]);
        $this->bookWith(['pickup_address' => 'Times Square', 'passenger_count' => 1])->assertStatus(422)->assertJsonValidationErrors('passenger_count');
    }

    public function test_the_backfill_fills_only_missing_addresses_within_its_limit(): void
    {
        $ride = $this->book([], ['pickup_address' => 'Times Square', 'drop_address' => 'Wall St']);
        $ride->forceFill(['pickup_address' => '', 'drop_address' => '40.7069,-74.0113'])->save();

        $this->artisan('ridex:backfill-addresses')->expectsOutputToContain('No Google Maps server key')->assertSuccessful();
        $this->assertSame('', $ride->fresh()->pickup_address);

        $this->geocodeAnswers(self::GEOCODED);
        $this->artisan('ridex:backfill-addresses', ['--limit' => 1])->expectsOutputToContain('Looked up 1 place(s), filled 1')->assertSuccessful();
        $this->assertSame([self::GEOCODED, '40.7069,-74.0113'], [$ride->fresh()->pickup_address, $ride->fresh()->drop_address]);

        $this->artisan('ridex:backfill-addresses')->assertSuccessful();
        $this->assertSame(self::GEOCODED, $ride->fresh()->drop_address);

        // Google has no address (and none is cached): nothing is invented.
        Ride::whereKey($ride->id)->update(['pickup_address' => '']);
        Cache::flush();
        $this->geocodeAnswers(null);
        $this->artisan('ridex:backfill-addresses')->expectsOutputToContain('filled 0')->assertSuccessful();
        $this->assertSame('', $ride->fresh()->pickup_address);
    }
}
