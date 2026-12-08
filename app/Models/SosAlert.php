<?php

namespace App\Models;

use App\Enums\SosStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SosAlert extends Model
{
    private const MAP_URL = 'https://maps.google.com/?q=%s,%s';

    protected $fillable = ['user_id', 'ride_id', 'lat', 'lng', 'status', 'admin_notes', 'handled_by', 'resolved_at'];

    /** status reads as SosStatus (active, acknowledged, resolved, false alarm), lat and lng as floats, resolved_at as a date. */
    protected function casts(): array
    {
        return [
            'status' => SosStatus::class,
            'lat' => 'float',
            'lng' => 'float',
            'resolved_at' => 'datetime',
        ];
    }

    /** The rider or driver who pressed SOS. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The ride in progress when SOS was pressed, if any. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The admin who acknowledged or closed the alert; null until someone picks it up. */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'handled_by');
    }

    /** Raised and not yet picked up by the safety team. */
    public function scopeUnhandled(Builder $query): Builder
    {
        return $query->where('status', SosStatus::Active);
    }

    /** Google Maps link to where the alert was raised (null without a position). */
    public function getMapUrlAttribute(): ?string
    {
        return $this->lat !== null && $this->lng !== null ? sprintf(self::MAP_URL, $this->lat, $this->lng) : null;
    }
}
