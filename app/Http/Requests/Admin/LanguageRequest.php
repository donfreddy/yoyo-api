<?php

namespace App\Http\Requests\Admin;

use App\Models\Language;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LanguageRequest extends FormRequest
{
    private const MAX_SORT_ORDER = 999;

    /** Admin language form: name, native name, unique locale code (en, bn, pt_BR), text direction, flag, order and active flag. */
    public function rules(): array
    {
        /** @var Language|null $language */
        $language = $this->route('language');

        return [
            'name' => ['required', 'string', 'max:60'],
            'native_name' => ['nullable', 'string', 'max:60'],
            // ISO 639-1/2 code, optionally with a region: en, bn, pt_BR (what the apps and the API use as locale).
            'code' => ['required', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/', Rule::unique('languages', 'code')->ignore($language)],
            'direction' => ['required', 'in:ltr,rtl'],
            'flag' => ['nullable', 'string', 'max:16'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:'.self::MAX_SORT_ORDER],
            'is_active' => ['boolean'],
        ];
    }

    /** Shows examples of a valid language code when the format is wrong. */
    public function messages(): array
    {
        return ['code.regex' => __('Use a language code such as en, bn or pt_BR.')];
    }
}
