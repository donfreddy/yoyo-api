<?php

namespace App\Http\Requests\Api\Concerns;

use Illuminate\Validation\Rule;

/** Optional device metadata sent with every login request. */
trait HasDeviceInfo
{
    /** Optional FCM token, device type (android or ios), device name and app version. */
    protected function deviceRules(): array
    {
        return [
            'fcm_token' => ['nullable', 'string', 'max:255'],
            'device_type' => ['nullable', Rule::in(['android', 'ios'])],
            'device_name' => ['nullable', 'string', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array{fcm_token: ?string, device_type: ?string, device_name: ?string, app_version: ?string} */
    public function deviceInfo(): array
    {
        return $this->only(['fcm_token', 'device_type', 'device_name', 'app_version']) + [
            'fcm_token' => null, 'device_type' => null, 'device_name' => null, 'app_version' => null,
        ];
    }
}
