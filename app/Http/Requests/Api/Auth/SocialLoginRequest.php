<?php

namespace App\Http\Requests\Api\Auth;

use App\Http\Requests\Api\Concerns\HasDeviceInfo;
use App\Http\Requests\Api\Concerns\HasSignupFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SocialLoginRequest extends FormRequest
{
    use HasDeviceInfo, HasSignupFields;

    /** Google or Apple sign-in from either app: provider, ID token, app type, optional referral code, device details and name. */
    public function rules(): array
    {
        return $this->signupRules() + $this->deviceRules() + [
            'provider' => ['required', Rule::in(['google', 'apple'])],
            'id_token' => ['required', 'string', 'max:4096'],
            // Apple returns the user's name to the app only on the first sign-in.
            'name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
