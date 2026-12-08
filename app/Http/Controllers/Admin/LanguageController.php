<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LanguageRequest;
use App\Models\ActivityLog;
use App\Models\Language;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The languages the apps offer. The default language is kept in step with the localization.default_language
 * setting (new users, API fallback) and is the language of the base text in Content (CMS).
 */
class LanguageController extends Controller
{
    /** The apps are translated into these languages; others show English until added to the apps (see the docs). */
    public const APP_LANGUAGES = ['en', 'ar', 'es', 'fr', 'bn'];

    /** Languages in display order, marking which ones the server texts are translated into (lang/{code}.json; English is built in). */
    public function index(): View
    {
        return view('admin.languages.index', [
            'languages' => Language::orderBy('sort_order')->orderBy('name')->get(),
            // English is the source language of the server texts; others need lang/{code}.json.
            'serverTranslated' => fn (Language $language) => $language->code === 'en' || file_exists(lang_path("{$language->code}.json")),
        ]);
    }

    /** Blank form for a new language: left-to-right, active, placed last in the order. */
    public function create(): View
    {
        return view('admin.languages.form', ['language' => new Language(['direction' => 'ltr', 'is_active' => true, 'sort_order' => Language::max('sort_order') + 1])]);
    }

    /** Adds the language with a unique code (en, bn, pt_BR) and logs it; apps not yet translated into it show English. */
    public function store(LanguageRequest $request): RedirectResponse
    {
        $language = Language::create($request->validated());
        ActivityLog::record('created', "Added language {$language->name} ({$language->code})", $language);

        return redirect()->route('admin.languages.index')->with('success', __('Language added.'));
    }

    /** Edit form for the language's names, code, text direction, flag and order. */
    public function edit(Language $language): View
    {
        return view('admin.languages.form', ['language' => $language]);
    }

    /** Saves the language and logs it; refuses to switch off the default language or change its code. */
    public function update(LanguageRequest $request, Language $language): RedirectResponse
    {
        if ($language->is_default && ! $request->boolean('is_active')) {
            return back()->withInput()->with('error', __('The default language cannot be switched off. Make another language the default first.'));
        }
        if ($language->is_default && $request->validated('code') !== $language->code) {
            return back()->withInput()->with('error', __('The code of the default language cannot change.'));
        }

        $language->update($request->validated());
        ActivityLog::record('updated', "Updated language {$language->name} ({$language->code})", $language);

        return redirect()->route('admin.languages.index')->with('success', __('Language saved.'));
    }

    /** One default language: it becomes active, and new users and the API fall back to it. */
    public function makeDefault(Language $language): RedirectResponse
    {
        DB::transaction(function () use ($language) {
            Language::whereKeyNot($language->id)->update(['is_default' => false]);
            $language->update(['is_default' => true, 'is_active' => true]);
            Setting::setValue('localization.default_language', $language->code, 'localization', isPublic: true);
        });
        ActivityLog::record('updated', "Made {$language->name} ({$language->code}) the default language", $language);

        return redirect()->route('admin.languages.index')->with('success', __(':name is now the default language.', ['name' => $language->name]));
    }
}
