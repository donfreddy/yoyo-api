<?php

namespace App\Enums;

/** Referral reward state. */
enum ReferralStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case Completed = 'completed';
    case Expired = 'expired';
}
