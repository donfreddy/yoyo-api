<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A fixed price between two zones, for one vehicle type or all of them, used instead of the distance and time charge. */
class ZoneFare extends Model
{
    protected $fillable = ['pickup_zone_id', 'drop_zone_id', 'vehicle_type_id', 'amount', 'both_ways', 'apply_surge', 'is_active'];

    /** The amount with 2 decimals; the switches as booleans. */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'both_ways' => 'boolean',
            'apply_surge' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Where the trip starts. */
    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'pickup_zone_id');
    }

    /** Where the trip ends. */
    public function dropZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'drop_zone_id');
    }

    /** The vehicle type it prices; null for every type. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /**
     * The active fare for this trip and vehicle type: an exact direction before a reverse one (when both ways), a fare for
     * the type before one for every type; null when the trip isn't between two priced zones.
     */
    public static function for(?Zone $pickup, ?Zone $drop, int $vehicleTypeId): ?self
    {
        if (! $pickup || ! $drop) {
            return null;
        }

        return static::query()
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->where('vehicle_type_id', $vehicleTypeId)->orWhereNull('vehicle_type_id'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('pickup_zone_id', $pickup->id)->where('drop_zone_id', $drop->id))
                ->orWhere(fn (Builder $q) => $q->where('both_ways', true)->where('pickup_zone_id', $drop->id)->where('drop_zone_id', $pickup->id)))
            ->get()
            ->sortBy(fn (self $fare) => [$fare->pickup_zone_id === $pickup->id ? 0 : 1, $fare->vehicle_type_id === null ? 1 : 0])
            ->first();
    }
}
