<?php

namespace Tests\Feature\Pricing;

use App\Enums\RideStatus;
use App\Models\FarePlan;
use App\Models\PromoCode;
use App\Models\Ride;
use App\Models\Setting;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Pricing\FareQuoteService;

class FareEstimateApiTest extends PricingTestCase
{
    private User $rider;

    private array $trip = ['ride_type' => 'instant', 'pickup' => ['lat' => 40.758, 'lng' => -73.9855], 'drop' => ['lat' => 40.7069, 'lng' => -74.0113]];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_maps.server_key' => null]);
        $this->rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000001', 'name' => 'R']);
        $this->actingAsUser($this->rider);
    }

    public function test_estimate_returns_priced_options_with_quotes(): void
    {
        $response = $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip)
            ->assertOk()
            ->assertJsonPath('data.zone.name', 'City')
            ->assertJsonPath('data.route.source', 'straight_line')
            ->assertJsonPath('data.surge.active', false)
            ->assertJsonCount(1, 'data.options')
            ->assertJsonPath('data.options.0.vehicle_type.slug', 'economy')
            ->assertJsonStructure(['data' => ['options' => [['quote_id', 'expires_at', 'fare' => ['items', 'total', 'currency']]]]])
            ->assertJsonMissingPath('data.options.0.fare.commission'); // internal figures are never exposed

        // The quote is stored server-side, bound to this rider, with the full breakdown.
        $quoteId = $response->json('data.options.0.quote_id');
        $quote = app(FareQuoteService::class)->get($quoteId, $this->rider->id);
        $this->assertSame($response->json('data.options.0.fare.total'), $quote['fare']['total']);
        $this->assertArrayHasKey('commission', $quote['fare']);
        $this->assertNull(app(FareQuoteService::class)->get($quoteId, $this->rider->id + 1));
    }

    public function test_vehicle_types_without_plan_are_skipped(): void
    {
        VehicleType::create(['name' => 'Luxury', 'slug' => 'luxury', 'service_types' => ['ride']]);

        $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip)->assertOk()->assertJsonCount(1, 'data.options');
    }

    public function test_pickup_outside_service_area(): void
    {
        $this->api()->postJson('/api/v1/rider/fare-estimate', ['pickup' => ['lat' => 0, 'lng' => 0]] + $this->trip)
            ->assertStatus(422)->assertJsonPath('error_code', 'outside_service_area');
    }

    public function test_validation_rules(): void
    {
        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'instant', 'pickup' => ['lat' => 100]])
            ->assertJsonValidationErrors(['pickup.lat', 'pickup.lng', 'drop']);

        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'scheduled', 'scheduled_at' => now()->addMinutes(5)->toIso8601String()] + $this->trip)
            ->assertJsonValidationErrors('scheduled_at');

        $this->api()->postJson('/api/v1/rider/fare-estimate', ['stops' => array_fill(0, 4, ['lat' => 40.75, 'lng' => -73.99])] + $this->trip)
            ->assertJsonValidationErrors('stops');

        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'rental', 'pickup' => $this->trip['pickup']])
            ->assertJsonValidationErrors('rental_hours');
    }

    public function test_disabled_product_is_rejected(): void
    {
        config(['ridex.features' => ['rental_rides' => false]]);
        Setting::create(['group' => 'features', 'key' => 'features.rental_rides', 'value' => '0', 'type' => 'boolean']);

        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'rental', 'pickup' => $this->trip['pickup'], 'rental_hours' => 2])
            ->assertJsonValidationErrors('ride_type');
    }

    public function test_rental_estimate_without_drop(): void
    {
        FarePlan::create(['vehicle_type_id' => $this->economy->id, 'service_type' => 'rental', 'base_fare' => 0, 'per_km' => 1, 'per_minute' => 0.2,
            'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0, 'rental_packages' => [['hours' => 2, 'km' => 20, 'price' => 40, 'extra_km' => 1.5, 'extra_minute' => 0.25]]]);

        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'rental', 'pickup' => $this->trip['pickup'], 'rental_hours' => 2])
            ->assertOk()->assertJsonPath('data.options.0.fare.total', 40)->assertJsonPath('data.route.source', 'none');
    }

    public function test_rental_packages_at_the_pickup_and_types_without_the_package_are_skipped(): void
    {
        $plan = ['service_type' => 'rental', 'base_fare' => 0, 'per_km' => 1, 'per_minute' => 0.2, 'minimum_fare' => 0, 'booking_fee' => 0, 'tax_percent' => 0];
        $package = fn (int $hours, float $price) => ['hours' => $hours, 'km' => $hours * 10, 'price' => $price, 'extra_km' => 1.5, 'extra_minute' => 0.25];
        FarePlan::create($plan + ['vehicle_type_id' => $this->economy->id, 'rental_packages' => [$package(2, 40), $package(4, 70)]]);
        $xl = VehicleType::create(['name' => 'XL', 'slug' => 'xl', 'service_types' => ['ride', 'rental']]);
        FarePlan::create($plan + ['vehicle_type_id' => $xl->id, 'rental_packages' => [$package(1, 30), $package(2, 55)]]);

        $this->api()->getJson('/api/v1/rider/rental-packages?lat=40.758&lng=-73.9855')->assertOk()->assertJsonPath('data.hours', [1, 2, 4]);
        $this->api()->getJson('/api/v1/rider/rental-packages?lat=0&lng=0')->assertStatus(422)->assertJsonPath('error_code', 'outside_service_area');

        // XL has no 4-hour package, so only Economy is offered for it.
        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'rental', 'pickup' => $this->trip['pickup'], 'rental_hours' => 4])
            ->assertOk()->assertJsonCount(1, 'data.options')->assertJsonPath('data.options.0.vehicle_type.slug', 'economy');
        $this->api()->postJson('/api/v1/rider/fare-estimate', ['ride_type' => 'rental', 'pickup' => $this->trip['pickup'], 'rental_hours' => 2])
            ->assertOk()->assertJsonCount(2, 'data.options');
    }

    public function test_valid_promo_is_applied(): void
    {
        PromoCode::create(['code' => 'WELCOME', 'title' => 'Welcome', 'discount_type' => 'fixed', 'discount_value' => 3]);

        $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip + ['promo_code' => 'welcome'])
            ->assertOk()
            ->assertJsonPath('data.promo.valid', true)
            ->assertJsonPath('data.options.0.promo_applied', true)
            ->assertJsonPath('data.options.0.fare.discount', 3);
    }

    public function test_invalid_promo_is_reported_but_estimate_still_works(): void
    {
        $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip + ['promo_code' => 'NOPE'])
            ->assertOk()
            ->assertJsonPath('data.promo.valid', false)
            ->assertJsonPath('data.promo.error_code', 'promo_invalid')
            ->assertJsonPath('data.options.0.promo_applied', false);
    }

    public function test_promo_rules(): void
    {
        $post = fn (string $code) => $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip + ['promo_code' => $code])->json('data.promo.error_code');

        PromoCode::create(['code' => 'OLD', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 1, 'expires_at' => now()->subDay()]);
        $this->assertSame('promo_expired', $post('OLD'));

        PromoCode::create(['code' => 'CAPPED', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 1, 'usage_limit' => 5])->forceFill(['used_count' => 5])->save();
        $this->assertSame('promo_exhausted', $post('CAPPED'));

        $once = PromoCode::create(['code' => 'ONCE', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 1]);
        $once->usages()->create(['user_id' => $this->rider->id, 'discount_amount' => 1]);
        $this->assertSame('promo_already_used', $post('ONCE'));

        PromoCode::create(['code' => 'FIRST', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 1, 'first_ride_only' => true]);
        Ride::create(['rider_id' => $this->rider->id, 'vehicle_type_id' => $this->economy->id, 'status' => RideStatus::Completed, 'pickup_address' => 'A', 'pickup_lat' => 1, 'pickup_lng' => 1, 'currency' => 'USD']);
        $this->assertSame('promo_first_ride_only', $post('FIRST'));

        PromoCode::create(['code' => 'ELSEWHERE', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 1, 'zone_ids' => [$this->airport->id]]);
        $this->assertSame('promo_not_applicable', $post('ELSEWHERE'));
    }

    public function test_promo_restricted_to_other_vehicle_type_is_not_applied(): void
    {
        PromoCode::create(['code' => 'LUX', 'title' => 'x', 'discount_type' => 'fixed', 'discount_value' => 5, 'vehicle_type_ids' => [999]]);

        $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip + ['promo_code' => 'LUX'])
            ->assertOk()->assertJsonPath('data.promo.valid', true)->assertJsonPath('data.options.0.promo_applied', false);
    }

    public function test_drivers_cannot_request_estimates(): void
    {
        $driver = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550000002']);
        $this->actingAsUser($driver);

        $this->api()->postJson('/api/v1/rider/fare-estimate', $this->trip)->assertForbidden();
    }
}
