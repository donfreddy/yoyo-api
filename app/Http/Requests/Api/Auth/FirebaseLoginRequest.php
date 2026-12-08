<?php

namespace App\Http\Requests\Api\Auth;

use App\Http\Requests\Api\Concerns\HasDeviceInfo;
use App\Http\Requests\Api\Concerns\HasSignupFields;
use App\Http\Requests\Api\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Firebase ID token plus the number split into country_code / phone; the server
 * confirms it matches the token's verified phone_number claim.
 */
class FirebaseLoginRequest extends FormRequest
{
    use HasDeviceInfo, HasSignupFields, NormalizesPhone;

    /** Normalises the country code and phone number so they can be compared with the number Firebase verified. */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneInput();
    }

    /** Firebase phone sign-in from either app: country code, phone, app type, optional referral code, device details and the ID token. */
    public function rules(): array
    {
        return $this->phoneRules() + $this->signupRules() + $this->deviceRules() + [
            'id_token' => ['required', 'string', 'max:4096'],
        ];
    }
}
