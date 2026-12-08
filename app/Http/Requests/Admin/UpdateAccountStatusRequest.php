<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountStatusRequest extends FormRequest
{
    /** Admin status change for a rider or driver: the new status, plus a reason (shown to the user) for any status but active. */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(UserStatus::class)],
            // A reason is mandatory when blocking someone – it is shown to the user.
            'reason' => ['nullable', 'required_unless:status,active', 'string', 'max:500'],
        ];
    }
}
