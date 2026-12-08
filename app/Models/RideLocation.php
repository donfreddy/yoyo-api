<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One GPS point of a trip in progress. */
class RideLocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['ride_id', 'lat', 'lng', 'recorded_at'];

    /** lat and lng read as floats, recorded_at (when the phone took the fix) as a date. */
    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'recorded_at' => 'datetime'];
    }
}
