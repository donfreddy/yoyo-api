<?php

namespace App\Models;

use App\Enums\RideRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One dispatch offer (ride X to driver Y in round N). Sequential mode: at most one `pending` row per ride;
 * broadcast mode: several, and DispatchService cancels the siblings once one is accepted.
 */
class RideRequest extends Model
{
    protected $fillable = [
        'ride_id', 'driver_id', 'dispatch_round', 'status', 'distance_km',
        'eta_minutes', 'score', 'score_factors', 'expires_at', 'responded_at', 'reject_reason',
    ];

    /** status reads as a RideRequestStatus, distance_km and score as floats, score_factors as an array, expires_at and responded_at as dates. */
    protected function casts(): array
    {
        return [
            'status' => RideRequestStatus::class,
            'distance_km' => 'float',
            'score' => 'float',
            'score_factors' => 'array',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /** The ride being offered. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The driver profile the offer was sent to. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** Offers the driver has not answered yet; ones past their countdown stay pending until the timeout job sweeps them. */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', RideRequestStatus::Pending);
    }

    /** Pending offers whose countdown has run out (swept by the timeout job). */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->pending()->where('expires_at', '<=', now());
    }

    /** Seconds left on the driver's countdown timer. */
    public function secondsRemaining(): int
    {
        return max(0, now()->diffInSeconds($this->expires_at, false));
    }
}
