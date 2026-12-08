<?php

namespace App\Http\Resources;

use App\Models\Ride;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A completed trip as a line on the driver's earnings screen. @mixin Ride */
class EarningTripResource extends JsonResource
{
    /** Booking number, addresses, payment method, fare, commission, driver earning, tip, distance (actual, else estimated) and finish time. */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'booking_number' => $this->booking_number,
            'pickup_address' => $this->pickup_address,
            'drop_address' => $this->drop_address,
            'payment_method' => $this->payment_method->value,
            'fare' => (float) $this->total_fare,
            'commission' => (float) $this->commission_amount,
            'earning' => (float) $this->driver_earning,
            'tip' => (float) $this->tip_amount,
            'distance_km' => (float) ($this->actual_distance_km ?? $this->estimated_distance_km),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
