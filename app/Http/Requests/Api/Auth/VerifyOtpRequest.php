<?php

namespace App\Http\Requests\Api\Auth;

use App\Http\Requests\Api\Concerns\HasDeviceInfo;
use App\Http\Requests\Api\Concerns\HasSignupFields;
use App\Http\Requests\Api\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    use HasDeviceInfo, HasSignupFields, NormalizesPhone;

    /** Normalises the country code and phone number so they match the ones the code was sent to. */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneInput();
    }

    /** Code sign-in from either app: country code, phone, the 4 to 8 digit code, app type, optional referral code and device details. */
    public function rules(): array
    {
        return $this->phoneRules() + $this->signupRules() + $this->deviceRules() + [
            'code' => ['required', 'string', 'regex:/^\d{4,8}$/'],
        ];
    }
}
