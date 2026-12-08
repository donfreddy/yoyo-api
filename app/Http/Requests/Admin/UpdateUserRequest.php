<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Api\Concerns\NormalizesPhone;
use App\Models\Driver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin edit of a rider or driver's personal details. */
class UpdateUserRequest extends FormRequest
{
    use NormalizesPhone;

    /** Normalises the country code and phone number first, so the uniqueness check compares like with like. */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneInput();
    }

    /**
     * Name, email and phone (unique among accounts of the same app), gender, birth date, address and language.
     * Drivers also need a city and may get a new or removed photo; a city is refused for riders and photo fields ignored.
     */
    public function rules(): array
    {
        $route = $this->route('rider') ?? $this->route('driver');
        $user = $route instanceof Driver ? $route->user : $route;

        $uniquePerApp = fn (string $column) => Rule::unique('users', $column)
            ->where('user_type', $user->user_type)
            ->whereNull('deleted_at')
            ->ignore($user->id);

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:150', $uniquePerApp('email')],
            ...$this->phoneRules(),
            'phone' => [...$this->phoneRules()['phone'], Rule::unique('users', 'phone')->where('user_type', $user->user_type)->where('country_code', $this->input('country_code'))->whereNull('deleted_at')->ignore($user->id)],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'language' => ['required', Rule::exists('languages', 'code')],
            // Driver only
            'city_id' => [$route instanceof Driver ? 'required' : 'prohibited', 'nullable', Rule::exists('cities', 'id')],
            // The photo riders see: once a driver is verified, only an admin changes it.
            'avatar' => [Rule::excludeIf(! $route instanceof Driver), 'nullable', 'image', 'max:'.config('ridex.uploads.max_size_kb')],
            'remove_avatar' => [Rule::excludeIf(! $route instanceof Driver), 'nullable', 'boolean'],
        ];
    }
}
