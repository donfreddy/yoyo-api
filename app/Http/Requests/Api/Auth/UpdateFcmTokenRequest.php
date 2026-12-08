<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFcmTokenRequest extends FormRequest
{
    /** Push token update from a signed-in user: the FCM token, plus the device type (android or ios) and app version when sent. */
    public function rules(): array
    {
        return [
            'fcm_token' => ['required', 'string', 'max:255'],
            'device_type' => ['nullable', Rule::in(['android', 'ios'])],
            'app_version' => ['nullable', 'string', 'max:20'],
        ];
    }
}
