<?php

namespace App\Models;

use App\Services\Maps\GeoPoint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where a driver in destination mode is heading; ended when cleared, when they go offline or when they arrive. */
class DriverDestination extends Model
{
    public $timestamps = false;

    protected $fillable = ['driver_id', 'address', 'lat', 'lng', 'set_at', 'ended_at'];

    /** lat and lng read as floats, set_at and ended_at as dates (ended_at stays null while the destination is in use). */
    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'set_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** The driver heading to this destination. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** The destination as a GeoPoint, for distance checks against ride drop-offs. */
    public function point(): GeoPoint
    {
        return new GeoPoint($this->lat, $this->lng);
    }
}
