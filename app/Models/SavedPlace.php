<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedPlace extends Model
{
    protected $fillable = ['user_id', 'label', 'name', 'address', 'lat', 'lng'];

    /** lat and lng read as floats. */
    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    /** The rider who saved the place. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
