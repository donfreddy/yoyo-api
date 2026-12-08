<?php

namespace App\Services\Driver;

use App\Enums\RideRequestStatus;
use App\Models\Driver;

/**
 * A driver's results for today / this week / this month, for the admin panel: the earnings the
 * driver app shows for that period, plus how the ride offers of the period were answered.
 */
class PerformanceService
{
    /** Takes the earnings service, which supplies the period bounds and the earnings figures. */
    public function __construct(private readonly EarningsService $earnings) {}

    /**
     * The driver's earnings summary for the period plus its ride offers: accepted, declined, missed, withdrawn and the acceptance rate.
     * The rate counts answered offers only (accepted, declined, timed out) and is null when there were none.
     */
    public function summary(Driver $driver, string $period): array
    {
        [$from, $to] = $this->earnings->bounds($driver, $period);
        $offers = $driver->rideRequests()
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');
        $count = fn (RideRequestStatus $status): int => (int) ($offers[$status->value] ?? 0);

        // Like the lifetime rate: open offers and withdrawn ones (taken by another driver, ride ended) don't count.
        $answered = $count(RideRequestStatus::Accepted) + $count(RideRequestStatus::Rejected) + $count(RideRequestStatus::Timeout);

        return $this->earnings->summary($driver, $period) + ['offers' => [
            'total' => $answered,
            'accepted' => $count(RideRequestStatus::Accepted),
            'declined' => $count(RideRequestStatus::Rejected),
            'missed' => $count(RideRequestStatus::Timeout),
            'withdrawn' => $count(RideRequestStatus::Cancelled),
            'acceptance_rate' => $answered > 0 ? round($count(RideRequestStatus::Accepted) / $answered * 100, 1) : null,
        ]];
    }
}
