<?php

namespace App\Enums;

/** Kind of in-ride chat message. */
enum ChatMessageType: string
{
    use HasEnumHelpers;

    case Text = 'text';
    case QuickReply = 'quick_reply';
    case Image = 'image';
    case Location = 'location';
}
