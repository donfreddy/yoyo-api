<?php

namespace App\Http\Controllers;

use App\Models\Language;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * An information page (About, Terms, Privacy...) on the web: its address goes in the store listings.
 * ?lang= shows a translation (right to left where the language needs it).
 */
class PublicPageController extends Controller
{
    /** One active page in the ?lang language (else the default), right to left when needed; 404 when it is missing or switched off. */
    public function __invoke(Request $request, string $slug): View
    {
        $page = Page::where('slug', $slug)->where('is_active', true)->firstOrFail();

        $language = Language::active()->where('code', $request->query('lang'))->first()
            ?? Language::active()->where('code', setting('localization.default_language'))->first();
        if ($language) {
            app()->setLocale($language->code);
        }

        return view('share.page', ['page' => $page, 'rtl' => (bool) $language?->isRtl()]);
    }
}
