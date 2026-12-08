<?php

namespace App\Http\Resources;

use App\Models\SavedCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SavedCard */
class SavedCardResource extends JsonResource
{
    /** A rider's saved card: brand, last four digits, expiry and default flag; the gateway's customer and card IDs are never sent. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'brand' => $this->brand,
            'last4' => $this->last4,
            'exp_month' => $this->exp_month,
            'exp_year' => $this->exp_year,
            'is_default' => $this->is_default,
        ];
    }
}
