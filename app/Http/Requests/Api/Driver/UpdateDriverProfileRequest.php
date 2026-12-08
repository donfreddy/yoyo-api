<?php

namespace App\Http\Requests\Api\Driver;

use App\Http\Requests\Api\Concerns\LocksVerifiedIdentity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Onboarding step 1 – personal details (multipart, optional avatar and address). */
class UpdateDriverProfileRequest extends FormRequest
{
    use LocksVerifiedIdentity;

    /**
     * Driver onboarding details: name, email unique among drivers, an active city, gender, birth date (minimum age), address, photo.
     * Name, birth date and photo are refused once the identity is locked (application under review or approved).
     */
    public function rules(): array
    {
        $user = $this->user();
        $locked = $this->lockedIdentity();

        return [
            'name' => [...$locked, 'required', 'string', 'min:2', 'max:100'],
            'email' => [
                'nullable', 'email:rfc', 'max:150',
                Rule::unique('users', 'email')->where('user_type', $user->user_type)->ignore($user->id)->whereNull('deleted_at'),
            ],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => [...$locked, 'required', 'date', 'before_or_equal:-'.config('ridex.auth.min_driver_age').' years'],
            'address' => ['nullable', 'string', 'max:255'],
            'avatar' => [...$locked, 'sometimes', 'image', 'max:'.config('ridex.uploads.max_size_kb')],
        ];
    }

    /** States the minimum driver age, and asks drivers to contact support to change locked identity fields. */
    public function messages(): array
    {
        return ['date_of_birth.before_or_equal' => __('Drivers must be at least :age years old.', ['age' => config('ridex.auth.min_driver_age')]), ...$this->lockedIdentityMessages()];
    }
}
