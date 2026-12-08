<?php

namespace App\Enums;

/** Payment state of a ride or payment record. */
enum PaymentStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case Processing = 'processing';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';
    case Cancelled = 'cancelled';

    /** Paid, even if some or all of it was refunded since: nothing is due any more. */
    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::PartiallyRefunded, self::Refunded], true);
    }
}
