<?php

namespace App\Listeners;

use App\Events\RideStatusChanged;
use App\Listeners\Concerns\OnNotificationsQueue;
use App\Services\Realtime\RealtimePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;

class PublishRideStatus implements ShouldQueue
{
    use OnNotificationsQueue;

    /** Mirrors the ride's state into Firebase. */
    public function __construct(private readonly RealtimePublisher $publisher) {}

    /** Publishes the new status, participants and driver position, and withdraws every driver's offer once the ride stops searching. */
    public function handle(RideStatusChanged $event): void
    {
        $this->publisher->publishRide($event->ride);
    }
}
