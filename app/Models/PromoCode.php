<?php

namespace App\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PromoCode extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'title', 'description', 'discount_type', 'discount_value', 'max_discount', 'min_fare',
        'usage_limit', 'usage_limit_per_user', 'first_ride_only', 'vehicle_type_ids', 'zone_ids',
        'starts_at', 'expires_at', 'is_active',
    ];

    /** discount_type reads as a DiscountType, amounts as floats, vehicle_type_ids and zone_ids (empty = all) as arrays, start and expiry as dates. */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'float',
            'max_discount' => 'float',
            'min_fare' => 'float',
            'first_ride_only' => 'boolean',
            'vehicle_type_ids' => 'array',
            'zone_ids' => 'array',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** Stores the code trimmed and in capitals, so it matches however the rider types it (lookups upper-case too). */
    protected static function booted(): void
    {
        static::saving(fn (PromoCode $promo) => $promo->code = strtoupper(trim($promo->code)));
    }

    /** One row per completed ride the code discounted, with the amount; counts towards the per-rider limit. */
    public function usages(): HasMany
    {
        return $this->hasMany(PromoCodeUsage::class);
    }

    /** Rides booked with the code, in any status (usages() holds only the completed ones it discounted). */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** Active, inside its date window and under its global usage cap. */
    public function scopeValid(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    /** Why a code cannot be used right now (checked in this order), or "active". */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            (bool) $this->starts_at?->isFuture() => 'scheduled',
            (bool) $this->expires_at?->isPast() => 'expired',
            $this->usage_limit !== null && $this->used_count >= $this->usage_limit => 'used_up',
            default => 'active',
        };
    }

    /** "20% off" or "$3.00 off", as the apps show it. */
    public function discountLabel(): string
    {
        return $this->discount_type === DiscountType::Percentage
            ? __(':value% off', ['value' => rtrim(rtrim(number_format($this->discount_value, 2), '0'), '.')])
            : __(':amount off', ['amount' => money($this->discount_value)]);
    }

    /** Discount for a fare, capped at the fare. Per-user/zone/vehicle eligibility is checked by PromoService. */
    public function discountFor(float $fare): float
    {
        if ($fare < $this->min_fare) {
            return 0.0;
        }

        $discount = $this->discount_type === DiscountType::Percentage
            ? $fare * $this->discount_value / 100
            : $this->discount_value;

        if ($this->max_discount !== null) {
            $discount = min($discount, $this->max_discount);
        }

        return round(min($discount, $fare), 2);
    }
}
