<?php

namespace App\Enums;

/** Review state of a no-show report: open, disputed by the rider, upheld, or reversed (money returned). */
enum NoShowStatus: string
{
    use HasEnumHelpers;

    case Open = 'open';
    case Disputed = 'disputed';
    case Upheld = 'upheld';
    case Reversed = 'reversed';

    /** Still waiting for an admin decision. */
    public function isPending(): bool
    {
        return $this === self::Open || $this === self::Disputed;
    }
}
