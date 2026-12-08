<?php

namespace App\Listeners;

use App\Events\RidePaid;
use App\Listeners\Concerns\OnNotificationsQueue;
use App\Services\Realtime\RealtimePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Ride screens still open after the trip (the rider's payment card, the driver's summary) re-read the ride and show it paid. */
class PublishRidePayment implements ShouldQueue
{
    use OnNotificationsQueue;

    /** Touches the ride's Firebase node. */
    public function __construct(private readonly RealtimePublisher $publisher) {}

    /** Bumps the ride's updated_at in Firebase, so open ride screens re-read it and show it paid. */
    public function handle(RidePaid $event): void
    {
        $this->publisher->touchRide($event->ride);
    }
}
