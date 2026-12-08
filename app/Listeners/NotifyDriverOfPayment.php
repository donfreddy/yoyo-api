<?php

namespace App\Listeners;

use App\Events\RidePaid;
use App\Notifications\FareReceived;

class NotifyDriverOfPayment
{
    /** Tells the ride's driver the fare was received (pushed only if they allow payment pushes); skipped when there is no driver. */
    public function handle(RidePaid $event): void
    {
        $event->ride->loadMissing('driver.user')->driver?->user->notify(new FareReceived($event->ride));
    }
}
