<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CountryRequest extends FormRequest
{
    /** Upper-cases the ISO and currency codes, turns a blank ISO3 or timezone into null and reads an unticked "active" as false. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'iso2' => strtoupper((string) $this->input('iso2')),
            'iso3' => strtoupper((string) $this->input('iso3')) ?: null,
            'currency_code' => strtoupper((string) $this->input('currency_code')),
            'timezone' => $this->input('timezone') ?: null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** Admin country form: name, unique ISO2 code, ISO3, dialling code, currency code and symbol, timezone, flag and active flag. */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'iso2' => ['required', 'alpha', 'size:2', Rule::unique('countries', 'iso2')->ignore($this->route('country'))],
            'iso3' => ['nullable', 'alpha', 'size:3'],
            'phone_code' => ['required', 'regex:/^\+\d{1,4}$/'],
            'currency_code' => ['required', 'alpha', 'size:3'],
            'currency_symbol' => ['required', 'string', 'max:8'],
            'timezone' => ['nullable', 'timezone:all'],
            'flag' => ['nullable', 'string', 'max:16'],
            'is_active' => ['boolean'],
        ];
    }

    /** Shows the expected dialling code format, such as +1 or +880. */
    public function messages(): array
    {
        return ['phone_code.regex' => __('Use the international dialling code, e.g. +1 or +880.')];
    }
}
