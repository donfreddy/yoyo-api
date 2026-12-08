<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Intermediate stop on a multi-stop ride (pickup and final drop live on `rides`). */
class RideStop extends Model
{
    protected $fillable = ['ride_id', 'sort_order', 'address', 'lat', 'lng', 'arrived_at', 'departed_at'];

    /** lat and lng read as floats, arrived_at and departed_at as dates. */
    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'arrived_at' => 'datetime',
            'departed_at' => 'datetime',
        ];
    }

    /** The ride this stop belongs to. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
