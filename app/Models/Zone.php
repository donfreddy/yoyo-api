<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Point lookup = indexed bounding-box scope + exact ray-casting test (containsPoint).
 * Bounding-box columns are derived from `coordinates` on save; admins only draw the polygon.
 */
class Zone extends Model
{
    use SoftDeletes;

    public const MIN_POINTS = 3;

    public const MAX_POINTS = 200;

    protected $fillable = ['city_id', 'name', 'coordinates', 'is_airport', 'priority', 'settings', 'is_active'];

    /** coordinates (the polygon points) and settings (per-zone overrides) read as arrays, flags as booleans, the bounding box as floats. */
    protected function casts(): array
    {
        return [
            'coordinates' => 'array',
            'settings' => 'array',
            'is_airport' => 'boolean',
            'is_active' => 'boolean',
            'min_lat' => 'float',
            'max_lat' => 'float',
            'min_lng' => 'float',
            'max_lng' => 'float',
        ];
    }

    /** Recomputes the bounding box columns (min/max lat and lng) from the polygon on every save. */
    protected static function booted(): void
    {
        static::saving(function (Zone $zone) {
            $points = collect($zone->coordinates ?? []);
            $zone->min_lat = $points->min('lat');
            $zone->max_lat = $points->max('lat');
            $zone->min_lng = $points->min('lng');
            $zone->max_lng = $points->max('lng');
        });
    }

    /** The city the zone belongs to. */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** Fare plans that apply only in this zone; they win over the global plans. */
    public function farePlans(): HasMany
    {
        return $this->hasMany(FarePlan::class);
    }

    /** Surge rules limited to this zone. */
    public function surgeSettings(): HasMany
    {
        return $this->hasMany(SurgeSetting::class);
    }

    /** Drivers whose last reported GPS position is in this zone (kept up to date as they move). */
    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    /** Rides whose pickup lay in this zone. */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** Zones switched on; findByPoint() only considers these. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Indexed pre-filter: zones whose bounding box contains the point. */
    public function scopeBoundingBoxContains(Builder $query, float $lat, float $lng): Builder
    {
        return $query->where('min_lat', '<=', $lat)->where('max_lat', '>=', $lat)
            ->where('min_lng', '<=', $lng)->where('max_lng', '>=', $lng);
    }

    /**
     * Ray casting: count polygon edges crossed by a horizontal ray (odd = inside).
     * Planar maths is fine for city-sized polygons where Earth curvature is negligible.
     */
    public function containsPoint(float $lat, float $lng): bool
    {
        $polygon = $this->coordinates ?? [];
        $count = count($polygon);
        if ($count < 3) {
            return false;
        }

        $inside = false;
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$yi, $xi] = [(float) $polygon[$i]['lat'], (float) $polygon[$i]['lng']];
            [$yj, $xj] = [(float) $polygon[$j]['lat'], (float) $polygon[$j]['lng']];

            $crosses = (($yi > $lat) !== ($yj > $lat))
                && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi);

            if ($crosses) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** When zones overlap (e.g. an airport inside a city zone) the highest `priority` wins. */
    public static function findByPoint(float $lat, float $lng): ?self
    {
        return static::active()
            ->boundingBoxContains($lat, $lng)
            ->orderByDesc('priority')
            ->get()
            ->first(fn (Zone $zone) => $zone->containsPoint($lat, $lng));
    }

    /** "City – Zone" labels for admin selects (✈ marks airports). */
    public static function selectOptions(): array
    {
        return static::with('city:id,name')->orderBy('city_id')->orderBy('name')->get()
            ->mapWithKeys(fn (Zone $z) => [$z->id => ($z->city?->name ? $z->city->name.' – ' : '').$z->name.($z->is_airport ? ' ✈' : '')])
            ->all();
    }

    /** Per-zone override with global fallback, e.g. $zone->setting('dispatch.search_radius_km'). */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key) ?? setting($key, $default);
    }
}
