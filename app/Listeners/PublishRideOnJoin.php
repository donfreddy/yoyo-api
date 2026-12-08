<?php

namespace App\Listeners;

use App\Enums\RideStatus;
use App\Events\RideStatusChanged;
use App\Services\Realtime\RealtimePublisher;

/**
 * Runs in the request: when someone joins a ride (the rider on booking, the driver on accept) its node is written
 * before the response, so their app can listen at once. The queued PublishRideStatus still publishes every change.
 */
class PublishRideOnJoin
{
    /** Writes the ride's Firebase node before the response is sent. */
    public function __construct(private readonly RealtimePublisher $publisher) {}

    /** Writes the ride node at once for a new booking or an accepted ride; other changes wait for the queued PublishRideStatus. */
    public function handle(RideStatusChanged $event): void
    {
        if ($event->from === null || $event->ride->status === RideStatus::Accepted) {
            $this->publisher->publishRideState($event->ride);
        }
    }
}
