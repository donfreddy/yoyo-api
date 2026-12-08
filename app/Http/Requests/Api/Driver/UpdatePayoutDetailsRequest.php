<?php

namespace App\Http\Requests\Api\Driver;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Where withdrawals are paid to. Stored encrypted on the driver and snapshotted on each withdrawal. */
class UpdatePayoutDetailsRequest extends FormRequest
{
    public const METHODS = ['bank_transfer', 'mobile_money', 'paypal'];

    /** Approved driver payout account: method, account name and what that method needs (bank, account number, provider or PayPal email). */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::in(self::METHODS)],
            'account_name' => ['required', 'string', 'max:100'],
            'bank_name' => ['required_if:method,bank_transfer', 'nullable', 'string', 'max:100'],
            'account_number' => ['required_if:method,bank_transfer,mobile_money', 'nullable', 'string', 'max:40'],
            'routing_code' => ['nullable', 'string', 'max:40'],             // IFSC / SWIFT / sort code / branch
            'provider' => ['required_if:method,mobile_money', 'nullable', 'string', 'max:50'],
            'paypal_email' => ['required_if:method,paypal', 'nullable', 'email', 'max:150'],
        ];
    }

    /** Plain wording instead of "required when method is bank_transfer". */
    public function messages(): array
    {
        return [
            'bank_name.required_if' => __('Enter the bank name.'),
            'account_number.required_if' => __('Enter the account number.'),
            'provider.required_if' => __('Enter the mobile money provider.'),
            'paypal_email.required_if' => __('Enter your PayPal email.'),
        ];
    }

    /** The validated payout details with blank fields left out. */
    public function details(): array
    {
        return array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');
    }
}
