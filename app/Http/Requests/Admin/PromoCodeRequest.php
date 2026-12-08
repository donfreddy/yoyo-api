<?php

namespace App\Http\Requests\Admin;

use App\Enums\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromoCodeRequest extends FormRequest
{
    private const NULLABLE = ['max_discount', 'usage_limit', 'starts_at', 'expires_at', 'description'];

    /** Turns blank optional fields into null, upper-cases the code, defaults the minimum fare to 0 and reads unticked boxes as false. */
    protected function prepareForValidation(): void
    {
        // Missing or blank means "none", so an update also clears what the form left empty.
        $this->merge(array_map(fn (string $field) => ($value = trim((string) $this->input($field))) === '' ? null : $value, array_combine(self::NULLABLE, self::NULLABLE)) + [
            'code' => strtoupper(trim((string) $this->input('code'))),
            'min_fare' => $this->input('min_fare') ?: 0,
            'first_ride_only' => $this->boolean('first_ride_only'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * Admin promo code form: unique code, title, description, discount type and value (at most 100 for a percentage) and cap.
     * Also the minimum fare, total and per-rider usage limits, first ride only, vehicle types, zones and the date range.
     */
    public function rules(): array
    {
        $percentage = $this->input('discount_type') === DiscountType::Percentage->value;

        return [
            // Deleted promos keep their code (usage history), so it cannot be reused.
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promo_codes', 'code')->ignore($this->route('promoCode'))],
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', 'numeric', 'gt:0', $percentage ? 'max:100' : 'max:100000'],
            'max_discount' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'min_fare' => ['numeric', 'min:0', 'max:100000'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_user' => ['required', 'integer', 'min:1', 'max:1000'],
            'first_ride_only' => ['boolean'],
            'vehicle_type_ids' => ['nullable', 'array'],
            'vehicle_type_ids.*' => ['integer', Rule::exists('vehicle_types', 'id')],
            'zone_ids' => ['nullable', 'array'],
            'zone_ids.*' => ['integer', Rule::exists('zones', 'id')],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => array_filter(['nullable', 'date', $this->filled('starts_at') ? 'after:starts_at' : null]),
            'is_active' => ['boolean'],
        ];
    }

    /** Explains which characters a promo code may use. */
    public function messages(): array
    {
        return ['code.regex' => __('Use letters, numbers, dashes and underscores only.')];
    }

    /** No vehicle type or zone ticked means "all"; the cap only applies to percentage discounts. */
    public function promoData(): array
    {
        $data = $this->validated();

        return [
            'vehicle_type_ids' => array_map('intval', $data['vehicle_type_ids'] ?? []) ?: null,
            'zone_ids' => array_map('intval', $data['zone_ids'] ?? []) ?: null,
            'max_discount' => $data['discount_type'] === DiscountType::Percentage->value ? ($data['max_discount'] ?? null) : null,
        ] + $data;
    }
}
