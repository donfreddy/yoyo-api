<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** An incoming ride offer on the driver's countdown screen. @mixin \App\Models\RideRequest */
class RideRequestResource extends JsonResource
{
    /**
     * The offer's status, expiry, seconds left and timeout, distance and ETA to pickup, and the ride's type, places and estimates.
     * Includes the driver's estimated earning, the surge and the rider's name, rating and photo, but not the rider's phone.
     */
    public function toArray(Request $request): array
    {
        $ride = $this->ride;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at->toIso8601String(),
            'seconds_remaining' => $this->secondsRemaining(),
            'timeout_seconds' => (int) setting('dispatch.request_timeout_seconds'),
            'distance_to_pickup_km' => $this->distance_km,
            'eta_to_pickup_min' => $this->eta_minutes,
            'ride' => [
                'uuid' => $ride->uuid,
                'ride_type' => $ride->ride_type->value,
                'scheduled_at' => $ride->scheduled_at?->toIso8601String(),
                'rental_hours' => $ride->rental_hours,
                'is_round_trip' => $ride->is_round_trip,
                'pickup' => ['address' => $ride->pickup_address, 'lat' => $ride->pickup_lat, 'lng' => $ride->pickup_lng, 'note' => $ride->pickup_note],
                'drop' => $ride->drop_lat !== null ? ['address' => $ride->drop_address ?? '', 'lat' => $ride->drop_lat, 'lng' => $ride->drop_lng] : null,
                'stops_count' => $ride->stops_count ?? $ride->stops()->count(),
                'passenger_count' => $ride->passenger_count,
                'luggage_count' => $ride->luggage_count,
                'distance_km' => (float) $ride->estimated_distance_km,
                'duration_min' => $ride->estimated_duration_min,
                'payment_method' => $ride->payment_method->value,
                'estimated_earning' => (float) ($ride->fare_breakdown['driver_earning'] ?? 0),
                'currency' => $ride->currency,
                'surge_multiplier' => (float) $ride->surge_multiplier,
                'rider' => ['name' => $ride->rider?->name, 'rating' => (float) $ride->rider?->rating, 'avatar_url' => $ride->rider?->avatar_url],
            ],
        ];
    }
}
