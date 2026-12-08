<?php

namespace Tests\Unit\Pricing;

use App\Services\Maps\GeoPoint;
use App\Services\Maps\MapsService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapsServiceTest extends TestCase
{
    private GeoPoint $a;

    private GeoPoint $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = new GeoPoint(40.758, -73.9855);   // Times Square
        $this->b = new GeoPoint(40.7069, -74.0113);  // Wall Street
        config(['ridex.map.fallback_road_factor' => 1.3, 'ridex.map.fallback_speed_kmh' => 25]);
    }

    public function test_haversine_distance(): void
    {
        $this->assertEqualsWithDelta(6.08, $this->a->distanceTo($this->b), 0.05);
    }

    public function test_straight_line_fallback_without_key(): void
    {
        config(['services.google_maps.server_key' => null]);
        Http::fake();

        $route = app(MapsService::class)->route($this->a, $this->b);

        $this->assertSame('straight_line', $route->source);
        $this->assertEqualsWithDelta(6.08 * 1.3, $route->distanceKm, 0.1);
        $this->assertSame((int) ceil($route->distanceKm / 25 * 60), $route->durationMin);
        Http::assertNothingSent();
    }

    public function test_google_routes_api_with_a_stop(): void
    {
        config(['services.google_maps.server_key' => 'test-key']);
        Http::fake(['routes.googleapis.com/*' => Http::response([
            'routes' => [['distanceMeters' => 8000, 'duration' => '1500s', 'polyline' => ['encodedPolyline' => 'abc123']]],
        ])]);

        $route = app(MapsService::class)->route($this->a, $this->b, [new GeoPoint(40.73, -74.0)]);

        $this->assertSame('google', $route->source);
        $this->assertSame(8.0, $route->distanceKm);
        $this->assertSame(25, $route->durationMin);
        $this->assertSame('abc123', $route->polyline);
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && $req->url() === 'https://routes.googleapis.com/directions/v2:computeRoutes'
            && $req->hasHeader('X-Goog-Api-Key', 'test-key')
            && str_contains($req->header('X-Goog-FieldMask')[0], 'routes.distanceMeters')
            && $req['travelMode'] === 'DRIVE'
            && $req['origin']['location']['latLng'] === ['latitude' => 40.758, 'longitude' => -73.9855]
            && $req['intermediates'][0]['location']['latLng']['latitude'] === 40.73);
    }

    public function test_google_error_falls_back(): void
    {
        config(['services.google_maps.server_key' => 'test-key']);
        Http::fake(['*' => Http::response(['error' => ['code' => 403, 'message' => 'Routes API is not enabled', 'status' => 'PERMISSION_DENIED']], 403)]);

        $this->assertSame('straight_line', app(MapsService::class)->route($this->a, $this->b)->source);
    }

    public function test_no_route_found_falls_back(): void
    {
        config(['services.google_maps.server_key' => 'test-key']);
        Http::fake(['*' => Http::response([])]);

        $this->assertSame('straight_line', app(MapsService::class)->route($this->a, $this->b)->source);
    }

    public function test_routes_are_cached(): void
    {
        config(['services.google_maps.server_key' => 'test-key']);
        Http::fake(['*' => Http::response(['routes' => [['distanceMeters' => 1000, 'duration' => '60s']]])]);

        app(MapsService::class)->route($this->a, $this->b);
        app(MapsService::class)->route($this->a, $this->b);

        Http::assertSentCount(1);
    }
}
