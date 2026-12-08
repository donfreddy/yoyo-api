<?php

namespace App\Http\Requests\Api\Driver;

use Illuminate\Foundation\Http\FormRequest;

class CompleteTripRequest extends FormRequest
{
    /** Input sanity bound only; the billable distance is capped by TripService. */
    private const MAX_REPORTED_KM = 10000;

    /** Approved driver ending a trip: the kilometres driven (TripService caps what is billed) and optional tolls up to the tolls limit. */
    public function rules(): array
    {
        return [
            'distance_km' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_REPORTED_KM],
            'tolls' => ['nullable', 'numeric', 'min:0', 'max:'.(float) setting('ride.max_tolls')],
        ];
    }
}
