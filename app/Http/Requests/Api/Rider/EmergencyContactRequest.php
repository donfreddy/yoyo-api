<?php

namespace App\Http\Requests\Api\Rider;

use App\Http\Requests\Api\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmergencyContactRequest extends FormRequest
{
    use NormalizesPhone;

    /** Normalises the contact's country code and phone number before validation. */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneInput();
    }

    /** Rider's emergency contact: name, relationship, a phone not already among their contacts and the trip auto-share switch. */
    public function rules(): array
    {
        $rules = $this->phoneRules();
        $rules['phone'][] = Rule::unique('emergency_contacts')
            ->where('user_id', $this->user()->id)
            ->where('country_code', $this->input('country_code'))
            ->ignore($this->route('emergency_contact')?->id);

        return $rules + [
            'name' => ['required', 'string', 'max:100'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'auto_share_trips' => ['sometimes', 'boolean'],
        ];
    }

    /** Explains that the number is already one of the rider's emergency contacts. */
    public function messages(): array
    {
        return ['phone.unique' => __('This number is already one of your emergency contacts.')];
    }
}
