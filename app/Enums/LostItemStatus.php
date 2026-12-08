<?php

namespace App\Enums;

/** Lost & Found case state. */
enum LostItemStatus: string
{
    use HasEnumHelpers;

    case Reported = 'reported';
    case DriverContacted = 'driver_contacted';
    case Found = 'found';
    case Returned = 'returned';
    case NotFound = 'not_found';
    case Closed = 'closed';

    /** What the driver can answer after checking the car. */
    public static function driverUpdates(): array
    {
        return [self::Found, self::Returned, self::NotFound];
    }

    /** Waiting on the driver or support. */
    public static function open(): array
    {
        return [self::Reported, self::DriverContacted, self::Found];
    }
}
