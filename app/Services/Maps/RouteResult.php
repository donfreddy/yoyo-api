<?php

namespace App\Services\Maps;

final readonly class RouteResult
{
    /** Distance in km, duration in whole minutes, the encoded route line and where the route came from. */
    public function __construct(
        public float $distanceKm,
        public int $durationMin,
        public ?string $polyline,   // Google encoded polyline (null for the straight-line fallback)
        public string $source,      // "google" | "straight_line"
    ) {}

    /** The route as snake_case keys for quotes and API responses, with the distance rounded to 2 decimals. */
    public function toArray(): array
    {
        return [
            'distance_km' => round($this->distanceKm, 2),
            'duration_min' => $this->durationMin,
            'polyline' => $this->polyline,
            'source' => $this->source,
        ];
    }
}
