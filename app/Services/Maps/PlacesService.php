<?php

namespace App\Services\Maps;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Google Places API (New) and Geocoding proxied through the backend so the app never ships the key.
 * Without a server key, search returns nothing and reverse geocoding returns coordinates.
 */
class PlacesService
{
    /** Places API (New) accepts URL-safe base64 session tokens of up to 36 characters. */
    public const SESSION_TOKEN_PATTERN = '/^[A-Za-z0-9_-]{1,36}$/';

    private const AUTOCOMPLETE_URL = 'https://places.googleapis.com/v1/places:autocomplete';

    private const AUTOCOMPLETE_FIELD_MASK = 'suggestions.placePrediction.placeId,suggestions.placePrediction.text.text,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.distanceMeters';

    private const DETAILS_URL = 'https://places.googleapis.com/v1/places/';

    private const DETAILS_FIELD_MASK = 'displayName,formattedAddress,location';

    // Largest location-bias circle Places API (New) accepts.
    private const MAX_BIAS_RADIUS_METERS = 50000;

    private const GEOCODE_URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    // Plus codes such as "QCH8+J37", which Google adds for places without a house number; riders can't read them.
    private const PLUS_CODE_PATTERN = '/\b[23456789CFGHJMPQRVWX]{2,8}\+[23456789CFGHJMPQRVWX]{2,3}\b,?\s*/';

    /**
     * Suggestions for what the rider typed, biased to $near and with each place's distance from it; nearest first when
     * map.autocomplete_nearby_first is on (places without a distance keep Google's order after them).
     *
     * @return array<int, array{place_id: string, title: string, subtitle: ?string, distance_m: ?int}>
     */
    public function autocomplete(string $query, ?GeoPoint $near, ?string $sessionToken): array
    {
        $radius = min((int) setting('map.autocomplete_radius_km') * 1000, self::MAX_BIAS_RADIUS_METERS);

        $body = $this->google(fn (string $apiKey) => MapsService::googleRequest($apiKey, self::AUTOCOMPLETE_FIELD_MASK)
            ->post(self::AUTOCOMPLETE_URL, array_filter([
                'input' => $query,
                'locationBias' => $near ? ['circle' => ['center' => $near->toLatLng(), 'radius' => $radius]] : null,
                'origin' => $near?->toLatLng(),
                'sessionToken' => $sessionToken,
                'languageCode' => app()->getLocale(),
            ])));

        $suggestions = collect($body['suggestions'] ?? [])->pluck('placePrediction')->filter()->values()->map(fn (array $p) => [
            'place_id' => $p['placeId'],
            'title' => $p['structuredFormat']['mainText']['text'] ?? $p['text']['text'],
            'subtitle' => $p['structuredFormat']['secondaryText']['text'] ?? null,
            'distance_m' => isset($p['distanceMeters']) ? (int) $p['distanceMeters'] : null,
        ]);

        if (! $near || ! setting('map.autocomplete_nearby_first')) {
            return $suggestions->all();
        }

        // Stable: equal distances and unknown ones keep Google's relevance order.
        return $suggestions->sortBy([
            fn (array $a, array $b) => ($a['distance_m'] === null) <=> ($b['distance_m'] === null),
            fn (array $a, array $b) => ($a['distance_m'] ?? 0) <=> ($b['distance_m'] ?? 0),
        ])->values()->all();
    }

    /** @return array{place_id: string, name: ?string, address: string, lat: float, lng: float}|null */
    public function details(string $placeId, ?string $sessionToken): ?array
    {
        return Cache::remember("ridex.place.{$placeId}.".app()->getLocale(), now()->addHours((int) setting('map.places_cache_hours')), function () use ($placeId, $sessionToken) {
            $place = $this->google(fn (string $apiKey) => MapsService::googleRequest($apiKey, self::DETAILS_FIELD_MASK)
                ->get(self::DETAILS_URL.rawurlencode($placeId), array_filter([
                    'sessionToken' => $sessionToken,
                    'languageCode' => app()->getLocale(),
                ])));

            return isset($place['location'], $place['formattedAddress']) ? [
                'place_id' => $placeId,
                'name' => $place['displayName']['text'] ?? null,
                'address' => self::withoutPlusCode($place['formattedAddress']),
                'lat' => (float) $place['location']['latitude'],
                'lng' => (float) $place['location']['longitude'],
            ] : null;
        });
    }

    /** Human-readable address for a GPS fix (e.g. "Current location" as pickup); the coordinates while no address is known. */
    public function reverse(GeoPoint $point): string
    {
        return $this->reverseAddress($point) ?? $point->toString();
    }

    /** Google's address for a spot, cached per ~11 m and language; null without a key or when Google has none. */
    public function reverseAddress(GeoPoint $point): ?string
    {
        $key = 'ridex.geocode.'.round($point->lat, 4).','.round($point->lng, 4).'.'.app()->getLocale();

        // Only real addresses are cached, so a failed lookup is tried again next time.
        return Cache::remember($key, now()->addHours((int) setting('map.places_cache_hours')), function () use ($point) {
            $body = $this->google(fn (string $apiKey) => Http::timeout(MapsService::HTTP_TIMEOUT_SECONDS)
                ->get(self::GEOCODE_URL, ['latlng' => $point->toString(), 'language' => app()->getLocale(), 'key' => $apiKey]));

            return self::readableAddress($body['results'] ?? []);
        });
    }

    /**
     * Google's most precise address for a spot, skipping results that are only a plus code ("QCH8+H3 Dhaka").
     *
     * @param  array<int, array{types?: string[], formatted_address?: string}>  $results
     */
    private static function readableAddress(array $results): ?string
    {
        $result = collect($results)->first(fn (array $r) => ! in_array('plus_code', $r['types'] ?? [], true)) ?? $results[0] ?? null;

        return isset($result['formatted_address']) ? self::withoutPlusCode($result['formatted_address']) : null;
    }

    /** "QCH8+J37, Rd 08, Dhaka" becomes "Rd 08, Dhaka"; an address that is only a plus code stays as it is. */
    private static function withoutPlusCode(string $address): string
    {
        $readable = trim((string) preg_replace(self::PLUS_CODE_PATTERN, '', $address), ' ,');

        return $readable === '' ? $address : $readable;
    }

    /**
     * Decoded body of a successful Google call, or null (no key or error).
     *
     * @param  callable(string): Response  $send  receives the server key
     */
    private function google(callable $send): ?array
    {
        $apiKey = MapsService::serverKey();
        if (! $apiKey) {
            return null;
        }

        try {
            $response = $send($apiKey);
        } catch (Throwable $e) {
            Log::warning('Google Places error: '.$e->getMessage());

            return null;
        }

        // Places (New) reports errors with HTTP codes; Geocoding in the body's status.
        $status = $response->json('status');
        if ($response->failed() || ($status !== null && ! in_array($status, ['OK', 'ZERO_RESULTS'], true))) {
            Log::warning('Google Places failed', ['status' => $status ?? $response->status(), 'error' => $response->json('error.message') ?? $response->json('error_message')]);

            return null;
        }

        return $response->json();
    }
}
