<?php

namespace App\Models;

use App\Enums\ServiceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tariff for a vehicle type, optionally scoped to a zone (see migration for resolution order). */
class FarePlan extends Model
{
    protected $fillable = [
        'vehicle_type_id', 'zone_id', 'service_type', 'base_fare', 'base_distance_km', 'per_km',
        'per_minute', 'minimum_fare', 'booking_fee', 'tax_percent', 'free_waiting_minutes',
        'waiting_charge_per_minute', 'cancellation_fee', 'free_cancellation_minutes',
        'commission_type', 'commission_value', 'rental_packages', 'outstation_settings', 'is_active',
    ];

    /** service_type reads as a ServiceType, prices and rates as floats, rental_packages and outstation_settings as arrays. */
    protected function casts(): array
    {
        return [
            'service_type' => ServiceType::class,
            'base_fare' => 'float',
            'base_distance_km' => 'float',
            'per_km' => 'float',
            'per_minute' => 'float',
            'minimum_fare' => 'float',
            'booking_fee' => 'float',
            'tax_percent' => 'float',
            'waiting_charge_per_minute' => 'float',
            'cancellation_fee' => 'float',
            'commission_value' => 'float',
            'rental_packages' => 'array',
            'outstation_settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** The vehicle type this tariff prices. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /** The zone this tariff applies to; null makes it the default for zones without a plan of their own. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Zone-specific plan first, then the global default (zone_id = NULL). */
    public static function resolve(int $vehicleTypeId, ?int $zoneId, ServiceType $service = ServiceType::Ride): ?self
    {
        return static::query()
            ->where('vehicle_type_id', $vehicleTypeId)
            ->where('service_type', $service)
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('zone_id', $zoneId)->orWhereNull('zone_id'))
            ->orderByRaw('zone_id IS NULL') // non-null (zone-specific) first
            ->first();
    }

    /** Platform commission for a given fare amount. */
    public function commissionFor(float $fare): float
    {
        return $this->commission_type === 'fixed'
            ? min($this->commission_value, $fare)
            : round($fare * $this->commission_value / 100, 2);
    }
}
