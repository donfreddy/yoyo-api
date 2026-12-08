<?php

namespace App\Support;

use App\Models\Language;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Form side of HasTranslations: `translations[{locale}][{field}]` inputs (x-admin.translation-fields)
 * become {"ar": {"title": "..."}}. Only languages shown on the form are rewritten.
 */
final class Translations
{
    /** @return array<int, string> */
    public static function locales(): array
    {
        return Language::translatable()->pluck('code')->all();
    }

    /**
     * @param  array<string, array<int, string>>  $fields  field => extra rules for its translated values
     * @return array<string, array<int, string>>
     */
    public static function rules(array $fields): array
    {
        $rules = ['translations' => ['nullable', 'array']];
        foreach (self::locales() as $locale) {
            foreach ($fields as $field => $fieldRules) {
                $rules["translations.{$locale}.{$field}"] = ['nullable', 'string', ...$fieldRules];
            }
        }

        return $rules;
    }

    /**
     * Blank values are dropped; $transform may clean a value (return '' to drop it).
     *
     * @param  array<int, string>  $fields
     */
    public static function fromRequest(Request $request, array $fields, ?array $existing = null, ?callable $transform = null): ?array
    {
        $locales = self::locales();
        $translations = Arr::except($existing ?? [], $locales);

        foreach ($locales as $locale) {
            foreach ($fields as $field) {
                $value = trim((string) $request->input("translations.{$locale}.{$field}"));
                $value = $transform && $value !== '' ? $transform($field, $value) : $value;
                if ($value !== '') {
                    $translations[$locale][$field] = $value;
                }
            }
        }

        return $translations ?: null;
    }
}
