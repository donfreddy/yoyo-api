<?php

namespace App\Services\Pricing;

use App\Enums\RideStatus;
use App\Enums\SurgeType;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\SurgeSetting;
use App\Models\Zone;
use Carbon\CarbonInterface;

/**
 * Highest matching rule wins (never stacked), capped by surge.max_multiplier; NULL zone/vehicle type = everywhere.
 * Time windows use the city's local timezone; demand rules compare searching rides ÷ free drivers to demand_ratio.
 */
class SurgeService
{
    /** Per-request memo of demand ratios (the same zone is priced for every vehicle type). */
    private array $demandRatios = [];

    /**
     * The surge for a zone and vehicle type at a given time: the highest matching time or demand rule, capped at surge.max_multiplier.
     * No surge while surge pricing is off or no rule matches; demand rules need a zone.
     */
    public function multiplierFor(?Zone $zone, int $vehicleTypeId, CarbonInterface $at): SurgeResult
    {
        if (! setting('surge.enabled')) {
            return SurgeResult::none();
        }

        $localTime = $at->copy()->setTimezone($zone?->city?->effective_timezone ?? config('app.timezone'));

        $best = null;
        foreach (SurgeSetting::applicableTo($zone?->id, $vehicleTypeId)->get() as $rule) {
            $applies = $rule->type === SurgeType::Demand
                ? $zone !== null && $this->demandRatio($zone) >= (float) $rule->demand_ratio
                : $rule->isActiveAt($localTime);

            if ($applies && $rule->multiplier > ($best?->multiplier ?? 1.0)) {
                $best = $rule;
            }
        }

        if (! $best) {
            return SurgeResult::none();
        }

        $cap = max(1.0, (float) setting('surge.max_multiplier'));

        return new SurgeResult(round(min($best->multiplier, $cap), 2), $best->id, $best->name);
    }

    /** Recent unassigned requests per free driver (drivers' zone_id is refreshed from their GPS pings). */
    public function demandRatio(Zone $zone): float
    {
        return $this->demandRatios[$zone->id] ??= (function () use ($zone) {
            $searching = Ride::where('zone_id', $zone->id)
                ->where('status', RideStatus::Searching)
                ->where('created_at', '>=', now()->subMinutes((int) setting('surge.demand_window_minutes')))
                ->count();

            $available = Driver::approved()
                ->where('zone_id', $zone->id)
                ->where('is_online', true)
                ->where('is_on_trip', false)
                ->count();

            return round($searching / max(1, $available), 2);
        })();
    }
}
