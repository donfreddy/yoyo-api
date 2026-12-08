<?php

namespace App\Enums;

/** Driver payout request state. */
enum WithdrawalStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';
}
