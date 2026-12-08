<?php

namespace App\Listeners;

use App\Events\RideRequestOffered;
use App\Listeners\Concerns\OnNotificationsQueue;
use App\Services\Realtime\RealtimePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;

class PublishRideOffer implements ShouldQueue
{
    use OnNotificationsQueue;

    /** Writes the driver's offers node in Firebase. */
    public function __construct(private readonly RealtimePublisher $publisher) {}

    /** Adds the offer (request id and expiry) under the driver's Firebase offers, which opens the incoming-request screen. */
    public function handle(RideRequestOffered $event): void
    {
        $this->publisher->publishOffer($event->request);
    }
}
