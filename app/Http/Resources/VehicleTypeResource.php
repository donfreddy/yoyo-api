<?php

namespace App\Http\Resources;

use App\Models\VehicleType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehicleType */
class VehicleTypeResource extends JsonResource
{
    /** A vehicle type: name, slug, description, capacity, icon, map icon, image and the services it offers. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'capacity' => $this->capacity,
            'icon_url' => $this->icon_url,
            // Top-down and nose up: the apps turn it to the driver's heading (null: they draw a car or motorbike).
            'map_icon_url' => $this->map_icon_url,
            'image_url' => $this->image_url,
            'service_types' => $this->service_types,
        ];
    }
}
