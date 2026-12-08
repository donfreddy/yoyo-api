<?php

namespace App\Http\Requests\Api\Auth;

use App\Http\Requests\Api\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendOtpRequest extends FormRequest
{
    use NormalizesPhone;

    /** Normalises the country code and phone number (digits only, no leading zero) before validation. */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneInput();
    }

    /** SMS code request from either app, no login needed: country code, phone and an optional purpose (login or change_phone). */
    public function rules(): array
    {
        return $this->phoneRules() + [
            'purpose' => ['nullable', Rule::in(['login', 'change_phone'])],
        ];
    }
}
