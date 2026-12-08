<?php

namespace App\Models\Concerns;

/**
 * `translations` column = {"ar": {"title": "..."}}; translate('title') returns the
 * current locale's value, falling back to the base column.
 */
trait HasTranslations
{
    /** The attribute in $locale (default: the current app language), or the base column when that language has no text. */
    public function translate(string $attribute, ?string $locale = null): mixed
    {
        $locale ??= app()->getLocale();

        return data_get($this->translations, "{$locale}.{$attribute}") ?? $this->getAttribute($attribute);
    }
}
