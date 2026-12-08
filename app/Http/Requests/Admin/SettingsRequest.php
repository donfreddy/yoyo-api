<?php

namespace App\Http\Requests\Admin;

use App\Support\SettingsCatalog;
use Illuminate\Foundation\Http\FormRequest;

/** Validates one SettingsCatalog section; the section comes from the route (a parameter or a route default). */
class SettingsRequest extends FormRequest
{
    /** The rules SettingsCatalog defines for the section's fields; each section's route checks its own permission. */
    public function rules(): array
    {
        return SettingsCatalog::rules($this->route('section'));
    }

    /** Names each settings.{key} field by its SettingsCatalog label in validation messages. */
    public function attributes(): array
    {
        return collect(SettingsCatalog::fields($this->route('section')))
            ->mapWithKeys(fn (array $field, string $key) => ["settings.{$key}" => $field['label']])
            ->all();
    }
}
