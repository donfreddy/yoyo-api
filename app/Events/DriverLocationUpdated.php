<?php

namespace App\Events;

use App\Models\Driver;
use App\Models\Ride;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A driver on an active ride reported a new position. */
class DriverLocationUpdated
{
    use Dispatchable, SerializesModels;

    /** The driver at their new position and the ride whose live tracking it updates. */
    public function __construct(public readonly Driver $driver, public readonly Ride $ride) {}
}
