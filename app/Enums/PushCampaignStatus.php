<?php

namespace App\Enums;

/** Push campaign lifecycle: waiting for its time, being delivered, done, or stopped by an error. */
enum PushCampaignStatus: string
{
    use HasEnumHelpers;

    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
}
