<?php

namespace App\Http\Requests\Api;

use App\Models\Rating;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** 1–5 stars, an optional review and tags from the rater's list in config('ridex.ratings.tags'). */
class RateRideRequest extends FormRequest
{
    /** Rider or driver rating the other side: stars, an optional review up to the length setting and tags from the rater's own list. */
    public function rules(): array
    {
        $raterType = $this->user()->user_type->value;

        return [
            'rating' => ['required', 'integer', 'between:'.Rating::MIN_STARS.','.Rating::MAX_STARS],
            'review' => ['nullable', 'string', 'max:'.(int) setting('ratings.review_max_length')],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'distinct', Rule::in(array_keys(config("ridex.ratings.tags.{$raterType}", [])))],
        ];
    }
}
