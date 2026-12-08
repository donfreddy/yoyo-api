<?php

namespace App\Services\Rating;

use App\Enums\RideStatus;
use App\Exceptions\ApiException;
use App\Models\Rating;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Two-way ratings after a completed ride: the rider rates the driver and the driver rates the rider,
 * once each. The rated user's average is recomputed from all their ratings, so it never drifts.
 */
class RatingService
{
    /** @param  array<int, string>  $tags  keys from config('ridex.ratings.tags') */
    public function rate(Ride $ride, User $rater, int $stars, ?string $review, array $tags = []): Rating
    {
        if ($ride->status !== RideStatus::Completed) {
            throw new ApiException(__('You can rate a ride once it is completed.'), 409, 'ride_not_completed');
        }

        $ride->loadMissing(['rider', 'driver.user']);
        $byRider = $ride->rider_id === $rater->id;
        $ratee = $byRider ? $ride->driver?->user : $ride->rider;

        if (! $ratee) {
            throw new ApiException(__('There is nobody to rate on this ride.'), 409, 'nothing_to_rate');
        }

        return DB::transaction(function () use ($ride, $rater, $ratee, $byRider, $stars, $review, $tags) {
            // Serialises ratings of the same person, so the duplicate check and the average stay exact.
            $ratee = User::whereKey($ratee->id)->lockForUpdate()->firstOrFail();

            if (Rating::where('ride_id', $ride->id)->where('rater_id', $rater->id)->exists()) {
                throw new ApiException(__('You have already rated this ride.'), 409, 'already_rated');
            }

            $rating = Rating::create([
                'ride_id' => $ride->id,
                'rater_id' => $rater->id,
                'ratee_id' => $ratee->id,
                'rater_type' => $byRider ? Rating::RATER_RIDER : Rating::RATER_DRIVER,
                'rating' => $stars,
                'review' => $review,
                'tags' => array_values($tags) ?: null,
            ]);

            $stats = Rating::where('ratee_id', $ratee->id)->selectRaw('AVG(rating) as average, COUNT(*) as total')->first();
            $ratee->forceFill(['rating' => round((float) $stats->average, 2), 'total_ratings' => (int) $stats->total])->save();

            return $rating;
        });
    }

    /** @return array<int, array{key: string, label: string}> */
    public function tags(string $raterType): array
    {
        return collect(config("ridex.ratings.tags.{$raterType}", []))
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => __($label)])
            ->values()
            ->all();
    }
}
