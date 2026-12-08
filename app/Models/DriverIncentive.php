<?php

namespace App\Models;

use App\Enums\IncentivePeriod;
use App\Enums\IncentiveTarget;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Target-based bonus, e.g. "Complete 10 trips today, earn $15". */
class DriverIncentive extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title', 'description', 'zone_id', 'vehicle_type_id', 'period', 'target_type',
        'target_value', 'reward_amount', 'starts_on', 'ends_on', 'is_active',
    ];

    /** period and target_type read as enums, target_value as a float, reward_amount with 2 decimals, starts_on and ends_on as dates. */
    protected function casts(): array
    {
        return [
            'period' => IncentivePeriod::class,
            'target_type' => IncentiveTarget::class,
            'target_value' => 'float',
            'reward_amount' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /** The zone the incentive is limited to: offered to drivers in that zone's city, counting only rides there; null means everywhere. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** The vehicle type the incentive is limited to (the driver's current vehicle and the rides counted); null means any type. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /** The drivers' progress rows for this incentive, one per driver and period. */
    public function progress(): HasMany
    {
        return $this->hasMany(DriverIncentiveProgress::class);
    }

    /** Active incentives whose date range includes today; an empty end date means no end. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereDate('starts_on', '<=', today())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
    }

    /** Local start of the current period bucket (day / ISO week / month) in the given timezone. */
    public function currentPeriodStart(?string $timezone = null): CarbonInterface
    {
        $today = today($timezone);

        return match ($this->period) {
            IncentivePeriod::Daily => $today,
            IncentivePeriod::Weekly => $today->startOfWeek(),
            IncentivePeriod::Monthly => $today->startOfMonth(),
        };
    }
}
