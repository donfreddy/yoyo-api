<?php

namespace App\Events;

use App\Models\Ride;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A card / online fare was paid after the trip (online, or from the wallet instead): the driver is told and open ride screens refresh. */
class RidePaid implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** The ride whose fare was just paid; listeners run only once the payment is committed. */
    public function __construct(public readonly Ride $ride) {}
}
