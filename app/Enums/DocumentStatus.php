<?php

namespace App\Enums;

/** Verification state of an uploaded driver document. */
enum DocumentStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
