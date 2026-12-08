<?php

namespace App\Http\Resources;

use App\Models\SosAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SosAlert */
class SosAlertResource extends JsonResource
{
    /** The SOS alert's ID, status and time, as confirmed to the app; admin notes are not sent. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
