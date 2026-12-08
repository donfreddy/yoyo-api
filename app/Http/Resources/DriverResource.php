<?php

namespace App\Http\Resources;

use App\Models\Driver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Driver */
class DriverResource extends JsonResource
{
    /** Nested in a driver's own profile: approval status and reason, city, online and on-trip flags, current vehicle and trip stats. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'approval_status' => $this->approval_status->value,
            'rejection_reason' => $this->rejection_reason,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'city_id' => $this->city_id,
            'is_online' => $this->is_online,
            'is_on_trip' => $this->is_on_trip,
            'current_vehicle_id' => $this->current_vehicle_id,
            'current_vehicle' => new VehicleResource($this->whenLoaded('currentVehicle')),
            'stats' => [
                'total_trips' => $this->total_trips,
                'acceptance_rate' => $this->acceptance_rate,
                'total_earnings' => (float) $this->total_earnings,
            ],
        ];
    }
}
