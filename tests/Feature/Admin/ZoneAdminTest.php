<?php

namespace Tests\Feature\Admin;

use App\Models\City;
use App\Models\Country;
use App\Models\SurgeSetting;
use App\Models\Zone;

class ZoneAdminTest extends AdminTestCase
{
    private const SQUARE = [['lat' => 40.70, 'lng' => -74.02], ['lat' => 40.70, 'lng' => -73.98], ['lat' => 40.74, 'lng' => -73.98], ['lat' => 40.74, 'lng' => -74.02]];

    private Country $country;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->country = Country::create(['name' => 'United States', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$', 'timezone' => 'America/New_York']);
        $this->city = City::create(['country_id' => $this->country->id, 'name' => 'New York', 'latitude' => 40.7128, 'longitude' => -74.006]);
    }

    private function zoneInput(array $overrides = []): array
    {
        return $overrides + ['name' => 'Downtown', 'city_id' => $this->city->id, 'coordinates' => json_encode(self::SQUARE), 'priority' => 0, 'is_active' => 1];
    }

    private function zone(array $attributes = []): Zone
    {
        return Zone::create($attributes + ['city_id' => $this->city->id, 'name' => 'Midtown', 'coordinates' => self::SQUARE, 'is_active' => true]);
    }

    public function test_pages_render(): void
    {
        $this->actingAsAdmin();
        $zone = $this->zone(['is_airport' => true, 'settings' => ['airport_fee' => 5]]);

        foreach ([
            route('admin.zones.index'), route('admin.zones.create'), route('admin.zones.edit', $zone),
            route('admin.cities.index'), route('admin.cities.create'), route('admin.cities.edit', $this->city),
            route('admin.countries.index'), route('admin.countries.create'), route('admin.countries.edit', $this->country),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('admin.zones.index'))->assertSee('Midtown')->assertSee('Airport')->assertSee(route('admin.cities.index'));
        // Country and timezone are searchable; the optional timezone lists its empty choice first.
        $form = $this->get(route('admin.cities.create'))->assertSeeInOrder(['Same as the country', 'Abidjan'])->getContent();
        $this->assertSame(2, substr_count($form, 'searchableSelect('));
    }

    public function test_zone_is_created_from_the_drawn_polygon(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.zones.store'), $this->zoneInput(['is_airport' => 1, 'airport_fee' => '4.5', 'priority' => 10]))
            ->assertRedirect(route('admin.zones.index', ['city_id' => $this->city->id]))->assertSessionHasNoErrors();

        $zone = Zone::firstWhere('name', 'Downtown');
        $this->assertSame(self::SQUARE, $zone->coordinates);
        $this->assertSame([40.70, 40.74, -74.02, -73.98], [$zone->min_lat, $zone->max_lat, $zone->min_lng, $zone->max_lng]);
        $this->assertSame(['airport_fee' => 4.5], $zone->settings);
        $this->assertTrue(Zone::findByPoint(40.72, -74.00)->is($zone)); // what pricing and dispatch use
        $this->assertDatabaseHas('activity_logs', ['action' => 'created', 'subject_type' => 'zone', 'subject_id' => $zone->id]);
    }

    public function test_the_polygon_needs_enough_valid_points(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.zones.store'), $this->zoneInput(['coordinates' => json_encode(array_slice(self::SQUARE, 0, 2))]))->assertSessionHasErrors('coordinates');
        $this->post(route('admin.zones.store'), $this->zoneInput(['coordinates' => 'not json']))->assertSessionHasErrors('coordinates');
        $this->post(route('admin.zones.store'), $this->zoneInput(['coordinates' => json_encode([['lat' => 95, 'lng' => 0], ...array_slice(self::SQUARE, 1)])]))
            ->assertSessionHasErrors('coordinates.0.lat');
        $this->post(route('admin.zones.store'), $this->zoneInput(['coordinates' => json_encode(array_fill(0, Zone::MAX_POINTS + 1, self::SQUARE[0]))]))
            ->assertSessionHasErrors('coordinates');

        $this->assertSame(0, Zone::count());
    }

    public function test_leaving_airport_mode_drops_only_the_fee(): void
    {
        $this->actingAsAdmin();
        $zone = $this->zone(['is_airport' => true, 'settings' => ['airport_fee' => 5, 'note' => 'kept']]);

        $this->put(route('admin.zones.update', $zone), $this->zoneInput(['is_airport' => 0, 'airport_fee' => '5']))->assertSessionHasNoErrors();

        $this->assertSame(['note' => 'kept'], $zone->fresh()->settings);
        $this->assertFalse($zone->fresh()->is_airport);
    }

    public function test_deleting_is_blocked_while_something_depends_on_it(): void
    {
        $this->actingAsAdmin();
        $zone = $this->zone();
        SurgeSetting::create(['name' => 'Rush', 'type' => 'peak_hour', 'multiplier' => 1.5, 'zone_id' => $zone->id, 'days_of_week' => [1], 'start_time' => '08:00:00', 'end_time' => '09:00:00']);

        $this->delete(route('admin.zones.destroy', $zone))->assertSessionHas('error');
        $this->delete(route('admin.cities.destroy', $this->city))->assertSessionHas('error');
        $this->delete(route('admin.countries.destroy', $this->country))->assertSessionHas('error');
        $this->assertNotSoftDeleted($zone);

        $free = $this->zone(['name' => 'Unused']);
        $this->delete(route('admin.zones.destroy', $free))->assertSessionHas('success');
        $this->assertSoftDeleted($free);
    }

    public function test_cities_and_countries_are_created(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.countries.store'), ['name' => 'Bangladesh', 'iso2' => 'bd', 'iso3' => 'bgd', 'phone_code' => '+880', 'currency_code' => 'bdt', 'currency_symbol' => '৳', 'timezone' => 'Asia/Dhaka', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $country = Country::firstWhere('iso2', 'BD');
        $this->assertSame(['BGD', 'BDT'], [$country->iso3, $country->currency_code]);
        $this->post(route('admin.countries.store'), ['name' => 'Duplicate', 'iso2' => 'us', 'phone_code' => '1', 'currency_code' => 'USD', 'currency_symbol' => '$'])
            ->assertSessionHasErrors(['iso2', 'phone_code']);

        $this->post(route('admin.cities.store'), ['name' => 'Dhaka', 'country_id' => $country->id, 'latitude' => 23.8103, 'longitude' => 90.4125, 'timezone' => '', 'is_active' => 1])
            ->assertRedirect(route('admin.zones.create', ['city_id' => City::firstWhere('name', 'Dhaka')->id]));
        $this->assertSame('Asia/Dhaka', City::firstWhere('name', 'Dhaka')->load('country')->effective_timezone);
        $this->post(route('admin.cities.store'), ['name' => 'Nowhere', 'country_id' => $country->id, 'latitude' => 123, 'longitude' => 0, 'timezone' => 'Mars/Base'])
            ->assertSessionHasErrors(['latitude', 'timezone']);
    }

    public function test_only_roles_with_zone_permissions_manage_areas(): void
    {
        $this->actingAsAdmin('operations');
        $this->get(route('admin.zones.index'))->assertOk();

        $this->actingAsAdmin('support');
        $this->get(route('admin.zones.index'))->assertForbidden();
        $this->get(route('admin.cities.index'))->assertForbidden();
        $this->post(route('admin.countries.store'), [])->assertForbidden();
    }
}
