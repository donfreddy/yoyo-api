<?php

namespace App\Services\Ride;

use App\Enums\CancelledBy;
use App\Enums\NoShowStatus;
use App\Enums\NoShowType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RideStatus;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Driver;
use App\Models\NoShowReport;
use App\Models\Ride;
use App\Models\User;
use App\Services\Dispatch\DispatchService;
use App\Services\Maps\GeoPoint;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;

/**
 * No-shows on both sides, each kept as a NoShowReport with the evidence of the moment. A rider no-show cancels the ride with
 * the configured fee; a driver no-show sends the ride to another driver, with an optional penalty. Admins uphold or reverse
 * a report; a reversal returns the money once (wallet entries are idempotent per report).
 */
class NoShowService
{
    private const SECONDS_PER_MINUTE = 60;

    /** Cancellation, re-dispatch and wallet entries do the money and status work. */
    public function __construct(
        private readonly RideService $rides,
        private readonly DispatchService $dispatch,
        private readonly WalletService $wallet,
    ) {}

    /**
     * The driver reports that the rider never came: allowed after the waiting time at the pickup and, with a fresh GPS fix
     * and the "at the pickup" rule on, only within the arrival radius. Cancels the ride with the configured fee.
     */
    public function reportRider(Ride $ride, Driver $driver, string $reason): Ride
    {
        if ($ride->status !== RideStatus::Arrived) {
            throw new ApiException(__('Please wait :min minutes at the pickup before reporting a no-show.', ['min' => $this->riderWaitMinutes($ride)]), 422, 'no_show_too_early');
        }
        $waited = (int) $ride->arrived_at->diffInSeconds(now());
        if ($waited < $this->riderWaitMinutes($ride) * self::SECONDS_PER_MINUTE) {
            throw new ApiException(__('Please wait :min minutes at the pickup before reporting a no-show.', ['min' => $this->riderWaitMinutes($ride)]), 422, 'no_show_too_early');
        }

        [$distance, $gpsAge] = $this->pickupEvidence($ride, $driver);
        if (setting('no_show.require_at_pickup') && $distance !== null && $distance > (int) setting('ride.arrival_radius_meters')) {
            throw new ApiException(__('You are :m m from the pickup point.', ['m' => $distance]), 422, 'not_at_pickup');
        }

        $fee = $this->riderFee($ride);
        $ride = $this->rides->cancel($ride, CancelledBy::Driver, $driver->user, $reason, $fee);

        NoShowReport::firstOrCreate(['ride_id' => $ride->id, 'type' => NoShowType::Rider], [
            'driver_id' => $driver->id,
            'fee_amount' => $fee,
            'waited_seconds' => $waited,
            'distance_to_pickup_m' => $distance,
            'gps_age_seconds' => $gpsAge,
        ]);

        return $ride;
    }

    /**
     * The rider reports that the accepted driver never arrived: allowed once the driver has had the configured minutes.
     * The ride goes back to searching (the driver isn't offered it again) and an optional penalty moves to the rider.
     */
    public function reportDriver(Ride $ride, User $rider): Ride
    {
        if (! setting('no_show.driver_reports')) {
            throw new ApiException(__('Reporting a driver no-show is not available.'), 403, 'feature_disabled');
        }

        $report = DB::transaction(function () use ($ride) {
            $ride = Ride::whereKey($ride->id)->lockForUpdate()->first();
            if ($ride->status !== RideStatus::Accepted || ! $ride->driver_id) {
                throw new ApiException(__('This action is not possible while the ride is :status.', ['status' => __($ride->status->label())]), 409, 'invalid_ride_status');
            }
            $readyAt = $ride->accepted_at->copy()->addMinutes((int) setting('no_show.driver_wait_minutes'));
            if (now()->lt($readyAt)) {
                throw new ApiException(__('You can report the driver from :time if they still haven\'t arrived.', ['time' => $readyAt->format('H:i')]), 422, 'driver_no_show_too_early');
            }
            if ($ride->noShowReports()->where('type', NoShowType::Driver)->exists()) {
                throw new ApiException(__('This no-show has already been reported.'), 409, 'no_show_already_reported');
            }

            return NoShowReport::create([
                'ride_id' => $ride->id,
                'driver_id' => $ride->driver_id,
                'type' => NoShowType::Driver,
                'penalty_amount' => max(0, (float) setting('no_show.driver_penalty')),
                'waited_seconds' => (int) $ride->accepted_at->diffInSeconds(now()),
            ]);
        });

        $driver = $report->driver;
        $this->dispatch->redispatch($ride, $driver, 'Driver no-show reported by the rider');

        $penalty = (float) $report->penalty_amount;
        if ($penalty > 0) {
            $label = __('No-show on ride :number', ['number' => $ride->booking_number]);
            $this->wallet->debit($driver->user, $penalty, TransactionSource::NoShowPenalty, $report, $label, once: true, allowNegative: true);
            $this->wallet->credit($rider, $penalty, TransactionSource::NoShowPenalty, $report, $label, once: true);
        }

        return $ride->refresh();
    }

    /** The rider contests the no-show fee on their ride; an admin then decides. */
    public function dispute(Ride $ride, string $reason): NoShowReport
    {
        $report = $ride->noShowReports()->where('type', NoShowType::Rider)->first();
        if (! $report || $report->status !== NoShowStatus::Open) {
            throw new ApiException(__('There is no no-show fee to dispute on this ride.'), 409, 'nothing_to_dispute');
        }

        $report->update(['status' => NoShowStatus::Disputed, 'dispute_reason' => $reason, 'disputed_at' => now()]);

        return $report;
    }

    /** Upholds the report, or reverses it: the fee goes back to the rider (and the driver's share back), or the penalty to the driver. */
    public function review(NoShowReport $report, Admin $admin, bool $reverse, ?string $note): NoShowReport
    {
        return DB::transaction(function () use ($report, $admin, $reverse, $note) {
            $report = NoShowReport::whereKey($report->id)->lockForUpdate()->with('ride.rider', 'driver.user')->first();
            if (! $report->status->isPending()) {
                throw new ApiException(__('This report has already been reviewed.'), 409, 'already_reviewed');
            }

            if ($reverse) {
                $this->returnMoney($report);
            }

            $report->update([
                'status' => $reverse ? NoShowStatus::Reversed : NoShowStatus::Upheld,
                'admin_note' => $note,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
            ]);
            ActivityLog::record($reverse ? 'no_show.reversed' : 'no_show.upheld', ($reverse ? 'Reversed' : 'Upheld').' a '.$report->type->value.' on ride '.$report->ride->booking_number, $report, array_filter(['note' => $note]), $admin);

            return $report;
        });
    }

    /** The waiting time a driver needs at the pickup before a rider no-show: the setting, else the fare plan's free waiting. */
    public function riderWaitMinutes(Ride $ride): int
    {
        return (int) setting('no_show.rider_min_wait_minutes') ?: (int) $ride->farePlan()?->free_waiting_minutes;
    }

    /** The rider's no-show fee: the fare plan's cancellation fee, a fixed amount, or none (Admin → Settings → Rides). */
    private function riderFee(Ride $ride): float
    {
        return match (setting('no_show.rider_fee_mode')) {
            'none' => 0.0,
            'fixed' => max(0, (float) setting('no_show.rider_fee')),
            default => (float) $ride->farePlan()?->cancellation_fee,
        };
    }

    /**
     * The driver's distance from the pickup in metres and the GPS fix's age in seconds; [null, age] when the fix is stale.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function pickupEvidence(Ride $ride, Driver $driver): array
    {
        if ($driver->current_lat === null || ! $driver->location_updated_at) {
            return [null, null];
        }
        $age = (int) $driver->location_updated_at->diffInSeconds(now());
        $fresh = $age <= (int) setting('dispatch.location_stale_seconds');
        $distance = (int) round((new GeoPoint($driver->current_lat, $driver->current_lng))->distanceTo(new GeoPoint($ride->pickup_lat, $ride->pickup_lng)) * 1000);

        return [$fresh ? $distance : null, $age];
    }

    /** Reverses the report's money, each entry once: the rider's fee and the driver's share of it, or the driver's penalty. */
    private function returnMoney(NoShowReport $report): void
    {
        $ride = $report->ride;
        $driverUser = $report->driver?->user;
        $label = __('No-show reversed on ride :number', ['number' => $ride->booking_number]);

        if ($report->type === NoShowType::Rider && (float) $report->fee_amount > 0) {
            $this->wallet->credit($ride->rider, (float) $report->fee_amount, TransactionSource::NoShowRefund, $report, $label, once: true);
            $driverShare = $driverUser ? (float) $driverUser->walletTransactions()
                ->where(['type' => TransactionType::Credit, 'source' => TransactionSource::CancellationFee, 'reference_type' => $ride->getMorphClass(), 'reference_id' => $ride->id])
                ->sum('amount') : 0.0;
            if ($driverShare > 0) {
                $this->wallet->debit($driverUser, $driverShare, TransactionSource::NoShowRefund, $report, $label, once: true, allowNegative: true);
            }
            $this->markFeeRefunded($ride);
        }

        if ($report->type === NoShowType::Driver && (float) $report->penalty_amount > 0 && $driverUser) {
            $this->wallet->credit($driverUser, (float) $report->penalty_amount, TransactionSource::NoShowRefund, $report, $label, once: true);
            $this->wallet->debit($ride->rider, (float) $report->penalty_amount, TransactionSource::NoShowRefund, $report, $label, once: true, allowNegative: true);
        }
    }

    /** The receipt shows the fee as refunded (total paid 0) and the ride as settled; the fee itself stays on record. */
    private function markFeeRefunded(Ride $ride): void
    {
        $ride->payments()->where('purpose', PaymentPurpose::Ride)->where('status', PaymentStatus::Paid)
            ->update(['refunded_amount' => DB::raw('amount'), 'status' => PaymentStatus::Refunded, 'refunded_at' => now()]);
        $ride->forceFill(['payment_status' => PaymentStatus::Refunded])->save();
    }
}
