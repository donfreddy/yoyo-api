<?php

namespace App\Services\Incentive;

use App\Enums\IncentivePeriod;
use App\Enums\IncentiveTarget;
use App\Enums\RideStatus;
use App\Enums\TransactionSource;
use App\Models\Driver;
use App\Models\DriverIncentive;
use App\Models\DriverIncentiveProgress;
use App\Notifications\RewardEarned;
use App\Services\Tracking\DriverStatusService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Daily / weekly / monthly targets. Progress is recomputed from the source data (completed rides, earnings,
 * online sessions) instead of being incremented, so it never drifts; each achieved period is paid once.
 */
class IncentiveService
{
    private const MINUTES_PER_HOUR = 60;

    /** The wallet pays the rewards; DriverStatusService counts online time for online-hours targets. */
    public function __construct(
        private readonly WalletService $wallet,
        private readonly DriverStatusService $status,
    ) {}

    /** @return Collection<int, DriverIncentiveProgress> progress rows (with their incentive) for the current periods */
    public function evaluate(Driver $driver): Collection
    {
        $driver->loadMissing('currentVehicle', 'user');
        $vehicleTypeId = $driver->currentVehicle?->vehicle_type_id;

        return DriverIncentive::running()
            ->where(fn ($q) => $q->whereNull('vehicle_type_id')->when($vehicleTypeId, fn ($q) => $q->orWhere('vehicle_type_id', $vehicleTypeId)))
            ->where(fn ($q) => $q->whereNull('zone_id')->orWhereHas('zone', fn ($zone) => $zone->where('city_id', $driver->city_id)))
            ->orderBy('id')
            ->get()
            ->map(fn (DriverIncentive $incentive) => $this->evaluateOne($driver, $incentive));
    }

    /** Exclusive end of the period that begins at $start: one day, week or month later. */
    public function periodEnd(DriverIncentive $incentive, CarbonInterface $start): CarbonInterface
    {
        return match ($incentive->period) {
            IncentivePeriod::Daily => $start->copy()->addDay(),
            IncentivePeriod::Weekly => $start->copy()->addWeek(),
            IncentivePeriod::Monthly => $start->copy()->addMonth(),
        };
    }

    /**
     * Stores the driver's progress for the current period (in their timezone) and marks it achieved at the target.
     * An achieved period with a reward is credited to the wallet and notified once.
     */
    private function evaluateOne(Driver $driver, DriverIncentive $incentive): DriverIncentiveProgress
    {
        $start = $incentive->currentPeriodStart($driver->timezone());
        $appTimezone = config('app.timezone');
        $value = $this->measure($driver, $incentive, $start->copy()->setTimezone($appTimezone), $this->periodEnd($incentive, $start)->setTimezone($appTimezone));

        return DB::transaction(function () use ($driver, $incentive, $start, $value) {
            $progress = DriverIncentiveProgress::firstOrCreate(
                ['driver_incentive_id' => $incentive->id, 'driver_id' => $driver->id, 'period_start' => $start], // Carbon: matches the stored date format
                ['progress' => 0],
            );
            $progress = DriverIncentiveProgress::whereKey($progress->id)->lockForUpdate()->first();

            $progress->progress = $value;
            if ($value >= $incentive->target_value && ! $progress->achieved_at) {
                $progress->achieved_at = now();
            }

            if ($progress->achieved_at && ! $progress->rewarded_at && (float) $incentive->reward_amount > 0) {
                $this->wallet->credit($driver->user, (float) $incentive->reward_amount, TransactionSource::Incentive, $progress, $incentive->title, once: true);
                $progress->rewarded_at = now();
                $driver->user->notify(new RewardEarned(RewardEarned::INCENTIVE, (float) $incentive->reward_amount, $incentive->title));
            }

            $progress->save();

            return $progress->setRelation('incentive', $incentive);
        });
    }

    /** Trips and earnings count rides completed in the period (and zone / vehicle type, when the incentive is limited). */
    private function measure(Driver $driver, DriverIncentive $incentive, CarbonInterface $from, CarbonInterface $to): float
    {
        if ($incentive->target_type === IncentiveTarget::OnlineHours) {
            return round($this->status->onlineMinutesBetween($driver, $from, $to) / self::MINUTES_PER_HOUR, 2);
        }

        $rides = $driver->rides()
            ->where('status', RideStatus::Completed)
            ->where('completed_at', '>=', $from)
            ->where('completed_at', '<', $to)
            ->when($incentive->zone_id, fn ($q) => $q->where('zone_id', $incentive->zone_id))
            ->when($incentive->vehicle_type_id, fn ($q) => $q->where('vehicle_type_id', $incentive->vehicle_type_id));

        return $incentive->target_type === IncentiveTarget::Trips
            ? (float) $rides->count()
            : round((float) $rides->sum('driver_earning'), 2);
    }
}
