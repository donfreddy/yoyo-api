<?php

namespace App\Enums;

/** KYC / onboarding state of a driver profile. */
enum DriverApprovalStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
