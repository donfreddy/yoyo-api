<?php

namespace App\Services\Realtime;

use App\Enums\RideStatus;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\RideRequest;
use App\Services\Maps\GeoPoint;
use App\Services\Maps\MapsService;

/**
 * Mirrors live state into Firebase (server is the only writer): rides/{uuid} holds status, driver
 * position, ETA and participants; drivers/{uid}/offers/{ride_uuid} holds a driver's open offers.
 */
class RealtimePublisher
{
    /** Firebase takes the writes; Maps gives the straight-line ETA to the pickup. */
    public function __construct(private readonly FirebaseService $firebase, private readonly MapsService $maps) {}

    /** Writes the ride node and, once the ride is no longer searching, removes it from every offered driver's offers. */
    public function publishRide(Ride $ride): void
    {
        $this->publishRideState($ride);

        // Once the ride leaves "searching", every driver it was offered to loses the offer.
        if ($ride->status !== RideStatus::Searching) {
            foreach ($ride->requests()->with('driver:id,user_id')->get() as $request) {
                $this->firebase->delete('drivers/'.FirebaseService::uidFor($request->driver->user_id)."/offers/{$ride->uuid}");
            }
        }
    }

    /** Only the rides/{uuid} node (a single write): status, participants (who may read it) and the driver's position. */
    public function publishRideState(Ride $ride): void
    {
        $ride->loadMissing('driver');

        $participants = [FirebaseService::uidFor($ride->rider_id) => true];
        if ($ride->driver) {
            $participants[FirebaseService::uidFor($ride->driver->user_id)] = true;
        }

        $this->firebase->update("rides/{$ride->uuid}", [
            'status' => $ride->status->value,
            'updated_at' => now()->toIso8601String(),
            'participants' => $participants,
            'driver' => $ride->driver ? $this->driverPosition($ride, $ride->driver) : null,
        ]);
    }

    /** Tells listening apps to re-read the ride (e.g. a new chat message) without a status change. */
    public function touchRide(Ride $ride): void
    {
        $this->firebase->update("rides/{$ride->uuid}", ['updated_at' => now()->toIso8601String()]);
    }

    /** Writes the request id and expiry under drivers/{uid}/offers/{ride_uuid}, which the driver app listens to. */
    public function publishOffer(RideRequest $request): void
    {
        $request->loadMissing('ride', 'driver');

        $this->firebase->update('drivers/'.FirebaseService::uidFor($request->driver->user_id)."/offers/{$request->ride->uuid}", [
            'request_id' => $request->id,
            'expires_at' => $request->expires_at->toIso8601String(),
        ]);
    }

    /** Updates only the rides/{uuid}/driver child, so each GPS fix is one small write. */
    public function publishDriverLocation(Driver $driver, Ride $ride): void
    {
        $this->firebase->update("rides/{$ride->uuid}/driver", $this->driverPosition($ride, $driver));
    }

    /** Position, heading and fix time; before the trip starts it adds a straight-line ETA to the pickup in minutes. */
    private function driverPosition(Ride $ride, Driver $driver): array
    {
        $position = ['lat' => $driver->current_lat, 'lng' => $driver->current_lng, 'heading' => $driver->heading, 'updated_at' => $driver->location_updated_at?->toIso8601String()];

        // Before pickup, the rider wants the driver's ETA to the pickup point.
        if ($driver->current_lat !== null && $ride->status->isOngoing() && $ride->started_at === null) {
            $position['eta_to_pickup_min'] = $this->maps->straightLine(
                new GeoPoint($driver->current_lat, $driver->current_lng),
                new GeoPoint($ride->pickup_lat, $ride->pickup_lng)
            )->durationMin;
        }

        return $position;
    }
}
