<?php

namespace App\Http\Requests\Api\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationPreferencesRequest extends FormRequest
{
    /** Channels a user can switch off. Safety & transactional alerts are always sent. */
    public const KEYS = ['ride_updates', 'chat', 'payments', 'promotions', 'news', 'sms', 'email'];

    /** Signed-in user's notification switches: a preferences object with true or false for any of KEYS. */
    public function rules(): array
    {
        $rules = ['preferences' => ['required', 'array']];
        foreach (self::KEYS as $key) {
            $rules["preferences.{$key}"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /** Only known keys, cast to booleans. */
    public function preferences(): array
    {
        return collect($this->validated('preferences'))
            ->only(self::KEYS)
            ->map(fn ($value) => (bool) $value)
            ->all();
    }
}
