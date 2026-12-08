<?php

namespace App\Listeners;

use App\Events\RideRequestOffered;
use App\Notifications\RideOfferNotification;

class NotifyDriverOfOffer
{
    /** Sends the offered driver an urgent push about the ride; offers stay out of the inbox. */
    public function handle(RideRequestOffered $event): void
    {
        $request = $event->request->loadMissing(['ride', 'driver.user']);

        $request->driver->user->notify(new RideOfferNotification($request));
    }
}
