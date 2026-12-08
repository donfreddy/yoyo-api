<?php

namespace App\Enums;

/** Reset period of a driver incentive target. */
enum IncentivePeriod: string
{
    use HasEnumHelpers;

    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
}
