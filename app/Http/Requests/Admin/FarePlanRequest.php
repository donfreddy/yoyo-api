<?php

namespace App\Http\Requests\Admin;

use App\Enums\ServiceType;
use App\Models\FarePlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class FarePlanRequest extends FormRequest
{
    /** Turns a blank zone into null (the default plan), reads an unticked "active" as false and drops empty rental package rows. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'zone_id' => $this->input('zone_id') ?: null,
            'is_active' => $this->boolean('is_active'),
            // Drop empty rental package rows added in the form.
            'rental_packages' => array_values(array_filter((array) $this->input('rental_packages', []), fn ($p) => filled($p['hours'] ?? null))),
        ]);
    }

    /**
     * Admin fare plan form: vehicle type, optional zone, service, fares and fees, tax, waiting and cancellation terms, commission.
     * Rental plans need at least one hourly package; outstation plans need their one-way and round-trip per-km rates.
     */
    public function rules(): array
    {
        $money = ['required', 'numeric', 'min:0', 'max:1000000'];
        $service = $this->input('service_type');

        return [
            'vehicle_type_id' => ['required', Rule::exists('vehicle_types', 'id')->whereNull('deleted_at')],
            'zone_id' => ['nullable', Rule::exists('zones', 'id')->whereNull('deleted_at')],
            'service_type' => ['required', Rule::enum(ServiceType::class)],
            'base_fare' => $money,
            'base_distance_km' => ['required', 'numeric', 'min:0', 'max:1000'],
            'per_km' => $money,
            'per_minute' => $money,
            'minimum_fare' => $money,
            'booking_fee' => $money,
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'free_waiting_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'waiting_charge_per_minute' => $money,
            'cancellation_fee' => $money,
            'free_cancellation_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'commission_type' => ['required', Rule::in(['percentage', 'fixed'])],
            'commission_value' => ['required', 'numeric', 'min:0', $this->input('commission_type') === 'percentage' ? 'max:100' : 'max:1000000'],
            'is_active' => ['boolean'],

            'rental_packages' => [$service === 'rental' ? 'required' : 'nullable', 'array', $service === 'rental' ? 'min:1' : 'min:0'],
            'rental_packages.*.hours' => ['required', 'integer', 'min:1', 'max:'.config('ridex.ride.max_rental_hours'), 'distinct'],
            'rental_packages.*.km' => ['required', 'numeric', 'min:0'],
            'rental_packages.*.price' => ['required', 'numeric', 'min:0'],
            'rental_packages.*.extra_km' => ['required', 'numeric', 'min:0'],
            'rental_packages.*.extra_minute' => ['required', 'numeric', 'min:0'],

            'outstation_settings' => [$service === 'outstation' ? 'required' : 'nullable', 'array'],
            'outstation_settings.per_km_one_way' => [$service === 'outstation' ? 'required' : 'nullable', 'numeric', 'min:0'],
            'outstation_settings.per_km_round_trip' => [$service === 'outstation' ? 'required' : 'nullable', 'numeric', 'min:0'],
            'outstation_settings.driver_allowance_per_day' => ['nullable', 'numeric', 'min:0'],
            'outstation_settings.night_charge' => ['nullable', 'numeric', 'min:0'],
            'outstation_settings.min_km_per_day' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * One plan per (vehicle type, zone, service). Checked here because MySQL unique
     * indexes treat NULL zone_ids (default plans) as distinct.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $duplicate = FarePlan::query()
                ->where('vehicle_type_id', $this->input('vehicle_type_id'))
                ->where('zone_id', $this->input('zone_id'))
                ->where('service_type', $this->input('service_type'))
                ->when($this->route('farePlan'), fn ($q, $plan) => $q->whereKeyNot($plan->id))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('zone_id', __('A fare plan for this vehicle type, zone and service already exists.'));
            }
        }];
    }

    /** Only the fields relevant to the chosen service are stored. */
    public function planData(): array
    {
        $data = $this->safe()->except(['rental_packages', 'outstation_settings']);
        $data['rental_packages'] = $this->input('service_type') === 'rental'
            ? collect($this->validated('rental_packages'))->map(fn ($p) => ['hours' => (int) $p['hours']] + array_map('floatval', $p))->sortBy('hours')->values()->all()
            : null;
        $data['outstation_settings'] = $this->input('service_type') === 'outstation'
            ? array_map('floatval', array_filter($this->validated('outstation_settings'), fn ($v) => $v !== null))
            : null;

        return $data;
    }
}
