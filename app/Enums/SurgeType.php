<?php

namespace App\Enums;

/** How a surge rule is triggered. */
enum SurgeType: string
{
    use HasEnumHelpers;

    case PeakHour = 'peak_hour';
    case Demand = 'demand';
    case Manual = 'manual';
}
