<?php

namespace App\Services\Driver;

use App\Enums\PaymentMethod;
use App\Enums\RideStatus;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Models\Driver;
use App\Services\Tracking\DriverStatusService;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

/**
 * Driver earnings for today / this week / this month.
 *  - gross = trip fares before commission; net = what the driver earned from trips
 *  - tips and bonuses (incentives, referrals) come from the wallet ledger, dated when they were received
 *  - cash_collected is the fare the driver holds from cash rides (commission is already charged to the wallet)
 */
class EarningsService
{
    public const PERIODS = ['today', 'week', 'month'];

    private const BONUS_SOURCES = [TransactionSource::Incentive, TransactionSource::ReferralBonus];

    /** Takes the status service that adds up the driver's online minutes for the period. */
    public function __construct(private readonly DriverStatusService $status) {}

    /**
     * One of PERIODS in the driver's timezone: trips, gross, commission, net, tips, bonuses, total (net + tips + bonuses) and cash held.
     * Also online minutes and the wallet balance; week and month add a per-day list of trips and net earnings.
     */
    public function summary(Driver $driver, string $period): array
    {
        $timezone = $driver->timezone();
        [$localFrom, $localTo] = $this->range($period, $timezone);
        [$from, $to] = $this->bounds($driver, $period);

        $rides = $driver->rides()
            ->where('status', RideStatus::Completed)
            ->where('completed_at', '>=', $from)
            ->where('completed_at', '<', $to)
            ->get(['id', 'completed_at', 'total_fare', 'commission_amount', 'driver_earning', 'payment_method']);

        $credits = $driver->user->walletTransactions()
            ->where('type', TransactionType::Credit)
            ->whereIn('source', [TransactionSource::Tip, ...self::BONUS_SOURCES])
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->get(['source', 'amount']);

        $net = (float) $rides->sum('driver_earning');
        $tips = (float) $credits->where('source', TransactionSource::Tip)->sum('amount');
        $bonuses = (float) $credits->whereIn('source', self::BONUS_SOURCES)->sum('amount');

        return [
            'period' => $period,
            'from' => $localFrom->toDateString(),
            'to' => $localTo->copy()->subDay()->toDateString(),
            'currency' => setting('currency.code'),
            'trips' => $rides->count(),
            'gross' => round($net + (float) $rides->sum('commission_amount'), 2),
            'commission' => round((float) $rides->sum('commission_amount'), 2),
            'net' => round($net, 2),
            'tips' => round($tips, 2),
            'bonuses' => round($bonuses, 2),
            'total' => round($net + $tips + $bonuses, 2),
            'cash_collected' => round((float) $rides->where('payment_method', PaymentMethod::Cash)->sum('total_fare'), 2),
            'online_minutes' => $this->status->onlineMinutesBetween($driver, $from, $to),
            'wallet_balance' => (float) $driver->user->wallet_balance,
            'days' => $period === 'today' ? [] : $this->daily($rides, $localFrom, $localTo, $timezone),
        ];
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} the period's [start, exclusive end] in the app timezone that timestamps use */
    public function bounds(Driver $driver, string $period): array
    {
        return array_map(fn (CarbonInterface $at) => $at->setTimezone(config('app.timezone')), $this->range($period, $driver->timezone()));
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} local [start, exclusive end] */
    private function range(string $period, string $timezone): array
    {
        $today = today($timezone);
        $from = match ($period) {
            'week' => $today->startOfWeek(),
            'month' => $today->startOfMonth(),
            default => $today,
        };

        return [$from, match ($period) {
            'week' => $from->copy()->addWeek(),
            'month' => $from->copy()->addMonth(),
            default => $from->copy()->addDay(),
        }];
    }

    /** Trips and net earnings for each local day of the period, with zeros for days without trips. */
    private function daily($rides, CarbonInterface $from, CarbonInterface $to, string $timezone): array
    {
        $byDay = $rides->groupBy(fn ($ride) => $ride->completed_at->copy()->setTimezone($timezone)->toDateString());

        return collect(CarbonPeriod::create($from, $to->copy()->subDay()))
            ->map(fn (CarbonInterface $day) => [
                'date' => $day->toDateString(),
                'trips' => $byDay->get($day->toDateString())?->count() ?? 0,
                'net' => round((float) ($byDay->get($day->toDateString())?->sum('driver_earning') ?? 0), 2),
            ])
            ->values()
            ->all();
    }
}
