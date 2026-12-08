<?php

namespace App\Http\Requests\Admin;

use App\Models\ZoneFare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** A fixed fare between two different zones, for one vehicle type or all; one per direction and type. */
class ZoneFareRequest extends FormRequest
{
    /** Two different zones, an optional vehicle type, the amount and the three switches. */
    public function rules(): array
    {
        return [
            'pickup_zone_id' => ['required', 'integer', 'exists:zones,id'],
            'drop_zone_id' => ['required', 'integer', 'exists:zones,id', 'different:pickup_zone_id'],
            'vehicle_type_id' => ['nullable', 'integer', 'exists:vehicle_types,id'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'both_ways' => ['boolean'],
            'apply_surge' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /** No second fare for the same zones and vehicle type (the database treats an empty type as different every time). */
    public function after(): array
    {
        return [function (Validator $validator) {
            $exists = ZoneFare::query()
                ->where('pickup_zone_id', $this->input('pickup_zone_id'))
                ->where('drop_zone_id', $this->input('drop_zone_id'))
                ->where(fn ($q) => $this->filled('vehicle_type_id') ? $q->where('vehicle_type_id', $this->input('vehicle_type_id')) : $q->whereNull('vehicle_type_id'))
                ->when($this->route('zoneFare'), fn ($q, ZoneFare $fare) => $q->whereKeyNot($fare->id))
                ->exists();
            if ($exists) {
                $validator->errors()->add('drop_zone_id', __('These zones already have a fixed fare for this vehicle type.'));
            }
        }];
    }

    /** The validated fields with the switches read as booleans. */
    public function fareData(): array
    {
        return [
            ...$this->safe()->only(['pickup_zone_id', 'drop_zone_id', 'vehicle_type_id', 'amount']),
            'both_ways' => $this->boolean('both_ways'),
            'apply_surge' => $this->boolean('apply_surge'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
