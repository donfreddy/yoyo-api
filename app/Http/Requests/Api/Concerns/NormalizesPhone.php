<?php

namespace App\Http\Requests\Api\Concerns;

/**
 * Normalises phone input ("+880", "017 1234-5678" → "+880", "1712345678");
 * the normalised pair is the account key everywhere.
 */
trait NormalizesPhone
{
    /** Keeps only digits and drops leading zeros in whichever of the two was sent; the country code gets a leading "+". */
    protected function normalizePhoneInput(): void
    {
        if ($this->has('country_code')) {
            $this->merge(['country_code' => '+'.ltrim(preg_replace('/\D/', '', (string) $this->input('country_code')), '0')]);
        }
        if ($this->has('phone')) {
            $this->merge(['phone' => ltrim(preg_replace('/\D/', '', (string) $this->input('phone')), '0')]);
        }
    }

    /** Both required: a country code of "+" and 1 to 4 digits, and a phone number of 5 to 14 digits. */
    protected function phoneRules(): array
    {
        return [
            'country_code' => ['required', 'string', 'regex:/^\+\d{1,4}$/'],
            'phone' => ['required', 'string', 'regex:/^\d{5,14}$/'],
        ];
    }
}
