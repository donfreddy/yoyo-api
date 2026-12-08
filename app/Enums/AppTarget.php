<?php

namespace App\Enums;

/** Which mobile app(s) a piece of content targets. */
enum AppTarget: string
{
    use HasEnumHelpers;

    case Rider = 'rider';
    case Driver = 'driver';
    case Both = 'both';
}
