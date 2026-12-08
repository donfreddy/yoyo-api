<?php

namespace App\Listeners;

use App\Enums\CancelledBy;
use App\Enums\RideStatus;
use App\Events\RideStatusChanged;
use App\Notifications\RideCancelledForDriver;
use App\Notifications\RideStatusUpdate;

/** Runs in the request (after commit) so each push reflects the exact status; the FCM call itself is queued. */
class NotifyRideParticipants
{
    private const RIDER_STATUSES = [RideStatus::Accepted, RideStatus::Arrived, RideStatus::Started, RideStatus::Completed, RideStatus::NoDriverFound];

    private const DRIVER_ASSIGNED = [RideStatus::Accepted, RideStatus::Arrived];

    /**
     * Tells the rider when a driver accepts, arrives, starts, completes or drops out, or when none is found.
     * On a cancellation it tells whichever of the rider and the assigned driver did not cancel.
     */
    public function handle(RideStatusChanged $event): void
    {
        $ride = $event->ride->loadMissing(['rider', 'driver.user', 'vehicle']);

        if (in_array($ride->status, self::RIDER_STATUSES, true) || $this->driverWithdrew($event)) {
            $ride->rider?->notify(new RideStatusUpdate($ride));

            return;
        }

        if ($ride->status === RideStatus::Cancelled) {
            if ($ride->cancelled_by !== CancelledBy::Rider) {
                $ride->rider?->notify(new RideStatusUpdate($ride));
            }
            if ($ride->driver && $ride->cancelled_by !== CancelledBy::Driver) {
                $ride->driver->user->notify(new RideCancelledForDriver($ride));
            }
        }
    }

    /** The driver cancelled before the trip started, so the ride is searching for someone else. */
    private function driverWithdrew(RideStatusChanged $event): bool
    {
        return $event->ride->status === RideStatus::Searching && in_array($event->from, self::DRIVER_ASSIGNED, true);
    }
}
