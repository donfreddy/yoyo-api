<?php

namespace App\Models;

use App\Enums\SurgeType;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class SurgeSetting extends Model
{
    protected $fillable = [
        'name', 'zone_id', 'vehicle_type_id', 'type', 'multiplier', 'days_of_week',
        'start_time', 'end_time', 'starts_at', 'ends_at', 'demand_ratio', 'is_active',
    ];

    /** type reads as a SurgeType, days_of_week (ISO weekday numbers) as an array, multiplier and demand_ratio as floats, starts_at/ends_at as dates. */
    protected function casts(): array
    {
        return [
            'type' => SurgeType::class,
            'multiplier' => 'float',
            'days_of_week' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'demand_ratio' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /** ISO-8601 weekday number => short label. */
    public static function dayOptions(): array
    {
        return array_combine(range(1, 7), array_map(fn (int $d) => __(now()->startOfWeek()->addDays($d - 1)->translatedFormat('D')), range(1, 7)));
    }

    /**
     * Eloquent stores wall-clock time as-is, so a Carbon in another timezone would be
     * saved shifted; normalise to the app timezone.
     */
    protected function startsAt(): Attribute
    {
        return Attribute::set(fn ($value) => $this->normalizeDate($value));
    }

    /** Stores the end of a manual surge in the app timezone, like startsAt(). */
    protected function endsAt(): Attribute
    {
        return Attribute::set(fn ($value) => $this->normalizeDate($value));
    }

    /** A date as "Y-m-d H:i:s" in the app timezone (text without a zone is read as app time); blank gives null. */
    private function normalizeDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }
        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value, config('app.timezone'));

        return $date->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /** The zone the rule is limited to; null applies it in every zone. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** The vehicle type the rule is limited to; null applies it to every type. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /** Rules that apply to a zone + vehicle type (NULL columns act as wildcards). */
    public function scopeApplicableTo(Builder $query, ?int $zoneId, ?int $vehicleTypeId): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('zone_id')->orWhere('zone_id', $zoneId))
            ->where(fn ($q) => $q->whereNull('vehicle_type_id')->orWhere('vehicle_type_id', $vehicleTypeId));
    }

    /**
     * Time-based rules only (demand rules need live counts, so PricingService evaluates them).
     * Supports overnight windows such as 22:00 → 02:00.
     */
    public function isActiveAt(CarbonInterface $time): bool
    {
        return match ($this->type) {
            SurgeType::Manual => $this->starts_at?->lte($time) && $this->ends_at?->gte($time),
            SurgeType::PeakHour => $this->matchesWeeklyWindow($time),
            SurgeType::Demand => false,
        };
    }

    /**
     * Peak-hour check: the time falls on one of the rule's weekdays (any day when none are set) and inside its daily window.
     * A missing start or end time means all day; a window that ends before it starts runs past midnight.
     */
    private function matchesWeeklyWindow(CarbonInterface $time): bool
    {
        if (! empty($this->days_of_week) && ! in_array($time->dayOfWeekIso, $this->days_of_week)) {
            return false;
        }
        if (! $this->start_time || ! $this->end_time) {
            return true;
        }
        $now = $time->format('H:i:s');

        return $this->start_time <= $this->end_time
            ? $now >= $this->start_time && $now <= $this->end_time
            : $now >= $this->start_time || $now <= $this->end_time; // overnight window
    }
}
