<?php

namespace Tests\Feature\Ride;

use App\Models\User;

class RiderHomeTest extends RideTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsUser($this->rider);
    }

    public function test_saved_places_crud_with_single_home(): void
    {
        $place = ['label' => 'home', 'name' => 'Home', 'address' => '1 Main St', 'lat' => 40.75, 'lng' => -73.98];

        $id = $this->api()->postJson('/api/v1/rider/saved-places', $place)->assertCreated()->json('data.id');
        $this->api()->postJson('/api/v1/rider/saved-places', $place)->assertJsonValidationErrors('label');
        $this->api()->postJson('/api/v1/rider/saved-places', ['label' => 'other', 'name' => 'Gym'] + $place)->assertCreated();
        $this->api()->postJson('/api/v1/rider/saved-places', ['label' => 'other', 'name' => 'Park'] + $place)->assertCreated();

        $this->api()->putJson("/api/v1/rider/saved-places/{$id}", ['name' => 'My Home'] + $place)->assertOk()->assertJsonPath('data.name', 'My Home');
        $this->api()->getJson('/api/v1/rider/saved-places')->assertOk()->assertJsonCount(3, 'data');

        // A pinned spot nobody could name is saved without an address, never with its coordinates as one.
        $this->api()->postJson('/api/v1/rider/saved-places', ['label' => 'other', 'name' => 'Pin', 'address' => '40.75,-73.98'] + $place)
            ->assertCreated()->assertJsonPath('data.address', '');

        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550007777']));
        $this->api()->deleteJson("/api/v1/rider/saved-places/{$id}")->assertNotFound();
    }

    public function test_home_screen_payload(): void
    {
        $this->rider->savedPlaces()->create(['label' => 'work', 'name' => 'Office', 'address' => 'x', 'lat' => 1, 'lng' => 1]);

        $this->api()->getJson('/api/v1/rider/home?'.http_build_query(self::PICKUP))
            ->assertOk()
            ->assertJsonPath('data.active_ride', null)
            ->assertJsonPath('data.saved_places.0.name', 'Office')
            ->assertJsonPath('data.zone.name', 'City');
    }

    public function test_nearby_drivers_hide_exact_positions(): void
    {
        $driver = $this->onlineDriver(1);
        $this->onlineDriver(1.5, ['is_online' => false]);
        $this->onlineDriver(20); // outside the search radius

        $response = $this->api()->getJson('/api/v1/rider/nearby-drivers?'.http_build_query(self::PICKUP))->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame(round($driver->current_lat, 4), $response->json('data.0.lat'));
        $this->assertSame($this->economy->id, $response->json('data.0.vehicle_type_id'));
        // The type's map marker; without one, seats tell the app to draw a car or a motorbike.
        $this->assertSame($this->economy->fresh()->capacity, $response->json('data.0.seats'));
        $this->assertNull($response->json('data.0.map_icon_url'));

        $this->economy->update(['map_icon' => 'vehicle-types/map-economy.png']);
        $this->api()->getJson('/api/v1/rider/nearby-drivers?'.http_build_query(self::PICKUP))
            ->assertJsonPath('data.0.map_icon_url', $this->economy->fresh()->map_icon_url);
    }
}
