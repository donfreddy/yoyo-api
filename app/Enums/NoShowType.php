<?php

namespace App\Enums;

/** Who didn't turn up: the rider (reported by the driver) or the driver (reported by the rider). */
enum NoShowType: string
{
    use HasEnumHelpers;

    case Rider = 'rider_no_show';
    case Driver = 'driver_no_show';

    /** Translated name for the admin panel. */
    public function title(): string
    {
        return match ($this) {
            self::Rider => __('Rider no-show'),
            self::Driver => __('Driver no-show'),
        };
    }
}
