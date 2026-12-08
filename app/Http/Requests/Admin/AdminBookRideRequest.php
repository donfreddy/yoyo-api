<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;

/** An admin's phone booking: the rider's phone (and name when new), the two places on the map, vehicle type, time and payment. */
class AdminBookRideRequest extends FormRequest
{
    /** Rider phone and name, pickup and drop coordinates with optional addresses, vehicle type, now or later, cash or wallet, extras. */
    public function rules(): array
    {
        return [
            'country_code' => ['required', 'string', 'regex:/^\+\d{1,4}$/'],
            'phone' => ['required', 'string', 'regex:/^\d{4,15}$/'],
            'name' => ['nullable', 'string', 'max:100'],
            'pickup_lat' => ['required', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['required', 'numeric', 'between:-180,180'],
            'pickup_address' => ['nullable', 'string', 'max:500'],
            'drop_lat' => ['required', 'numeric', 'between:-90,90'],
            'drop_lng' => ['required', 'numeric', 'between:-180,180'],
            'drop_address' => ['nullable', 'string', 'max:500'],
            'vehicle_type_id' => ['required', 'integer', 'exists:vehicle_types,id'],
            'ride_type' => ['required', 'in:instant,scheduled'],
            'scheduled_at' => ['required_if:ride_type,scheduled', 'nullable', 'date', 'after:now'],
            'payment_method' => ['required', 'in:'.PaymentMethod::Cash->value.','.PaymentMethod::Wallet->value],
            'pickup_note' => ['nullable', 'string', 'max:500'],
            'passenger_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'luggage_count' => ['nullable', 'integer', 'min:0', 'max:'.(int) setting('ride.max_luggage')],
            'auto_dispatch' => ['boolean'],
        ];
    }

    /** Readable messages for the map points. */
    public function messages(): array
    {
        return [
            'pickup_lat.required' => __('Set the pickup on the map.'),
            'drop_lat.required' => __('Set the destination on the map.'),
        ];
    }
}
