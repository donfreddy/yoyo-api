<?php

namespace App\Http\Resources;

use App\Models\PromoCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PromoCode */
class PromoCodeResource extends JsonResource
{
    /** A rider-facing promo: code, title, discount terms, minimum fare, first ride only, a label like "20% off" and expiry; no usage limits. */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'discount_type' => $this->discount_type->value,
            'discount_value' => $this->discount_value,
            'max_discount' => $this->max_discount,
            'min_fare' => $this->min_fare,
            'first_ride_only' => $this->first_ride_only,
            'label' => $this->discountLabel(),
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
