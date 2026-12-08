<?php

namespace App\Enums;

/** Party that cancelled a ride. */
enum CancelledBy: string
{
    use HasEnumHelpers;

    case Rider = 'rider';
    case Driver = 'driver';
    case Admin = 'admin';
    case System = 'system';
}
