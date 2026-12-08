<?php

namespace App\Models;

use App\Enums\VehicleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'driver_id', 'vehicle_type_id', 'make', 'model', 'year', 'color',
        'plate_number', 'seats', 'image', 'is_default', 'status', 'rejection_reason',
    ];

    protected $appends = ['image_url'];

    /** status reads as a VehicleStatus (pending, approved, rejected), is_default (the driver's current vehicle) as a boolean. */
    protected function casts(): array
    {
        return [
            'status' => VehicleStatus::class,
            'is_default' => 'boolean',
        ];
    }

    /** The driver profile that owns the vehicle. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** The vehicle type it is registered as, which decides the rides it is offered. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    /** Documents uploaded for this vehicle: registration, insurance and fitness certificate. */
    public function documents(): HasMany
    {
        return $this->hasMany(DriverDocument::class);
    }

    /** Whether an admin has approved it; changing the type, plate, make, model or year sends it back for review. */
    public function isApproved(): bool
    {
        return $this->status === VehicleStatus::Approved;
    }

    /** "White Toyota Corolla" – shown to the rider on the tracking screen. */
    public function getDisplayNameAttribute(): string
    {
        return trim("{$this->color} {$this->make} {$this->model}");
    }

    /** Public URL of the vehicle photo, or null without one; always included in the JSON as image_url. */
    public function getImageUrlAttribute(): ?string
    {
        return storage_url($this->image);
    }
}
