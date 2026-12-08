<?php

namespace App\Http\Requests\Api\Profile;

use App\Http\Requests\Api\Concerns\LocksVerifiedIdentity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Sent as multipart/form-data (POST) so an avatar image can be included. */
class UpdateProfileRequest extends FormRequest
{
    use LocksVerifiedIdentity;

    /**
     * Signed-in user's profile edit, only the fields sent: name, email unique within the app, gender, birth date, address, photo.
     * The birth date must meet the minimum rider age; a locked driver identity refuses name, birth date and photo.
     */
    public function rules(): array
    {
        $user = $this->user();
        $locked = $this->lockedIdentity();

        return [
            'name' => [...$locked, 'sometimes', 'required', 'string', 'min:2', 'max:100'],
            'email' => [
                'sometimes', 'nullable', 'email:rfc', 'max:150',
                Rule::unique('users', 'email')->where('user_type', $user->user_type)->ignore($user->id)->whereNull('deleted_at'),
            ],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => [...$locked, 'sometimes', 'nullable', 'date', 'before:-'.config('ridex.auth.min_rider_age').' years'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'avatar' => [...$locked, 'sometimes', 'image', 'max:'.config('ridex.uploads.max_size_kb')],
        ];
    }

    /** The "contact support" message for identity fields sent while they are locked. */
    public function messages(): array
    {
        return $this->lockedIdentityMessages();
    }
}
