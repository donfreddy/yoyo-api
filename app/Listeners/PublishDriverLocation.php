<?php

namespace App\Listeners;

use App\Events\DriverLocationUpdated;
use App\Services\Realtime\RealtimePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;

class PublishDriverLocation implements ShouldQueue
{
    /** Writes the driver's position into the ride's Firebase node. */
    public function __construct(private readonly RealtimePublisher $publisher) {}

    /** Publishes the position (plus the ETA to pickup before the trip); on the default queue, so a backlog never delays ride pushes. */
    public function handle(DriverLocationUpdated $event): void
    {
        $this->publisher->publishDriverLocation($event->driver, $event->ride);
    }
}
