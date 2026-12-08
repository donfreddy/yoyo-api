<?php

namespace App\Enums;

/** Promo code discount calculation. */
enum DiscountType: string
{
    use HasEnumHelpers;

    case Percentage = 'percentage';
    case Fixed = 'fixed';
}
