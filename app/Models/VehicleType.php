<?php

namespace App\Models;

use App\Enums\ServiceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VehicleType extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'description', 'icon', 'map_icon', 'image', 'capacity', 'service_types', 'sort_order', 'is_active'];

    protected $appends = ['icon_url', 'image_url'];

    /** service_types reads as the list of services offered (ride, rental, outstation), is_active as a boolean. */
    protected function casts(): array
    {
        return [
            'service_types' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** Driver vehicles registered under this type. */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** Fare plans that price this type, per service: global ones and zone-specific overrides. */
    public function farePlans(): HasMany
    {
        return $this->hasMany(FarePlan::class);
    }

    /** Rides booked with this type. */
    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** Types switched on, in the admin's sort order. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /** Whether the type is offered for a service (ride, rental or outstation), per its service_types list. */
    public function supports(ServiceType $service): bool
    {
        return in_array($service->value, $this->service_types ?? [], true);
    }

    /** Public URL of the type's icon, or null without one; always included in the JSON as icon_url. */
    public function getIconUrlAttribute(): ?string
    {
        return storage_url($this->icon);
    }

    /** Public URL of the map marker for nearby drivers of this type; without one the apps draw a car or a motorbike. */
    public function getMapIconUrlAttribute(): ?string
    {
        return storage_url($this->map_icon);
    }

    /** Public URL of the type's picture, or null without one; always included in the JSON as image_url. */
    public function getImageUrlAttribute(): ?string
    {
        return storage_url($this->image);
    }
}
