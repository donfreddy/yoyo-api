<?php

namespace App\Http\Requests\Admin;

use App\Models\Zone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class ZoneRequest extends FormRequest
{
    // Same precision as the zones' bounding-box columns (about 1 cm).
    private const COORDINATE_DECIMALS = 7;

    /** The map editor posts the polygon as a JSON string. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'coordinates' => json_decode((string) $this->input('coordinates'), true),
            'is_airport' => $this->boolean('is_airport'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** Admin zone form: name, an existing city, a polygon of MIN_POINTS to MAX_POINTS points, priority, airport flag and fee, active flag. */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'coordinates' => ['required', 'array', 'min:'.Zone::MIN_POINTS, 'max:'.Zone::MAX_POINTS],
            'coordinates.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'coordinates.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'priority' => ['required', 'integer', 'min:0', 'max:999'],
            'is_airport' => ['boolean'],
            'airport_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'is_active' => ['boolean'],
        ];
    }

    /** One "draw the zone on the map" message for a missing, malformed or too short polygon. */
    public function messages(): array
    {
        $draw = __('Draw the zone on the map: click at least :min points.', ['min' => Zone::MIN_POINTS]);

        return ['coordinates.required' => $draw, 'coordinates.array' => $draw, 'coordinates.min' => $draw];
    }

    /** Zone attributes; the airport fee lives in `settings`, next to any other per-zone values. */
    public function zoneData(?Zone $zone = null): array
    {
        $settings = Arr::except($zone?->settings ?? [], 'airport_fee');
        if ($this->boolean('is_airport') && $this->filled('airport_fee')) {
            $settings['airport_fee'] = (float) $this->validated('airport_fee');
        }

        return $this->safe()->only(['name', 'city_id', 'priority', 'is_airport', 'is_active']) + [
            'coordinates' => array_map(fn (array $point) => [
                'lat' => round((float) $point['lat'], self::COORDINATE_DECIMALS),
                'lng' => round((float) $point['lng'], self::COORDINATE_DECIMALS),
            ], $this->validated('coordinates')),
            'settings' => $settings ?: null,
        ];
    }
}
