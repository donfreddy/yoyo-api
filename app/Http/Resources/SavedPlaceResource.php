<?php

namespace App\Http\Resources;

use App\Models\SavedPlace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SavedPlace */
class SavedPlaceResource extends JsonResource
{
    /** A rider's saved place: label (home, work or other), name, address and coordinates. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'name' => $this->name,
            'address' => $this->address,
            'lat' => $this->lat,
            'lng' => $this->lng,
        ];
    }
}
