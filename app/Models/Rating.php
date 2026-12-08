<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Two-way rating: rider → driver and driver → rider, one each per ride. */
class Rating extends Model
{
    public const RATER_RIDER = 'rider';

    public const RATER_DRIVER = 'driver';

    public const MIN_STARS = 1;

    public const MAX_STARS = 5;

    protected $fillable = ['ride_id', 'rater_id', 'ratee_id', 'rater_type', 'rating', 'review', 'tags'];

    /** rating (1–5 stars) reads as an integer, tags (the quick feedback keys the rater picked) as an array. */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'tags' => 'array',
        ];
    }

    /** The completed ride being rated. */
    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    /** The user who gave the rating: the rider, or the driver's user account. */
    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rater_id');
    }

    /** The user who was rated; their average rating is recalculated from these rows. */
    public function ratee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ratee_id');
    }
}
