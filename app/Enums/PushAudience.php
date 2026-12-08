<?php

namespace App\Enums;

/** Who receives a push campaign. */
enum PushAudience: string
{
    use HasEnumHelpers;

    case All = 'all';
    case Riders = 'riders';
    case Drivers = 'drivers';

    /** "All users", "Riders" or "Drivers" (overrides the generic "snake_case → Title Case" helper). */
    public function label(): string
    {
        return $this === self::All ? 'All users' : ucfirst($this->value);
    }
}
