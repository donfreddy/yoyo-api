<?php

namespace App\Http\Requests\Api;

use App\Enums\TicketCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupportTicketRequest extends FormRequest
{
    private const MAX_DISPUTED_AMOUNT = 1000000;

    /** Rider or driver support ticket: category, subject, description, the ride (required for a fare dispute) and a disputed amount. */
    public function rules(): array
    {
        $isFareDispute = $this->input('category') === TicketCategory::FareDispute->value;

        return [
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:'.(int) setting('support.message_max_length')],
            'ride_uuid' => [Rule::requiredIf($isFareDispute), 'nullable', 'uuid'],
            'disputed_amount' => ['nullable', 'numeric', 'gt:0', 'max:'.self::MAX_DISPUTED_AMOUNT],
        ];
    }

    /** Asks which trip is disputed when a fare dispute names no ride. */
    public function messages(): array
    {
        return ['ride_uuid.required' => __('Choose the trip you want to dispute.')];
    }
}
