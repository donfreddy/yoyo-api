<?php

namespace App\Http\Resources;

use App\Enums\NoShowStatus;
use App\Enums\NoShowType;
use App\Enums\RideStatus;
use App\Models\NoShowReport;
use App\Models\Rating;
use App\Models\Ride;
use App\Services\Pricing\FareBreakdown;
use App\Services\Ride\NoShowService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ride as seen by its rider (PIN + driver details) or its driver (rider details + earnings).
 *
 * @mixin Ride
 */
class RideResource extends JsonResource
{
    /**
     * The ride for its rider or driver: type, places, stops, people and bags, route, fares, payment, the user's own rating and the
     * waiting terms. An address is "" when it isn't known (older apps read it as text).
     * Riders also get the start PIN until the trip starts, the driver and cancellation terms; drivers get the rider and their earning.
     */
    public function toArray(Request $request): array
    {
        $forDriver = (bool) $request->user()?->isDriver();
        $fare = $this->fare_breakdown ? FareBreakdown::fromArray($this->fare_breakdown) : null;

        return [
            'uuid' => $this->uuid,
            'booking_number' => $this->booking_number,
            'status' => $this->status->value,
            'ride_type' => $this->ride_type->value,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'is_round_trip' => $this->is_round_trip,
            'is_airport_ride' => $this->is_airport_ride,
            'rental_hours' => $this->rental_hours,
            'pickup' => ['address' => $this->pickup_address, 'lat' => $this->pickup_lat, 'lng' => $this->pickup_lng, 'note' => $this->pickup_note],
            'drop' => $this->drop_lat !== null ? ['address' => $this->drop_address ?? '', 'lat' => $this->drop_lat, 'lng' => $this->drop_lng] : null,
            'stops' => RideStopResource::collection($this->whenLoaded('stops')),
            'passenger' => $this->is_for_other ? ['name' => $this->passenger_name, 'phone' => $this->passenger_phone] : null,
            'passenger_count' => $this->passenger_count,
            'luggage_count' => $this->luggage_count,
            'otp' => $this->when(! $forDriver && ! $this->status->isFinal() && $this->status !== RideStatus::Started, $this->otp),
            'requires_otp' => $this->when($forDriver, $this->otp !== null),
            'vehicle_type' => new VehicleTypeResource($this->whenLoaded('vehicleType')),
            'route' => ['distance_km' => (float) $this->estimated_distance_km, 'duration_min' => $this->estimated_duration_min, 'polyline' => $this->route_polyline],
            'driver' => $this->when(! $forDriver && $this->driver_id !== null, fn () => $this->driverDetails()),
            'rider' => $this->when($forDriver, fn () => [
                'name' => $this->rider?->name,
                'avatar_url' => $this->rider?->avatar_url,
                'rating' => (float) $this->rider?->rating,
                'phone' => $this->rider?->full_phone,
            ]),
            'fare' => $fare?->toRiderArray(),
            'driver_earning' => $this->when($forDriver, (float) ($fare?->driverEarning ?? 0)),
            'currency' => $this->currency,
            'estimated_fare' => (float) $this->estimated_fare,
            'total_fare' => $this->total_fare !== null ? (float) $this->total_fare : null,
            'surge_multiplier' => (float) $this->surge_multiplier,
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            // The rating this user gave (null = not rated yet) and their unread chat messages.
            'my_rating' => $this->whenLoaded($forDriver ? 'driverRating' : 'riderRating', fn (Rating $rating) => new RatingResource($rating)),
            'unread_messages' => $this->whenCounted('unread_messages'),
            // Until pickup: the free waiting time and the charge after it. seconds_waited lets the apps count down without trusting the phone's clock.
            'waiting' => $this->when(in_array($this->status, [RideStatus::Accepted, RideStatus::Arrived], true), fn () => $this->waitingTerms()),
            // Rider app: from when the rider may report a driver who never arrives (null when not possible).
            'driver_no_show_available_at' => $this->when(! $forDriver, fn () => $this->driverNoShowAvailableAt()),
            // A no-show reported on this ride, its review state and whether the rider can still dispute the fee.
            'no_show' => $this->whenLoaded('noShowReports', fn () => $this->noShowSummary()),
            // What cancelling costs the rider now, and how long it stays free (counted down like the waiting time).
            'cancellation_terms' => $this->when(! $forDriver, fn () => $this->resource->riderCancellationTerms()),
            'cancellation' => $this->status === RideStatus::Cancelled ? [
                'by' => $this->cancelled_by?->value,
                'reason' => $this->cancel_reason,
                'fee' => (float) $this->cancellation_fee,
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }

    /** The fare plan's free waiting minutes and per-minute charge, and seconds waited since the driver arrived; null without a plan. */
    private function waitingTerms(): ?array
    {
        $plan = $this->resource->farePlan();

        return $plan ? [
            'free_minutes' => (int) $plan->free_waiting_minutes,
            'charge_per_minute' => (float) $plan->waiting_charge_per_minute,
            'seconds_waited' => $this->arrived_at ? (int) $this->arrived_at->diffInSeconds(now()) : null,
            // How long the driver waits before a rider no-show, and how waited time is billed (down, up or nearest minute).
            'no_show_after_minutes' => app(NoShowService::class)->riderWaitMinutes($this->resource),
            'rounding' => (string) setting('ride.waiting_rounding'),
        ] : null;
    }

    /** While the accepted driver hasn't arrived and reports are on: when the rider may report a driver no-show. */
    private function driverNoShowAvailableAt(): ?string
    {
        if ($this->status !== RideStatus::Accepted || ! $this->accepted_at || ! setting('no_show.driver_reports')) {
            return null;
        }

        return $this->accepted_at->copy()->addMinutes((int) setting('no_show.driver_wait_minutes'))->toIso8601String();
    }

    /** The ride's no-show report (rider no-show first), or null without one. */
    private function noShowSummary(): ?array
    {
        $report = $this->noShowReports->sortBy(fn (NoShowReport $r) => $r->type === NoShowType::Rider ? 0 : 1)->first();

        return $report ? [
            'type' => $report->type->value,
            'status' => $report->status->value,
            'fee' => (float) $report->fee_amount,
            'penalty' => (float) $report->penalty_amount,
            'can_dispute' => $report->type === NoShowType::Rider && $report->status === NoShowStatus::Open && (float) $report->fee_amount > 0,
        ] : null;
    }

    /** The assigned driver's name, photo, phone, rating, trip count, live location and vehicle, as the rider sees them. */
    private function driverDetails(): array
    {
        $driver = $this->driver;
        $vehicle = $this->vehicle;

        return [
            'name' => $driver?->user?->name,
            'avatar_url' => $driver?->user?->avatar_url,
            'phone' => $driver?->user?->full_phone,
            'rating' => (float) $driver?->user?->rating,
            'total_trips' => $driver?->total_trips,
            'location' => $driver ? ['lat' => $driver->current_lat, 'lng' => $driver->current_lng, 'heading' => $driver->heading] : null,
            'vehicle' => $vehicle ? [
                'display_name' => $vehicle->display_name,
                'make' => $vehicle->make,
                'model' => $vehicle->model,
                'color' => $vehicle->color,
                'plate_number' => $vehicle->plate_number,
                'image_url' => $vehicle->image_url,
            ] : null,
        ];
    }
}
