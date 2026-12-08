<?php

namespace App\Http\Middleware;

use App\Models\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Response language: `X-Locale` / `Accept-Language` header, then the user's saved language,
 * then the platform default. Validation and error messages follow it automatically.
 */
class SetApiLocale
{
    /** Sets the locale from the first of X-Locale, Accept-Language, the user's saved language and the default; an inactive code gets the default. */
    public function handle(Request $request, Closure $next): Response
    {
        $supported = Language::activeCodes();
        $default = setting('localization.default_language');

        // Runs before authentication (so 401/404/429 messages are translated), hence the explicit guard.
        $locale = $request->header('X-Locale')
            ?? (filled($request->header('Accept-Language')) ? $request->getPreferredLanguage($supported) : null)
            ?? $request->user('sanctum')?->language
            ?? $default;

        app()->setLocale(in_array($locale, $supported, true) ? $locale : $default);

        return $next($request);
    }
}
