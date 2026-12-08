<?php

namespace App\Models;

use App\Enums\NoShowStatus;
use App\Enums\NoShowType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reported no-show with the evidence at the time (waited time, distance, GPS age) and the admin's review. */
class NoShowReport extends Model
{
    protected $fillable = [
        'ride_id', 'driver_id', 'type', 'status', 'fee_amount', 'penalty_amount', 'waited_seconds', 'distance_to_pickup_m',
        'gps_age_seconds', 'dispute_reason', 'disputed_at', 'admin_note', 'reviewed_by_admin_id', 'reviewed_at',
    ];

    /** type and status read as enums, amounts with 2 decimals, the review and dispute times as dates. */
    protected function casts(): array
    {
        return [
            'type' => NoShowType::class,
            'status' => NoShowStatus::class,
            'fee_amount' => 'decimal:2',
            'penalty_amount' => 'decimal:2',
            'waited_seconds' => 'integer',
            'distance_to_pickup_m' => 'integer',
            'gps_age_seconds' => 'integer',
            'disputed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** The ride the report is about. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The driver on the ride at the time of the report. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** The admin who upheld or reversed it. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by_admin_id');
    }

    /** Reports still waiting for a decision (open or disputed). */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [NoShowStatus::Open, NoShowStatus::Disputed]);
    }
}
