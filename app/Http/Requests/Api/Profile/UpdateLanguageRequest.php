<?php

namespace App\Http\Requests\Api\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLanguageRequest extends FormRequest
{
    /** Signed-in rider or driver choosing the app language: the code of an active language. */
    public function rules(): array
    {
        return [
            'language' => ['required', 'string', Rule::exists('languages', 'code')->where('is_active', true)],
        ];
    }
}
