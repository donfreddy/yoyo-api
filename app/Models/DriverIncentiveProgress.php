<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverIncentiveProgress extends Model
{
    protected $table = 'driver_incentive_progress';

    protected $fillable = ['driver_incentive_id', 'driver_id', 'period_start', 'progress', 'achieved_at', 'rewarded_at'];

    /** period_start reads as a date, progress as a float, achieved_at and rewarded_at as date-times (null until reached or paid). */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'progress' => 'float',
            'achieved_at' => 'datetime',
            'rewarded_at' => 'datetime',
        ];
    }

    /** The incentive this row tracks progress towards. */
    public function incentive(): BelongsTo
    {
        return $this->belongsTo(DriverIncentive::class, 'driver_incentive_id');
    }

    /** The driver whose progress this is. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
