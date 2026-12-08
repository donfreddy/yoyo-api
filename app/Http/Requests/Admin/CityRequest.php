<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CityRequest extends FormRequest
{
    /** Reads an unticked "active" as false and a blank timezone as none, so the country's timezone applies. */
    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active'), 'timezone' => $this->input('timezone') ?: null]);
    }

    /** Admin city form: name, an existing country, the centre's latitude and longitude, an optional timezone and the active flag. */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'timezone' => ['nullable', 'timezone:all'],
            'is_active' => ['boolean'],
        ];
    }
}
