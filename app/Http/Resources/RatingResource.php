<?php

namespace App\Http\Resources;

use App\Models\Rating;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Rating */
class RatingResource extends JsonResource
{
    /** The stars, review, tags and date of a rating, without who gave or received it. */
    public function toArray(Request $request): array
    {
        return [
            'rating' => $this->rating,
            'review' => $this->review,
            'tags' => $this->tags ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
