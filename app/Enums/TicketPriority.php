<?php

namespace App\Enums;

/** Support ticket priority. */
enum TicketPriority: string
{
    use HasEnumHelpers;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';
}
