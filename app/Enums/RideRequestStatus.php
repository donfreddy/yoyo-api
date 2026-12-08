<?php

namespace App\Enums;

/** State of a single dispatch offer sent to one driver. */
enum RideRequestStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Timeout = 'timeout';
    case Cancelled = 'cancelled';
}
