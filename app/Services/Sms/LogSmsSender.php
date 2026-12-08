<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Development sender: writes the SMS to storage/logs/laravel.log instead of sending it. */
class LogSmsSender implements SmsSender
{
    /** Writes the number and the text as an info line in the Laravel log; nothing is sent. */
    public function send(string $phone, string $message): void
    {
        Log::info("[SMS] to {$phone}: {$message}");
    }
}
