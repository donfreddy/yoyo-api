<?php

namespace App\Enums;

/** SOS alert handling state. */
enum SosStatus: string
{
    use HasEnumHelpers;

    case Active = 'active';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';
    case FalseAlarm = 'false_alarm';

    /** Not yet closed by support. */
    public static function open(): array
    {
        return [self::Active, self::Acknowledged];
    }
}
