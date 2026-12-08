<?php

namespace App\Http\Resources;

use App\Models\DriverIncentiveProgress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A running incentive with the driver's progress in the current period. @mixin DriverIncentiveProgress */
class IncentiveProgressResource extends JsonResource
{
    /** The incentive's title, period, target, reward and currency, with the driver's progress, achieved flag and reward time. */
    public function toArray(Request $request): array
    {
        $incentive = $this->incentive;

        return [
            'id' => $incentive->id,
            'title' => $incentive->title,
            'description' => $incentive->description,
            'period' => $incentive->period->value,
            'target_type' => $incentive->target_type->value,
            'target_value' => (float) $incentive->target_value,
            'progress' => (float) $this->progress,
            'reward_amount' => (float) $incentive->reward_amount,
            'currency' => setting('currency.code'),
            'period_start' => $this->period_start?->toDateString(),
            'achieved' => $this->achieved_at !== null,
            'rewarded_at' => $this->rewarded_at?->toIso8601String(),
            'ends_on' => $incentive->ends_on?->toDateString(),
        ];
    }
}
