<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Texts to people who have no app account (emergency contacts): sent through Twilio when it is
 * configured; outside production they are written to the log instead. A failed text never breaks the request.
 */
class SmsService
{
    private const VISIBLE_PHONE_DIGITS = 4;

    /** Whether a text will really go out (in production only Twilio counts). */
    public static function canSend(): bool
    {
        return TwilioSmsSender::isConfigured() || ! app()->isProduction();
    }

    /** Sends through Twilio (or the log outside production); on failure it logs a warning and returns false, never throwing. */
    public function send(string $phone, string $message): bool
    {
        if (! self::canSend()) {
            // Never put the text in the log in production: it holds a live trip link and a phone number.
            Log::warning('SMS not sent: Twilio is not configured.');

            return false;
        }

        $sender = TwilioSmsSender::isConfigured() ? app(TwilioSmsSender::class) : app(LogSmsSender::class);

        try {
            $sender->send($phone, $message);

            return true;
        } catch (Throwable $e) {
            Log::warning('SMS to '.Str::mask($phone, '*', 0, -self::VISIBLE_PHONE_DIGITS).' failed: '.$e->getMessage());

            return false;
        }
    }
}
