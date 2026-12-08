<?php

namespace App\Services\Tracking;

use App\Exceptions\ApiException;
use App\Models\Driver;
use App\Services\Dispatch\DispatchService;
use App\Services\Driver\DestinationService;
use App\Services\Driver\DriverReviewService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Online / offline switching with eligibility checks and online-session bookkeeping. */
class DriverStatusService
{
    private const OFFLINE_REJECT_REASON = 'Driver went offline';

    /** Approval checks gate going online; dispatch passes on open offers and the destination ends when the driver goes offline. */
    public function __construct(
        private readonly DriverReviewService $review,
        private readonly DispatchService $dispatch,
        private readonly DestinationService $destinations,
    ) {}

    /** Same checks as approval (documents may have expired since), plus the cash-debt limit. */
    public function goOnline(Driver $driver): Driver
    {
        $blockers = $this->review->approvalBlockers($driver);

        $minBalance = (float) setting('wallet.driver_min_balance');
        if ((float) $driver->user->wallet_balance < $minBalance) {
            $blockers[] = __('Your wallet balance is below :min. Please settle your dues.', ['min' => money($minBalance)]);
        }

        if ($blockers) {
            throw new ApiException(__('You cannot go online yet.'), 422, 'cannot_go_online', errors: ['blockers' => $blockers]);
        }

        if (! $driver->is_online) {
            DB::transaction(function () use ($driver) {
                $driver->forceFill(['is_online' => true, 'last_online_at' => now()])->save();
                $driver->onlineSessions()->create(['started_at' => now()]);
            });
        }

        return $driver;
    }

    /** Ends the online session and any destination, then passes open offers to other drivers; 409 while on a trip. */
    public function goOffline(Driver $driver): Driver
    {
        if ($driver->is_on_trip) {
            throw new ApiException(__('Finish your current trip before going offline.'), 409, 'on_trip');
        }

        DB::transaction(function () use ($driver) {
            $driver->forceFill(['is_online' => false])->save();
            $driver->onlineSessions()->whereNull('ended_at')->update(['ended_at' => now()]);
            $this->destinations->end($driver); // a destination lasts one shift
        });

        // Hand any open offers to the next driver instead of letting them time out.
        foreach ($driver->rideRequests()->pending()->get() as $offer) {
            $this->dispatch->reject($offer, self::OFFLINE_REJECT_REASON);
        }

        return $driver;
    }

    /** Minutes online since midnight in the driver's own timezone. */
    public function onlineMinutesToday(Driver $driver): int
    {
        $start = $driver->localStartOfDay();

        return $this->onlineMinutesBetween($driver, $start, $start->copy()->addDay());
    }

    /** Minutes of online sessions overlapping [$from, $to); open sessions count up to now. */
    public function onlineMinutesBetween(Driver $driver, CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) $driver->onlineSessions()
            ->where('started_at', '<', $to)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))
            ->get()
            ->sum(fn ($s) => max(0, $s->started_at->max($from)->diffInMinutes(($s->ended_at ?? now())->min($to))));
    }
}
