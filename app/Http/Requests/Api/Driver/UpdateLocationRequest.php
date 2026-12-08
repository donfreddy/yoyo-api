<?php

namespace App\Http\Requests\Api\Driver;

use Illuminate\Foundation\Http\FormRequest;

/** A single fix ({lat, lng, heading}) or an offline-buffered batch ({points: [...]}). */
class UpdateLocationRequest extends FormRequest
{
    /** Approved driver GPS: one point (lat, lng, heading, time) or a batch up to the max batch size, plus a mock-location flag. */
    public function rules(): array
    {
        $batch = $this->has('points');
        $point = fn (string $prefix) => [
            "{$prefix}lat" => ['required', 'numeric', 'between:-90,90'],
            "{$prefix}lng" => ['required', 'numeric', 'between:-180,180'],
            "{$prefix}heading" => ['nullable', 'integer', 'between:0,359'],
            "{$prefix}recorded_at" => ['nullable', 'date'],
        ];

        return ['is_mock' => ['nullable', 'boolean']] + ($batch
            ? ['points' => ['required', 'array', 'min:1', 'max:'.(int) setting('tracking.max_batch_points')]] + $point('points.*.')
            : $point(''));
    }

    /** @return array<int, array{lat: float, lng: float, heading?: ?int, recorded_at?: ?string}> */
    public function points(): array
    {
        return $this->has('points') ? $this->validated('points') : [$this->safe()->only(['lat', 'lng', 'heading', 'recorded_at'])];
    }
}
