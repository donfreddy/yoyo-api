<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class City extends Model
{
    use SoftDeletes;

    protected $fillable = ['country_id', 'name', 'latitude', 'longitude', 'timezone', 'is_active'];

    /** latitude and longitude (the city centre) read as floats, is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /** The country the city is in; its timezone is used when the city has none. */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** The service zones (map polygons) drawn in this city. */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    /** The drivers based in this city. */
    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    /** The rides whose pickup was in one of this city's zones. */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** The city's own timezone, else its country's, else the app default (config app.timezone). */
    public function getEffectiveTimezoneAttribute(): string
    {
        return $this->timezone ?? $this->country?->timezone ?? config('app.timezone');
    }

    /** Where admin maps open: the first active city, or 0,0 before any city exists. */
    public static function defaultCenter(): array
    {
        $city = static::where('is_active', true)->orderBy('id')->first();

        return $city ? [$city->latitude, $city->longitude] : [0, 0];
    }
}
