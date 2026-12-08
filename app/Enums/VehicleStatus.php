<?php

namespace App\Enums;

/** Admin approval state of a driver's vehicle. */
enum VehicleStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
