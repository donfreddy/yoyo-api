<?php

namespace App\Http\Resources;

use App\Models\LostItem;
use App\Models\Ride;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LostItem */
class LostItemResource extends JsonResource
{
    /** A lost item report for the rider or driver: item, description, contact phone, status, driver's response, the ride when loaded. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_name' => $this->item_name,
            'description' => $this->description,
            'contact_phone' => $this->contact_phone,
            'status' => $this->status->value,
            'driver_response' => $this->driver_response,
            'ride' => $this->whenLoaded('ride', fn (Ride $ride) => [
                'uuid' => $ride->uuid,
                'booking_number' => $ride->booking_number,
                'pickup_address' => $ride->pickup_address,
                'drop_address' => $ride->drop_address,
                'completed_at' => $ride->completed_at?->toIso8601String(),
            ]),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
