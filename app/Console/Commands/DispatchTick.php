<?php

namespace App\Console\Commands;

use App\Models\Ride;
use App\Models\RideRequest;
use App\Services\Dispatch\DispatchService;
use App\Services\Ride\RideService;
use Illuminate\Console\Command;
use Throwable;

/** Every minute: release scheduled rides whose pickup is near, and expire offers whose timeout job was lost. */
class DispatchTick extends Command
{
    protected $signature = 'ridex:dispatch-tick';

    protected $description = 'Start dispatch for due scheduled rides and expire overdue ride offers';

    /**
     * Releases scheduled rides due within the lead time, cancels those never released long after their pickup time and expires
     * overdue offers; a ride that fails is reported and skipped.
     */
    public function handle(RideService $rides, DispatchService $dispatch): int
    {
        $released = 0;
        foreach (Ride::dueForDispatch()->get() as $ride) {
            try {
                $rides->releaseScheduled($ride);
                $released++;
            } catch (Throwable $e) {
                report($e); // one bad ride must not block the others
            }
        }

        $overdue = 0;
        foreach (Ride::overdueSchedule()->get() as $ride) {
            try {
                $rides->expireScheduled($ride);
                $overdue++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        $expired = 0;
        foreach (RideRequest::expired()->with('ride')->get() as $request) {
            $dispatch->expire($request);
            $expired++;
        }

        $this->info("Released {$released} scheduled ride(s), cancelled {$overdue} overdue one(s), expired {$expired} offer(s).");

        return self::SUCCESS;
    }
}
