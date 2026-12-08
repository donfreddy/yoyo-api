<?php

namespace App\Http\Resources;

use App\Models\RideStop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RideStop */
class RideStopResource extends JsonResource
{
    /** A stop on the ride: its order, address, coordinates and when the driver reached it (null until then). */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order' => $this->sort_order,
            'address' => $this->address,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'arrived_at' => $this->arrived_at?->toIso8601String(),
        ];
    }
}
