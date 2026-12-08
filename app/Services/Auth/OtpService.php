<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\OtpVerification;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\TwilioSmsSender;
use Illuminate\Support\Facades\Hash;

/**
 * Server-side OTP for the "twilio"/"log" providers ("firebase" apps use /auth/firebase instead). Codes are hashed,
 * one live per phone, expiring and attempt-capped; demo numbers accept a fixed code only in RIDEX_DEMO_MODE.
 */
class OtpService
{
    /** Provider name => sender class. "firebase" has no server sender. */
    public const SENDERS = [
        'log' => LogSmsSender::class,
        'twilio' => TwilioSmsSender::class,
    ];

    /** "log", "twilio" or "firebase": the admin setting first, then the config default. */
    public function provider(): string
    {
        return (string) (setting('auth.otp_provider') ?: config('ridex.auth.otp_provider'));
    }

    /** @return array{expires_in: int, debug_code?: string} */
    public function send(string $countryCode, string $phone, string $purpose = 'login'): array
    {
        $provider = $this->provider();
        $fullPhone = full_phone($countryCode, $phone);
        $isDemo = $this->isDemoNumber($fullPhone);

        if (! $isDemo && ! isset(self::SENDERS[$provider])) {
            // Firebase mode: the app must use Firebase Phone Auth.
            throw new ApiException(__('Use Firebase phone verification for this app.'), 422, 'otp_via_firebase');
        }

        $code = $isDemo ? (string) config('ridex.auth.demo_otp') : $this->generateCode();
        $expiresIn = (int) config('ridex.auth.otp_expiry_minutes') * 60;

        // One live code per phone + purpose.
        OtpVerification::where(['country_code' => $countryCode, 'phone' => $phone, 'purpose' => $purpose])
            ->whereNull('verified_at')
            ->delete();

        OtpVerification::create([
            'country_code' => $countryCode,
            'phone' => $phone,
            'purpose' => $purpose,
            'code' => $code, // hashed by the model cast
            'expires_at' => now()->addSeconds($expiresIn),
            'ip_address' => request()?->ip(),
        ]);

        if (! $isDemo) {
            $appName = setting('branding.app_name');
            app(self::SENDERS[$provider])->send(
                $fullPhone,
                __(':code is your :app verification code. Do not share it with anyone.', ['code' => $code, 'app' => $appName])
            );
        }

        $result = ['expires_in' => $expiresIn];

        // Convenience for local development only – never returned in production.
        if ($provider === 'log' && config('app.debug') && ! app()->isProduction()) {
            $result['debug_code'] = $code;
        }

        return $result;
    }

    /** Consumes the code on success; throws ApiException otherwise. */
    public function verify(string $countryCode, string $phone, string $code, string $purpose = 'login'): void
    {
        $otp = OtpVerification::where(['country_code' => $countryCode, 'phone' => $phone, 'purpose' => $purpose])
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otp) {
            throw new ApiException(__('Please request a new verification code.'), 422, 'otp_not_found');
        }
        if ($otp->isExpired()) {
            throw new ApiException(__('The verification code has expired. Please request a new one.'), 422, 'otp_expired');
        }
        if ($otp->attempts >= (int) config('ridex.auth.otp_max_attempts')) {
            throw new ApiException(__('Too many wrong attempts. Please request a new code.'), 429, 'otp_attempts_exceeded');
        }

        if (! Hash::check($code, $otp->code)) {
            $otp->increment('attempts');
            $left = max(0, (int) config('ridex.auth.otp_max_attempts') - $otp->attempts);

            throw new ApiException(__('Invalid verification code. :left attempt(s) left.', ['left' => $left]), 422, 'otp_invalid');
        }

        $otp->forceFill(['verified_at' => now()])->save();
    }

    /** Whether demo mode is on and the number is a demo phone, which takes the fixed demo code and gets no SMS. */
    public function isDemoNumber(string $fullPhone): bool
    {
        return config('ridex.auth.demo_mode') && in_array($fullPhone, config('ridex.auth.demo_phones', []), true);
    }

    /** A random numeric code of the configured length (6 digits by default), zero-padded. */
    private function generateCode(): string
    {
        $length = (int) config('ridex.auth.otp_length', 6);

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }
}
