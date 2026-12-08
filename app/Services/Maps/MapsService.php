<?php

namespace App\Services\Maps;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Google Routes API when a server key is set; otherwise (or on failure) a straight-line estimate so fares
 * still quote without a Maps key. Cached per route (coords rounded to ~11 m) as riders re-request estimates.
 */
class MapsService
{
    private const ROUTES_URL = 'https://routes.googleapis.com/directions/v2:computeRoutes';

    private const ROUTES_FIELD_MASK = 'routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline';

    public const HTTP_TIMEOUT_SECONDS = 8;

    /** Google key for server-side calls (admin setting first, then .env). */
    public static function serverKey(): ?string
    {
        return setting('map.google_api_key_server') ?: config('services.google_maps.server_key');
    }

    /** Request to a Google API that takes the key and a response field mask as headers (Routes, Places (New)). */
    public static function googleRequest(string $apiKey, string $fieldMask): PendingRequest
    {
        return Http::timeout(self::HTTP_TIMEOUT_SECONDS)->acceptJson()->withHeaders([
            'X-Goog-Api-Key' => $apiKey,
            'X-Goog-FieldMask' => $fieldMask,
        ]);
    }

    /** @param  array<int, GeoPoint>  $stops */
    public function route(GeoPoint $origin, GeoPoint $destination, array $stops = []): RouteResult
    {
        $key = 'ridex.route.'.md5(implode('|', array_map(
            fn (GeoPoint $p) => round($p->lat, 4).','.round($p->lng, 4),
            [$origin, ...$stops, $destination]
        )));

        return Cache::remember($key, now()->addMinutes((int) config('ridex.map.route_cache_minutes', 10)), function () use ($origin, $destination, $stops) {
            return $this->google($origin, $destination, $stops) ?? $this->straightLine($origin, $destination, $stops);
        });
    }

    /** @param  array<int, GeoPoint>  $stops */
    public function straightLine(GeoPoint $origin, GeoPoint $destination, array $stops = []): RouteResult
    {
        $points = [$origin, ...$stops, $destination];
        $km = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $km += $points[$i - 1]->distanceTo($points[$i]);
        }

        $km *= (float) setting('map.fallback_road_factor');
        $speed = max(1.0, (float) setting('map.fallback_speed_kmh'));

        return new RouteResult(round($km, 2), (int) max(1, ceil($km / $speed * 60)), null, 'straight_line');
    }

    /** @param  array<int, GeoPoint>  $stops */
    private function google(GeoPoint $origin, GeoPoint $destination, array $stops): ?RouteResult
    {
        $apiKey = self::serverKey();
        if (! $apiKey) {
            return null;
        }

        $waypoint = fn (GeoPoint $point) => ['location' => ['latLng' => $point->toLatLng()]];

        try {
            $response = self::googleRequest($apiKey, self::ROUTES_FIELD_MASK)->post(self::ROUTES_URL, array_filter([
                'origin' => $waypoint($origin),
                'destination' => $waypoint($destination),
                'intermediates' => array_map($waypoint, $stops),
                'travelMode' => 'DRIVE',
            ]));

            $route = $response->json('routes.0');
            if ($response->failed() || $route === null) {
                Log::warning('Google Routes failed, using straight-line estimate', ['status' => $response->status(), 'error' => $response->json('error.message')]);

                return null;
            }

            // Zero values are omitted from the JSON; duration is a string such as "165s".
            return new RouteResult(
                round(($route['distanceMeters'] ?? 0) / 1000, 2),
                (int) max(1, ceil((float) rtrim($route['duration'] ?? '0s', 's') / 60)),
                $route['polyline']['encodedPolyline'] ?? null,
                'google',
            );
        } catch (Throwable $e) {
            Log::warning('Google Routes error, using straight-line estimate: '.$e->getMessage());

            return null;
        }
    }
}
