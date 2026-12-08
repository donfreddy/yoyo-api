<?php

namespace App\Http\Requests\Admin;

use App\Enums\SurgeType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SurgeSettingRequest extends FormRequest
{
    /** Turns a blank zone or vehicle type into null (the rule then applies to all) and reads an unticked "active" as false. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'zone_id' => $this->input('zone_id') ?: null,
            'vehicle_type_id' => $this->input('vehicle_type_id') ?: null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * Admin surge rule form: name, type, a multiplier above 1 up to the global cap, optional zone and vehicle type, active flag.
     * Peak-hour rules also need weekdays and start and end times, manual rules a date range and demand rules a demand ratio.
     */
    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(SurgeType::class)],
            'multiplier' => ['required', 'numeric', 'min:1.01', 'max:'.max(1.01, (float) setting('surge.max_multiplier'))],
            'zone_id' => ['nullable', Rule::exists('zones', 'id')->whereNull('deleted_at')],
            'vehicle_type_id' => ['nullable', Rule::exists('vehicle_types', 'id')->whereNull('deleted_at')],
            'is_active' => ['boolean'],

            // peak_hour
            'days_of_week' => [$type === 'peak_hour' ? 'required' : 'nullable', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'between:1,7'],
            'start_time' => [$type === 'peak_hour' ? 'required' : 'nullable', 'date_format:H:i'],
            'end_time' => [$type === 'peak_hour' ? 'required' : 'nullable', 'date_format:H:i', 'different:start_time'],

            // manual
            'starts_at' => [$type === 'manual' ? 'required' : 'nullable', 'date'],
            'ends_at' => [$type === 'manual' ? 'required' : 'nullable', 'date', 'after:starts_at'],

            // demand
            'demand_ratio' => [$type === 'demand' ? 'required' : 'nullable', 'numeric', 'min:0.1', 'max:100'],
        ];
    }

    /** Names the global multiplier cap (Settings, Surge) when the multiplier is above it. */
    public function messages(): array
    {
        return ['multiplier.max' => __('The multiplier cannot exceed the global cap of :max× (Settings → Surge).', ['max' => setting('surge.max_multiplier')])];
    }

    /** Store only the fields for the selected rule type. */
    public function ruleData(): array
    {
        $data = $this->safe()->only(['name', 'type', 'multiplier', 'zone_id', 'vehicle_type_id', 'is_active']);
        $type = $this->input('type');

        return $data + [
            'days_of_week' => $type === 'peak_hour' ? array_map('intval', $this->validated('days_of_week')) : null,
            'start_time' => $type === 'peak_hour' ? $this->validated('start_time').':00' : null,
            'end_time' => $type === 'peak_hour' ? $this->validated('end_time').':00' : null,
            'starts_at' => $type === 'manual' ? $this->validated('starts_at') : null,
            'ends_at' => $type === 'manual' ? $this->validated('ends_at') : null,
            'demand_ratio' => $type === 'demand' ? $this->validated('demand_ratio') : null,
        ];
    }
}
