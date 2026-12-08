<?php

namespace App\Services\Maps;

/** Immutable latitude / longitude pair. */
final readonly class GeoPoint
{
    private const KM_PER_DEGREE = 111.0;

    /** Latitude and longitude in decimal degrees. */
    public function __construct(public float $lat, public float $lng) {}

    /** A point from validated input with "lat" and "lng" keys. */
    public static function from(array $point): self
    {
        return new self((float) $point['lat'], (float) $point['lng']);
    }

    /** Great-circle distance in km (Haversine formula, Earth radius 6371 km). */
    public function distanceTo(self $other): float
    {
        $dLat = deg2rad($other->lat - $this->lat);
        $dLng = deg2rad($other->lng - $this->lng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->lat)) * cos(deg2rad($other->lat)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Box around the point for indexed pre-filtering: 1° latitude ≈ 111 km, longitude degrees shrink with cos(lat).
     *
     * @return array{0: float, 1: float, 2: float, 3: float} [minLat, maxLat, minLng, maxLng]
     */
    public function boundingBox(float $radiusKm): array
    {
        $latDelta = $radiusKm / self::KM_PER_DEGREE;
        $lngDelta = $radiusKm / (self::KM_PER_DEGREE * max(cos(deg2rad($this->lat)), 0.00001));

        return [$this->lat - $latDelta, $this->lat + $latDelta, $this->lng - $lngDelta, $this->lng + $lngDelta];
    }

    /** "lat,lng" rounded to 6 decimals, as the Geocoding API takes it and as the fallback address text. */
    public function toString(): string
    {
        return round($this->lat, 6).','.round($this->lng, 6);
    }

    /** @return array{latitude: float, longitude: float} Google's LatLng object (Routes / Places API) */
    public function toLatLng(): array
    {
        return ['latitude' => round($this->lat, 6), 'longitude' => round($this->lng, 6)];
    }
}
