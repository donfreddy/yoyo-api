<?php

namespace App\Http\Requests\Admin;

use App\Enums\ServiceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VehicleTypeRequest extends FormRequest
{
    /** Makes the slug from the typed slug or, when that is blank, the name, and reads an unticked "active" as false. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug($this->input('slug') ?: $this->input('name')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** Admin vehicle type form: name, unique slug, description, capacity, at least one service, order, active flag, icons and image (no SVG). */
    public function rules(): array
    {
        $type = $this->route('vehicleType');
        $maxKb = config('ridex.uploads.max_size_kb');

        return [
            'name' => ['required', 'string', 'max:50'],
            'slug' => ['required', 'string', 'max:50', Rule::unique('vehicle_types', 'slug')->ignore($type?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'service_types' => ['required', 'array', 'min:1'],
            'service_types.*' => [Rule::enum(ServiceType::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
            // No SVG: served from the app's own domain it could carry script.
            'icon' => ['nullable', 'image', 'mimes:png,webp', "max:{$maxKb}"],
            'map_icon' => ['nullable', 'image', 'mimes:png,webp', "max:{$maxKb}"],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', "max:{$maxKb}"],
        ];
    }
}
