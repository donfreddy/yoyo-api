<?php

namespace App\Jobs;

use App\Models\Ride;
use App\Services\Dispatch\DispatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Delayed retry of a search that found no drivers at the maximum radius. */
class ContinueDispatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Keeps only the ride id, so the retry reads fresh data, and runs on the dispatch queue. */
    public function __construct(public readonly int $rideId)
    {
        $this->onQueue(config('ridex.dispatch.queue'));
    }

    /** Tries the next dispatch round; a deleted ride is skipped, and a ride no longer searching is left alone by dispatchNext(). */
    public function handle(DispatchService $dispatch): void
    {
        if ($ride = Ride::find($this->rideId)) {
            $dispatch->dispatchNext($ride);
        }
    }
}
