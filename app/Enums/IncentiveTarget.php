<?php

namespace App\Enums;

/** Metric a driver incentive is measured on. */
enum IncentiveTarget: string
{
    use HasEnumHelpers;

    case Trips = 'trips';
    case Earnings = 'earnings';
    case OnlineHours = 'online_hours';
}
