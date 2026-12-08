<?php

namespace App\Jobs;

use App\Models\RideRequest;
use App\Services\Dispatch\DispatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs when an offer's countdown ends; a no-op if the driver already answered. */
class ExpireRideRequest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Keeps only the offer id, so the job reads its current status, and runs on the dispatch queue. */
    public function __construct(public readonly int $rideRequestId)
    {
        $this->onQueue(config('ridex.dispatch.queue'));
    }

    /** Times out the offer if it is still pending and overdue, then offers the ride onward; a deleted offer is skipped. */
    public function handle(DispatchService $dispatch): void
    {
        if ($request = RideRequest::find($this->rideRequestId)) {
            $dispatch->expire($request);
        }
    }
}
