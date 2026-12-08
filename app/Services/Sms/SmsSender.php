<?php

namespace App\Services\Sms;

/**
 * A text-message provider (one-time codes, SOS alerts, trip sharing). To add one, implement this and
 * map a name to it in OtpService::SENDERS; admins then select it with the `auth.otp_provider` setting.
 */
interface SmsSender
{
    /** @param string $phone Full international number, e.g. +15550000001 */
    public function send(string $phone, string $message): void;
}
