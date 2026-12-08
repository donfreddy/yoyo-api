<?php

namespace App\Models;

use App\Enums\LostItemStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostItem extends Model
{
    protected $fillable = [
        'ride_id', 'rider_id', 'driver_id', 'item_name', 'description', 'image', 'contact_phone',
        'status', 'return_fee', 'driver_response', 'admin_notes', 'resolved_at',
    ];

    /** status reads as a LostItemStatus, return_fee with 2 decimals, resolved_at as a date. */
    protected function casts(): array
    {
        return [
            'status' => LostItemStatus::class,
            'return_fee' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    /** The ride the item was left behind on. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The rider who reported the lost item. */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /** The driver of that ride, who is asked to check the car for the item. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** Waiting on the driver or support. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', LostItemStatus::open());
    }
}
