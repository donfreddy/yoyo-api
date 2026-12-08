<?php

namespace App\Http\Requests\Api\Rider;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Book the option the rider picked from /fare-estimate; coordinates and price come from the quote. */
class BookRideRequest extends FormRequest
{
    /**
     * Rider booking a fare quote: quote ID, payment method, pickup, drop and stop addresses, and a pickup note.
     * A passenger name and phone (both or neither) are accepted only while booking for others is switched on; people and
     * bags only while Passengers & luggage is on. An empty address is looked up on the server from the quote's coordinates.
     */
    public function rules(): array
    {
        $forOthers = setting('features.book_for_others');
        $details = setting('features.passenger_details') ? 'nullable' : 'prohibited';

        return [
            'quote_id' => ['required', 'uuid'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'pickup_address' => ['present', 'nullable', 'string', 'max:500'],
            'drop_address' => ['nullable', 'string', 'max:500'],
            'stop_addresses' => ['nullable', 'array', 'max:'.(int) setting('ride.max_stops')],
            'stop_addresses.*' => ['nullable', 'string', 'max:500'],
            'pickup_note' => ['nullable', 'string', 'max:500'],
            'passenger_name' => [$forOthers ? 'nullable' : 'prohibited', 'string', 'max:100', 'required_with:passenger_phone'],
            'passenger_phone' => [$forOthers ? 'nullable' : 'prohibited', 'string', 'max:30', 'required_with:passenger_name'],
            'passenger_count' => [$details, 'integer', 'min:1'],
            'luggage_count' => [$details, 'integer', 'min:0', 'max:'.(int) setting('ride.max_luggage')],
            'idempotency_key' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.:-]+$/'],
        ];
    }

    /** The optional Idempotency-Key header: an app that retries a booking gets the ride it already booked. */
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }
}
