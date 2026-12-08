<?php

namespace App\Services\Tracking;

use App\Enums\RideStatus;
use App\Events\DriverLocationUpdated;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\Zone;
use App\Services\Maps\GeoPoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ingests driver GPS: keeps the live position and zone, stores the trail of a trip in progress,
 * drops implausible jumps and rejects mock (spoofed) locations.
 */
class LocationService
{
    /**
     * @param  array<int, array{lat: float, lng: float, heading?: ?int, recorded_at?: ?string}>  $points
     * @return int Points accepted
     */
    public function record(Driver $driver, array $points, bool $isMock = false): int
    {
        if ($isMock && setting('tracking.block_mock_locations')) {
            $this->flagSpoofing($driver);

            throw new ApiException(__('Mock locations are not allowed. Disable fake GPS apps to continue.'), 422, 'mock_location');
        }

        $accepted = $this->plausiblePoints($driver, $points);
        if (! $accepted) {
            return 0;
        }

        $latest = end($accepted);
        $ride = $driver->activeRide();

        DB::transaction(function () use ($driver, $accepted, $latest, $ride) {
            $driver->forceFill([
                'current_lat' => $latest['lat'],
                'current_lng' => $latest['lng'],
                'heading' => $latest['heading'] ?? $driver->heading,
                'location_updated_at' => $latest['recorded_at'],
                'zone_id' => $this->zoneFor($driver, $latest['lat'], $latest['lng'])?->id,
            ])->save();

            if ($ride?->status === RideStatus::Started) {
                $ride->locations()->insert(array_map(fn ($p) => [
                    'ride_id' => $ride->id, 'lat' => $p['lat'], 'lng' => $p['lng'], 'recorded_at' => $p['recorded_at'],
                ], array_filter($accepted, fn ($p) => $p['recorded_at']->gte($ride->started_at))));
            }
        });

        if ($ride) {
            DriverLocationUpdated::dispatch($driver, $ride);
        }

        return count($accepted);
    }

    /** Distance of a trip's GPS trail in km, or null when there are too few points to trust it. */
    public function trailDistanceKm(Ride $ride): ?float
    {
        $points = $ride->locations()->get(['lat', 'lng']);
        if ($points->count() < (int) setting('tracking.min_trail_points')) {
            return null;
        }

        $km = 0.0;
        for ($i = 1; $i < $points->count(); $i++) {
            $km += (new GeoPoint($points[$i - 1]->lat, $points[$i - 1]->lng))->distanceTo(new GeoPoint($points[$i]->lat, $points[$i]->lng));
        }

        return round($km, 2);
    }

    /**
     * Sorted, newer-than-stored points whose implied speed from the previous point is realistic.
     *
     * @return array<int, array{lat: float, lng: float, heading: ?int, recorded_at: CarbonImmutable}>
     */
    private function plausiblePoints(Driver $driver, array $points): array
    {
        $maxSpeed = (float) setting('tracking.max_speed_kmh');
        $previous = $driver->current_lat !== null && $driver->location_updated_at
            ? ['point' => new GeoPoint($driver->current_lat, $driver->current_lng), 'at' => CarbonImmutable::parse($driver->location_updated_at)]
            : null;

        $points = array_map(fn ($p) => [
            'lat' => (float) $p['lat'],
            'lng' => (float) $p['lng'],
            'heading' => isset($p['heading']) ? (int) $p['heading'] : null,
            'recorded_at' => CarbonImmutable::parse($p['recorded_at'] ?? now())->min(now()),
        ], $points);
        usort($points, fn ($a, $b) => $a['recorded_at'] <=> $b['recorded_at']);

        $accepted = [];
        foreach ($points as $p) {
            if ($previous && $p['recorded_at']->lt($previous['at'])) {
                continue; // older than what we already have
            }

            $point = new GeoPoint($p['lat'], $p['lng']);
            if ($previous) {
                $hours = max(1, $previous['at']->diffInSeconds($p['recorded_at'])) / 3600;
                if ($previous['point']->distanceTo($point) / $hours > $maxSpeed) {
                    continue; // teleport: GPS glitch or spoofing
                }
            }

            $accepted[] = $p;
            $previous = ['point' => $point, 'at' => $p['recorded_at']];
        }

        return $accepted;
    }

    /** Point-in-polygon is cheap; only search all zones when the driver has left the current one. */
    private function zoneFor(Driver $driver, float $lat, float $lng): ?Zone
    {
        $current = $driver->zone;

        return $current && $current->is_active && $current->containsPoint($lat, $lng) ? $current : Zone::findByPoint($lat, $lng);
    }

    /** Adds one to the driver's mock-location counter, stamps the time and records the attempt in the activity log. */
    private function flagSpoofing(Driver $driver): void
    {
        $driver->forceFill(['gps_spoof_flags' => $driver->gps_spoof_flags + 1, 'last_spoof_at' => now()])->save();
        ActivityLog::record('gps_spoof', "Driver #{$driver->id} sent a mock location", $driver, causer: $driver->user);
    }
}
