<?php

namespace App\Enums;

/**
 * Ride lifecycle; allowedTransitions() is the source of truth. Always check canTransitionTo()
 * before changing status so out-of-order events (e.g. "arrived" after a cancel) are rejected.
 */
enum RideStatus: string
{
    use HasEnumHelpers;

    case Scheduled = 'scheduled';           // Booked for later, not yet dispatched
    case Searching = 'searching';           // Dispatch engine is looking for a driver
    case Accepted = 'accepted';             // Driver assigned, heading to pickup
    case Arrived = 'arrived';               // Driver at pickup, waiting for rider
    case Started = 'started';               // Rider on board (OTP verified)
    case Completed = 'completed';           // Trip finished, fare finalised
    case Cancelled = 'cancelled';           // Cancelled by rider / driver / admin / system
    case NoDriverFound = 'no_driver_found'; // Dispatch exhausted all attempts

    /** @return array<int, self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Scheduled => [self::Searching, self::Cancelled],
            self::Searching => [self::Accepted, self::Cancelled, self::NoDriverFound],
            self::Accepted => [self::Arrived, self::Cancelled, self::Searching], // Searching = driver dropped out, re-dispatch
            self::Arrived => [self::Started, self::Cancelled, self::Searching],
            self::Started => [self::Completed],
            self::Completed, self::Cancelled, self::NoDriverFound => [],
        };
    }

    /** Whether a ride in this status may move to $next; false for any change not listed in allowedTransitions(). */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /** Ride is in progress and occupies a driver. */
    public function isOngoing(): bool
    {
        return in_array($this, [self::Accepted, self::Arrived, self::Started], true);
    }

    /** Terminal states never change again. */
    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::NoDriverFound], true);
    }

    /** @return array<int, string> */
    public static function activeValues(): array
    {
        return [self::Searching->value, self::Accepted->value, self::Arrived->value, self::Started->value];
    }
}
