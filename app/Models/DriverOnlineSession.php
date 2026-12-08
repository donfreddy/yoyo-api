<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverOnlineSession extends Model
{
    public $timestamps = false;

    protected $fillable = ['driver_id', 'started_at', 'ended_at'];

    /** started_at and ended_at read as dates; ended_at stays null while the driver is still online. */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** The driver who was online during this session. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
