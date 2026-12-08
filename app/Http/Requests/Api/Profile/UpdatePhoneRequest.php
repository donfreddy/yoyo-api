<?php

namespace App\Http\Requests\Api\Profile;

use App\Http\Requests\Api\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add / change the account phone. Ownership is proven by a server OTP
 * (/auth/otp/send, purpose=change_phone) or a Firebase Phone Auth ID token.
 */
class UpdatePhoneRequest extends FormRequest
{
    use NormalizesPhone;

    /** Normalises the new country code and phone number before validation. */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneInput();
    }

    /** Signed-in user's new phone number, proven by either a texted 4 to 8 digit code or a Firebase ID token. */
    public function rules(): array
    {
        return $this->phoneRules() + [
            'code' => ['required_without:firebase_id_token', 'nullable', 'string', 'regex:/^\d{4,8}$/'],
            'firebase_id_token' => ['required_without:code', 'nullable', 'string', 'max:4096'],
        ];
    }
}
