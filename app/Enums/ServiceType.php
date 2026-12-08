<?php

namespace App\Enums;

/** Pricing family a fare plan applies to (rides and scheduled rides share 'ride'). */
enum ServiceType: string
{
    use HasEnumHelpers;

    case Ride = 'ride';
    case Rental = 'rental';
    case Outstation = 'outstation';
}
