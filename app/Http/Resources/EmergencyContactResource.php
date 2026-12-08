<?php

namespace App\Http\Resources;

use App\Models\EmergencyContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EmergencyContact */
class EmergencyContactResource extends JsonResource
{
    /** A rider's emergency contact: name, country code and phone, relationship and whether trips are shared with them automatically. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'country_code' => $this->country_code,
            'phone' => $this->phone,
            'relationship' => $this->relationship,
            'auto_share_trips' => $this->auto_share_trips,
        ];
    }
}
