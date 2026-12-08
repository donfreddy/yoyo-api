<?php

namespace App\Http\Requests\Api\Rider;

use App\Enums\RideType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Fields: ride_type, pickup, drop (optional for rental), stops, scheduled_at, rental_hours,
 * is_round_trip, outstation_days, vehicle_type_id (price one type only), promo_code.
 */
class FareEstimateRequest extends FormRequest
{
    /**
     * Rider fare quote: ride type, pickup, drop (optional for rentals), stops up to the limit, a time inside the scheduling window,
     * rental hours, round trip and outstation days, plus an optional vehicle type and promo code.
     */
    public function rules(): array
    {
        $type = $this->input('ride_type');
        $point = fn (string $prefix, bool $required) => [
            $prefix => [$required ? 'required' : 'nullable', 'array'],
            "{$prefix}.lat" => [$required ? 'required' : "required_with:{$prefix}", 'numeric', 'between:-90,90'],
            "{$prefix}.lng" => [$required ? 'required' : "required_with:{$prefix}", 'numeric', 'between:-180,180'],
        ];

        return [
            'ride_type' => ['required', Rule::enum(RideType::class)],
            ...$point('pickup', true),
            ...$point('drop', $type !== RideType::Rental->value),
            'stops' => ['nullable', 'array', 'max:'.(int) setting('ride.max_stops')],
            'stops.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'stops.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'scheduled_at' => [
                $type === RideType::Scheduled->value ? 'required' : 'nullable', 'date',
                'after_or_equal:'.now()->addMinutes((int) setting('ride.scheduled_min_minutes_ahead'))->subMinute()->toIso8601String(),
                'before_or_equal:'.now()->addDays((int) setting('ride.scheduled_max_days_ahead'))->toIso8601String(),
            ],
            'rental_hours' => [$type === RideType::Rental->value ? 'required' : 'nullable', 'integer', 'min:1', 'max:'.config('ridex.ride.max_rental_hours')],
            'is_round_trip' => ['nullable', 'boolean'],
            'outstation_days' => ['nullable', 'integer', 'min:1', 'max:'.config('ridex.ride.max_outstation_days')],
            'vehicle_type_id' => ['nullable', 'integer', Rule::exists('vehicle_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'promo_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** Refuses scheduled, rental or outstation rides and multiple stops while the admin has them switched off. */
    public function after(): array
    {
        return [function (Validator $validator) {
            // Feature flags from Admin → Settings can switch products off.
            $flag = match ($this->input('ride_type')) {
                'scheduled' => 'features.scheduled_rides',
                'rental' => 'features.rental_rides',
                'outstation' => 'features.outstation_rides',
                default => null,
            };
            if ($flag && ! setting($flag)) {
                $validator->errors()->add('ride_type', __('This ride type is currently unavailable.'));
            }
            if ($this->filled('stops') && ! setting('features.multiple_stops')) {
                $validator->errors()->add('stops', __('Multiple stops are currently unavailable.'));
            }
        }];
    }

    /** States the scheduling window and the stop limit from the settings. */
    public function messages(): array
    {
        return [
            'scheduled_at.after_or_equal' => __('Scheduled rides must be booked at least :min minutes ahead.', ['min' => setting('ride.scheduled_min_minutes_ahead')]),
            'scheduled_at.before_or_equal' => __('Scheduled rides can be booked up to :days days ahead.', ['days' => setting('ride.scheduled_max_days_ahead')]),
            'stops.max' => __('You can add up to :max stops.', ['max' => setting('ride.max_stops')]),
        ];
    }
}
