<?php

namespace App\Services\Driver;

use App\Exceptions\ApiException;
use App\Models\Driver;
use App\Models\DriverDestination;
use App\Models\Ride;
use App\Services\Maps\GeoPoint;
use Illuminate\Support\Facades\DB;

/**
 * Destination mode: a driver heading somewhere (e.g. home after a shift) only gets trips that end closer to it.
 * Each destination set counts against a daily limit; it ends when cleared, when they go offline or when they arrive.
 */
class DestinationService
{
    /** A trip ending this close to the destination means the driver has arrived. */
    private const ARRIVED_KM = 1.0;

    /** Whether the admin has turned destination mode on (the dispatch.destination_mode setting). */
    public function enabled(): bool
    {
        return (bool) setting('dispatch.destination_mode');
    }

    /**
     * What the driver app shows, or null while destination mode is off.
     *
     * @return array{destination: ?array{address: string, lat: float, lng: float, set_at: string}, uses_left: int}|null
     */
    public function state(Driver $driver): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $destination = $driver->activeDestination()->first();

        return [
            'destination' => $destination ? [
                'address' => $destination->address,
                'lat' => $destination->lat,
                'lng' => $destination->lng,
                'set_at' => $destination->set_at->toIso8601String(),
            ] : null,
            'uses_left' => $this->usesLeft($driver),
        ];
    }

    /**
     * Starts a new destination, replacing any current one, and uses up one of today's allowance.
     * Throws ApiException when the mode is off (403), the driver is offline (409), within ARRIVED_KM of it or out of uses (422).
     */
    public function set(Driver $driver, string $address, GeoPoint $point): DriverDestination
    {
        if (! $this->enabled()) {
            throw new ApiException(__('Destination mode is turned off.'), 403, 'destination_mode_disabled');
        }
        if (! $driver->is_online) {
            throw new ApiException(__('Go online to set a destination.'), 409, 'offline');
        }
        // A driver already there would get no trips at all: none can end closer to it.
        if ($driver->current_lat !== null && (new GeoPoint($driver->current_lat, $driver->current_lng))->distanceTo($point) <= self::ARRIVED_KM) {
            throw new ApiException(__('You are already there. Choose a destination further away.'), 422, 'destination_too_close');
        }
        if ($this->usesLeft($driver) === 0) {
            throw new ApiException(__('You have used all your destinations for today.'), 422, 'destination_limit_reached');
        }

        return DB::transaction(function () use ($driver, $address, $point) {
            $this->end($driver);

            return $driver->destinations()->create(['address' => $address, 'lat' => $point->lat, 'lng' => $point->lng, 'set_at' => now()]);
        });
    }

    /** Ends the driver's current destination, if any; used when they clear it, go offline or arrive. */
    public function end(Driver $driver): void
    {
        $driver->destinations()->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    /** After a completed trip: ends the destination when the drop-off was within ARRIVED_KM of it. */
    public function endIfReached(Driver $driver, Ride $ride): void
    {
        $destination = $driver->activeDestination()->first();
        if ($destination && $ride->drop_lat !== null && $this->dropOf($ride)->distanceTo($destination->point()) <= self::ARRIVED_KM) {
            $this->end($driver);
        }
    }

    /** Dispatch check: with a destination, only trips that end closer to it than the driver is now (rentals have no end). */
    public function allows(Driver $driver, Ride $ride): bool
    {
        $destination = $driver->activeDestination;
        if ($destination === null || ! $this->enabled()) {
            return true;
        }
        if ($ride->drop_lat === null) {
            return false;
        }
        $target = $destination->point();

        return $this->dropOf($ride)->distanceTo($target) < (new GeoPoint($driver->current_lat, $driver->current_lng))->distanceTo($target);
    }

    /** The daily limit setting minus the destinations set since the start of the driver's local day, never below zero. */
    private function usesLeft(Driver $driver): int
    {
        $used = $driver->destinations()->where('set_at', '>=', $driver->localStartOfDay())->count();

        return max(0, (int) setting('dispatch.destination_daily_limit') - $used);
    }

    /** The ride's drop-off point; callers check drop_lat first, as rentals have none. */
    private function dropOf(Ride $ride): GeoPoint
    {
        return new GeoPoint($ride->drop_lat, $ride->drop_lng);
    }
}
