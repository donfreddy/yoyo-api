<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Immutable audit entry for every ride status change. */
class RideStatusLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ride_id', 'from_status', 'to_status', 'actor_type', 'actor_id', 'lat', 'lng', 'note'];

    /** lat and lng (where the change was made) read as floats. */
    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    /** The ride whose status changed. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** Who made the change: the rider's or driver's User, an Admin, or null for automatic changes. */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
