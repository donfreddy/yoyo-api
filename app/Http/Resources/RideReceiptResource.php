<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Models\Ride;
use App\Services\Pricing\FareBreakdown;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Trip receipt: fare lines, tip, fees and every payment made for the ride. @mixin Ride */
class RideReceiptResource extends JsonResource
{
    private const SETTLED = [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded];

    /**
     * The rider's receipt: trip details (places, stops, people and bags), driver and vehicle, fare lines, cancellation fee, tip and payment status.
     * Lists only settled payments (paid or refunded) and the total paid after refunds.
     */
    public function toArray(Request $request): array
    {
        $payments = $this->payments->filter(fn ($payment) => in_array($payment->status, self::SETTLED, true));

        return [
            'uuid' => $this->uuid,
            'booking_number' => $this->booking_number,
            'status' => $this->status->value,
            'date' => ($this->completed_at ?? $this->cancelled_at ?? $this->created_at)?->toIso8601String(),
            'pickup_address' => $this->pickup_address,
            // Null only for a ride without a drop-off; an unnamed one (older rides stored null) reads as ''.
            'drop_address' => $this->drop_lat === null ? null : (string) $this->drop_address,
            'pickup_note' => $this->pickup_note,
            'stops' => $this->whenLoaded('stops', fn () => $this->stops->map(fn ($stop) => ['order' => $stop->sort_order, 'address' => $stop->address])->values()),
            'passenger_count' => $this->passenger_count,
            'luggage_count' => $this->luggage_count,
            'distance_km' => (float) ($this->actual_distance_km ?? $this->estimated_distance_km),
            'duration_min' => $this->actual_duration_min ?? $this->estimated_duration_min,
            'vehicle_type' => $this->vehicleType?->name,
            'driver' => $this->driver ? [
                'name' => $this->driver->user?->name,
                'vehicle' => $this->vehicle?->display_name,
                'plate_number' => $this->vehicle?->plate_number,
            ] : null,
            'fare' => $this->fare_breakdown ? FareBreakdown::fromArray($this->fare_breakdown)->toRiderArray() : null,
            'cancellation_fee' => (float) $this->cancellation_fee,
            'tip' => (float) $this->tip_amount,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'payments' => PaymentResource::collection($payments->values()),
            'total_paid' => round((float) $payments->sum('amount') - (float) $payments->sum('refunded_amount'), 2),
            'currency' => $this->currency,
        ];
    }
}
