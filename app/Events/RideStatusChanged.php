<?php

namespace App\Events;

use App\Enums\RideStatus;
use App\Models\Ride;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Fired on every ride status change; real-time sync and push notifications subscribe to it. */
class RideStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** The ride in its new status and the status it left; $from is null for a ride that was just booked. */
    public function __construct(public readonly Ride $ride, public readonly ?RideStatus $from = null) {}
}
