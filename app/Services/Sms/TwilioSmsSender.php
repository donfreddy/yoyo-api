<?php

namespace App\Services\Sms;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Twilio Programmable SMS via the REST API (no SDK dependency).
 * Credentials: Admin → SMS settings, falling back to TWILIO_* in .env.
 */
class TwilioSmsSender implements SmsSender
{
    private const TIMEOUT_SECONDS = 10;

    /** Whether the account SID, auth token and sender number are all set, in the admin settings or .env. */
    public static function isConfigured(): bool
    {
        return self::credentials() !== null;
    }

    /** Posts the text to Twilio's Messages API; throws a 503 ApiException when not configured and a 502 when Twilio refuses it. */
    public function send(string $phone, string $message): void
    {
        [$sid, $token, $from] = self::credentials()
            ?? throw new ApiException(__('SMS service is not configured.'), 503, 'sms_not_configured');

        $response = Http::withBasicAuth($sid, $token)
            ->asForm()
            ->timeout(self::TIMEOUT_SECONDS)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $phone,
                'From' => $from,
                'Body' => $message,
            ]);

        if ($response->failed()) {
            Log::warning('Twilio SMS failed', ['phone' => $phone, 'status' => $response->status(), 'body' => $response->json('message')]);

            throw new ApiException(__('The text message could not be sent. Please try again.'), 502, 'sms_failed');
        }
    }

    /** @return array{0: string, 1: string, 2: string}|null */
    private static function credentials(): ?array
    {
        $sid = setting('sms.twilio.sid') ?: config('services.twilio.sid');
        $token = setting('sms.twilio.token') ?: config('services.twilio.token');
        $from = setting('sms.twilio.from') ?: config('services.twilio.from');

        return $sid && $token && $from ? [$sid, $token, $from] : null;
    }
}
