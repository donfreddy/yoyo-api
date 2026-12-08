<?php

namespace App\Enums;

/** Support ticket lifecycle. */
enum TicketStatus: string
{
    use HasEnumHelpers;

    case Open = 'open';
    case InProgress = 'in_progress';
    case AwaitingReply = 'awaiting_reply';
    case Resolved = 'resolved';
    case Closed = 'closed';

    /** Still waiting on support (the admin queue and its menu badge). */
    public static function needsSupport(): array
    {
        return [self::Open, self::InProgress];
    }

    /** Closed tickets take no more replies; resolved ones can still be answered. */
    public function isClosed(): bool
    {
        return $this === self::Closed;
    }
}
