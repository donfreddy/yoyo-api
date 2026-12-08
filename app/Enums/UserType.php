<?php

namespace App\Enums;

/** Mobile account type. One phone number may hold one account per type. */
enum UserType: string
{
    use HasEnumHelpers;

    case Rider = 'rider';
    case Driver = 'driver';
}
