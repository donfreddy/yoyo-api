<?php

namespace App\Services\Dispatch;

use App\Models\Driver;

/**
 * Scored matching (opt-in): ranks drivers by a weighted 0–100 score from distance, idle time, rating and acceptance rate.
 * Each factor is 0–1 and the weights come from Admin → Settings → Dispatch, so every offer can show why it was made.
 */
class DriverScorer
{
    /** Idle time stops adding to the score after this many minutes. */
    private const IDLE_CAP_MINUTES = 60;

    private const MAX_RATING = 5;

    private const PERCENT = 100;

    /** Settings key of each factor's weight. */
    public const WEIGHTS = [
        'distance' => 'dispatch.weight_distance',
        'idle' => 'dispatch.weight_idle',
        'rating' => 'dispatch.weight_rating',
        'acceptance' => 'dispatch.weight_acceptance',
    ];

    /**
     * The driver's score for a pickup $distanceKm away within the round's $radiusKm (needs the driver's user loaded).
     *
     * @return array{score: float, factors: array<string, float>}
     */
    public function score(Driver $driver, float $distanceKm, float $radiusKm): array
    {
        // A driver who has not finished a trip yet counts as fully idle.
        $idleMinutes = $driver->last_trip_ended_at ? $driver->last_trip_ended_at->diffInMinutes(now()) : self::IDLE_CAP_MINUTES;

        $factors = [
            'distance' => $radiusKm > 0 ? max(0.0, 1 - $distanceKm / $radiusKm) : 1.0,
            'idle' => min(self::IDLE_CAP_MINUTES, max(0, $idleMinutes)) / self::IDLE_CAP_MINUTES,
            'rating' => min(self::MAX_RATING, (float) $driver->user->rating) / self::MAX_RATING,
            'acceptance' => $driver->acceptance_rate / self::PERCENT,
        ];

        $weights = array_map(fn (string $key) => max(0, (int) setting($key)), self::WEIGHTS);
        $total = array_sum($weights);
        $score = $total > 0 ? array_sum(array_map(fn (string $name) => $weights[$name] * $factors[$name], array_keys($factors))) / $total : 0.0;

        return [
            'score' => round($score * self::PERCENT, 2),
            'factors' => array_map(fn (float $value) => round($value, 2), $factors),
        ];
    }
}
