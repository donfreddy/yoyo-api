<?php

namespace App\Http\Requests\Api\Concerns;

use App\Enums\UserType;
use Illuminate\Validation\Rule;

/** Which app is logging in + optional referral code (only used on sign-up). */
trait HasSignupFields
{
    /** The app signing in (rider or driver) and an optional referral code that must belong to an account of the same app. */
    protected function signupRules(): array
    {
        return [
            'user_type' => ['required', Rule::enum(UserType::class)],
            'referral_code' => [
                'nullable', 'string', 'max:20',
                Rule::exists('users', 'referral_code')->where('user_type', $this->input('user_type'))->whereNull('deleted_at'),
            ],
        ];
    }

    /** The app signing in, as a UserType. */
    public function userType(): UserType
    {
        return UserType::from($this->input('user_type'));
    }
}
