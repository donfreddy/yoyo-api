<?php

namespace App\Http\Requests\Api\Driver;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or update (PUT/PATCH, all fields optional) a driver vehicle. */
class VehicleRequest extends FormRequest
{
    /** Upper-cases the plate number and strips spaces and symbols, so one plate cannot be added twice in different spellings. */
    protected function prepareForValidation(): void
    {
        if ($this->has('plate_number')) {
            // "abc 123" and "ABC-123" are the same plate.
            $this->merge(['plate_number' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input('plate_number')))]);
        }
    }

    /** Driver vehicle: active type, make, model, year, colour, unique plate, seats and photo; on update only the fields sent are checked. */
    public function rules(): array
    {
        $vehicle = $this->route('vehicle');
        $required = $vehicle ? 'sometimes' : 'required';

        return [
            'vehicle_type_id' => [$required, 'integer', Rule::exists('vehicle_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'make' => [$required, 'string', 'max:50'],
            'model' => [$required, 'string', 'max:50'],
            'year' => [$required, 'integer', 'min:'.config('ridex.vehicles.min_year'), 'max:'.(now()->year + 1)],
            'color' => [$required, 'string', 'max:30'],
            'plate_number' => [$required, 'string', 'min:2', 'max:20', Rule::unique('vehicles', 'plate_number')->ignore($vehicle?->id)],
            'seats' => ['nullable', 'integer', 'min:1', 'max:20'],
            'image' => ['sometimes', 'image', 'max:'.config('ridex.uploads.max_size_kb')],
        ];
    }
}
