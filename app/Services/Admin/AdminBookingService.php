<?php

namespace App\Services\Admin;

use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Ride;
use App\Models\User;
use App\Services\Pricing\FareEstimator;
use App\Services\Ride\RideService;

/**
 * Phone bookings: an admin books a ride for a rider through the same pricing and booking rules as the app, so the
 * fare, dispatch, payment checks and notifications all behave as if the rider had booked it.
 */
class AdminBookingService
{
    /** The app's fare estimate prices the trip; RideService books it. */
    public function __construct(
        private readonly FareEstimator $estimator,
        private readonly RideService $rides,
    ) {}

    /**
     * Finds the rider by phone (creating them with the given name when new), prices the trip for the chosen vehicle type and
     * books it; the ride remembers the admin who booked it. Throws ApiException when the trip can't be priced or booked.
     */
    public function book(Admin $admin, array $data): Ride
    {
        $rider = $this->rider($data);
        $scheduled = ($data['ride_type'] ?? 'instant') === 'scheduled';

        $estimate = $this->estimator->estimate($rider, array_filter([
            'ride_type' => $scheduled ? 'scheduled' : 'instant',
            'pickup' => ['lat' => (float) $data['pickup_lat'], 'lng' => (float) $data['pickup_lng']],
            'drop' => ['lat' => (float) $data['drop_lat'], 'lng' => (float) $data['drop_lng']],
            'scheduled_at' => $scheduled ? $data['scheduled_at'] : null,
            'vehicle_type_id' => (int) $data['vehicle_type_id'],
        ], fn ($value) => $value !== null));

        $option = collect($estimate['options'])->first(fn (array $option) => $option['vehicle_type']->resource->id === (int) $data['vehicle_type_id'])
            ?? throw new ApiException(__('This vehicle type is not available for this trip.'), 422, 'no_vehicle_types');

        $ride = $this->rides->book($rider, autoDispatch: (bool) ($data['auto_dispatch'] ?? true), data: [
            'quote_id' => $option['quote_id'],
            'payment_method' => $data['payment_method'],
            'pickup_address' => $data['pickup_address'] ?? null,
            'drop_address' => $data['drop_address'] ?? null,
            'pickup_note' => $data['pickup_note'] ?? null,
            'passenger_count' => $data['passenger_count'] ?? null,
            'luggage_count' => $data['luggage_count'] ?? null,
        ]);

        // Booked without automatic dispatch, the ride waits on its admin page for the admin to choose the driver.
        $ride->forceFill(['booked_by_admin_id' => $admin->id, 'manual_dispatch' => ! ($data['auto_dispatch'] ?? true)])->save();
        ActivityLog::record('ride.booked', "Booked ride {$ride->booking_number} for rider #{$rider->id}", $ride, [], $admin);

        return $ride;
    }

    /** The rider with this phone number, or a new rider account with the given name (they sign in with that phone later). */
    private function rider(array $data): User
    {
        $rider = User::riders()->where('country_code', $data['country_code'])->where('phone', $data['phone'])->first();
        if ($rider) {
            return $rider;
        }

        if (blank($data['name'] ?? null)) {
            throw new ApiException(__('No rider has this phone number. Enter their name to create the account.'), 422, 'rider_not_found');
        }

        return User::create(['user_type' => UserType::Rider, 'country_code' => $data['country_code'], 'phone' => $data['phone'], 'name' => $data['name']]);
    }
}
