<?php

namespace App\Enums;

/** Booking product the rider selected. */
enum RideType: string
{
    use HasEnumHelpers;

    case Instant = 'instant';
    case Scheduled = 'scheduled';
    case Rental = 'rental';
    case Outstation = 'outstation';
}
