<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

if (! function_exists('setting')) {
    /**
     * Runtime setting. Precedence: settings table > config('ridex.<key>') (.env) > $default.
     * Cached forever and flushed on save, so safe in hot paths (dispatch, pricing).
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::getValue($key, config('ridex.'.$key, $default));
    }
}

if (! function_exists('money')) {
    /** Format an amount with the configured currency symbol/position. */
    function money(float|int|string|null $amount, ?string $symbol = null): string
    {
        $symbol ??= (string) setting('currency.symbol');
        $formatted = number_format((float) $amount, (int) setting('currency.decimals'));

        return setting('currency.position') === 'right' ? $formatted.' '.$symbol : $symbol.$formatted;
    }
}

if (! function_exists('storage_url')) {
    /** Public URL for a stored file path (works for local "public" disk and S3). */
    function storage_url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        $url = Storage::disk(config('ridex.uploads.disk'))->url($path);

        // Local uploads follow the host the client used (the Android emulator reaches this server as 10.0.2.2); S3 URLs stay.
        return config('ridex.uploads.disk') === 'public' ? url((string) parse_url($url, PHP_URL_PATH)) : $url;
    }
}

if (! function_exists('setting_file_url')) {
    /** A file uploaded in Admin → Settings (e.g. "branding.logo"), else the bundled default from config/ridex.php. */
    function setting_file_url(string $key): ?string
    {
        $uploaded = Setting::getValue($key);
        $default = config('ridex.'.$key);

        return $uploaded ? storage_url($uploaded) : ($default ? asset($default) : null);
    }
}

if (! function_exists('secret_hint')) {
    /** "Saved · ends in 4f2a": tells admins which key is stored without revealing it. */
    function secret_hint(?string $secret): ?string
    {
        $visibleChars = 4;

        return filled($secret) ? __('Saved · ends in :end', ['end' => substr($secret, -$visibleChars)]) : null;
    }
}

if (! function_exists('private_file_url')) {
    /**
     * Short-lived signed URL for a file on the private disk (KYC documents).
     * Works for the local disk (Laravel "serve" signed route) and S3 alike.
     */
    function private_file_url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return Storage::disk(config('ridex.uploads.private_disk'))
            ->temporaryUrl($path, now()->addMinutes((int) config('ridex.uploads.private_url_ttl_minutes', 30)));
    }
}

if (! function_exists('full_phone')) {
    /** "+1" + "5550000001" => "+15550000001" (strips spaces, dashes and a leading trunk 0). */
    function full_phone(string $countryCode, string $phone): string
    {
        return '+'.ltrim(preg_replace('/\D/', '', $countryCode), '0').ltrim(preg_replace('/\D/', '', $phone), '0');
    }
}

if (! function_exists('brand_color')) {
    /**
     * Brand colour as a safe CSS value (it is injected into a style attribute,
     * so anything that is not a hex colour falls back to the default).
     */
    function brand_color(): string
    {
        $color = (string) setting('branding.primary_color');

        return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color) ? $color : config('ridex.branding.primary_color');
    }
}
