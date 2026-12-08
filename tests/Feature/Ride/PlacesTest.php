<?php

namespace Tests\Feature\Ride;

use App\Models\User;
use Illuminate\Support\Facades\Http;

class PlacesTest extends RideTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsUser($this->rider);
    }

    public function test_autocomplete_details_and_reverse_via_google(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        Http::fake([
            'places.googleapis.com/v1/places:autocomplete' => Http::response(['suggestions' => [['placePrediction' => [
                'placeId' => 'abc',
                'text' => ['text' => 'Wall St, New York'],
                'structuredFormat' => ['mainText' => ['text' => 'Wall St'], 'secondaryText' => ['text' => 'New York, NY']],
            ]]]]),
            'places.googleapis.com/v1/places/*' => Http::response([
                'displayName' => ['text' => 'Wall St'], 'formattedAddress' => 'Wall St, New York, NY 10005', 'location' => ['latitude' => 40.7069, 'longitude' => -74.0113],
            ]),
            'maps.googleapis.com/maps/api/geocode/*' => Http::response(['status' => 'OK', 'results' => [['formatted_address' => '1560 Broadway, New York']]]),
        ]);

        $this->api()->getJson('/api/v1/rider/places/autocomplete?q=wall&lat=40.758&lng=-73.9855&session_token=f3a9c1')
            ->assertOk()->assertJsonPath('data.0.place_id', 'abc')->assertJsonPath('data.0.title', 'Wall St')->assertJsonPath('data.0.subtitle', 'New York, NY');
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r->hasHeader('X-Goog-Api-Key', 'server-key')
            && $r['input'] === 'wall'
            && $r['sessionToken'] === 'f3a9c1'
            && $r['locationBias']['circle'] === ['center' => ['latitude' => 40.758, 'longitude' => -73.9855], 'radius' => 50000]);

        $this->api()->getJson('/api/v1/rider/places/abc?session_token=f3a9c1')
            ->assertOk()->assertJsonPath('data.name', 'Wall St')->assertJsonPath('data.lat', 40.7069);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://places.googleapis.com/v1/places/abc?')
            && str_contains($r->url(), 'sessionToken=f3a9c1')
            && $r->hasHeader('X-Goog-FieldMask', 'displayName,formattedAddress,location'));

        $this->api()->getJson('/api/v1/rider/places/reverse?lat=40.758&lng=-73.9855')->assertOk()->assertJsonPath('data.address', '1560 Broadway, New York');
    }

    public function test_plus_codes_are_left_out_of_addresses(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        Http::fake([
            'places.googleapis.com/v1/places/*' => Http::response([
                'displayName' => ['text' => 'Khilkhet Police Station'], 'formattedAddress' => 'RCH9+6VP, Bazar Road, Dhaka, Bangladesh', 'location' => ['latitude' => 23.8281, 'longitude' => 90.4197],
            ]),
            'maps.googleapis.com/maps/api/geocode/*' => Http::sequence()
                ->push(['status' => 'OK', 'results' => [
                    ['types' => ['plus_code'], 'formatted_address' => 'QCH8+H3 Dhaka, Bangladesh'],
                    ['types' => ['establishment', 'point_of_interest'], 'formatted_address' => 'QCH8+J37, Rd 08, Dhaka 1212, Bangladesh'],
                ]])
                ->push(['status' => 'OK', 'results' => [['types' => ['plus_code'], 'formatted_address' => 'RCP9+H8 Dhaka, Bangladesh']]]),
        ]);

        $this->api()->getJson('/api/v1/rider/places/abc')->assertOk()
            ->assertJsonPath('data.name', 'Khilkhet Police Station')->assertJsonPath('data.address', 'Bazar Road, Dhaka, Bangladesh');
        $this->api()->getJson('/api/v1/rider/places/reverse?lat=23.779&lng=90.4152')->assertOk()->assertJsonPath('data.address', 'Rd 08, Dhaka 1212, Bangladesh');
        $this->api()->getJson('/api/v1/rider/places/reverse?lat=23.8364&lng=90.4183')->assertOk()->assertJsonPath('data.address', 'Dhaka, Bangladesh');
    }

    public function test_search_bias_radius_is_capped_at_googles_limit(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        Http::fake(['*' => Http::response(['suggestions' => []])]);

        foreach ([20 => 20000, 80 => 50000] as $km => $meters) {
            config(['ridex.map.autocomplete_radius_km' => $km]);
            $this->api()->getJson('/api/v1/rider/places/autocomplete?q=wall&lat=40.758&lng=-73.9855')->assertOk();
            Http::assertSent(fn ($r) => $r['locationBias']['circle']['radius'] === $meters);
        }
    }

    public function test_google_errors_and_unknown_places(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        Http::fake(['*' => Http::response(['error' => ['code' => 404, 'message' => 'Not found', 'status' => 'NOT_FOUND']], 404)]);

        $this->api()->getJson('/api/v1/rider/places/autocomplete?q=wall')->assertOk()->assertJsonCount(0, 'data');
        $this->api()->getJson('/api/v1/rider/places/unknown')->assertNotFound();
    }

    public function test_a_refused_reverse_lookup_is_retried_instead_of_cached(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        Http::fake(['maps.googleapis.com/maps/api/geocode/*' => Http::sequence()
            ->push(['status' => 'REQUEST_DENIED', 'error_message' => 'You must enable Billing on the Google Cloud Project'])
            ->push(['status' => 'OK', 'results' => [['formatted_address' => '1560 Broadway, New York']]])]);

        $this->api()->getJson('/api/v1/rider/places/reverse?lat=40.758&lng=-73.9855')->assertOk()->assertJsonPath('data.address', '40.758,-73.9855');
        $this->api()->getJson('/api/v1/rider/places/reverse?lat=40.758&lng=-73.9855')->assertOk()->assertJsonPath('data.address', '1560 Broadway, New York');
    }

    public function test_session_tokens_google_would_reject_are_refused(): void
    {
        Http::fake();

        $this->api()->getJson('/api/v1/rider/places/autocomplete?q=wall&session_token='.str_repeat('a', 37))->assertUnprocessable();
        $this->api()->getJson('/api/v1/rider/places/abc?session_token=not%20valid')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_without_a_key_search_is_empty_and_reverse_returns_coordinates(): void
    {
        config(['services.google_maps.server_key' => null]);
        Http::fake();

        $this->api()->getJson('/api/v1/rider/places/autocomplete?q=wall')->assertOk()->assertJsonCount(0, 'data');
        $this->api()->getJson('/api/v1/rider/places/reverse?lat=40.758&lng=-73.9855')->assertOk()->assertJsonPath('data.address', '40.758,-73.9855');
        $this->api()->getJson('/api/v1/rider/places/abc')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_suggestions_come_nearest_first_with_their_distance(): void
    {
        config(['services.google_maps.server_key' => 'server-key']);
        $prediction = fn (string $id, ?int $meters) => ['placePrediction' => array_filter([
            'placeId' => $id, 'text' => ['text' => $id], 'distanceMeters' => $meters,
        ], fn ($value) => $value !== null)];
        Http::fake(['places.googleapis.com/v1/places:autocomplete' => Http::response(['suggestions' => [
            $prediction('far', 9000), $prediction('unknown', null), $prediction('near', 300),
        ]])]);
        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550007777']));
        $search = fn () => $this->api()->getJson('/api/v1/rider/places/autocomplete?q=cafe&lat=40.758&lng=-73.9855')->assertOk()->json('data');

        $this->assertSame(['near', 'far', 'unknown'], array_column($search(), 'place_id'));
        $this->assertSame(300, $search()[0]['distance_m']);
        Http::assertSent(fn ($request) => ($request['origin']['latitude'] ?? null) === 40.758);

        config(['ridex.map.autocomplete_nearby_first' => false]);
        $this->assertSame(['far', 'unknown', 'near'], array_column($search(), 'place_id'));
    }
}
