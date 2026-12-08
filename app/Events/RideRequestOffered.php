<?php

namespace App\Events;

use App\Models\RideRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A ride was offered to a driver (drives the incoming-request screen in the driver app). */
class RideRequestOffered implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** The pending offer; sent after commit, so a driver never sees an offer that was rolled back. */
    public function __construct(public readonly RideRequest $request) {}
}
