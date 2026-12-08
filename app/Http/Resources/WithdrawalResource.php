<?php

namespace App\Http\Resources;

use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Withdrawal */
class WithdrawalResource extends JsonResource
{
    /** A driver's withdrawal: amount, currency, method, payout account with a masked number, status, reference, admin note and dates. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'method' => $this->method,
            'account' => self::maskedAccount($this->account_details),
            'status' => $this->status->value,
            'transaction_reference' => $this->transaction_reference,
            'admin_note' => $this->admin_note,
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** Payout details with the account number reduced to its last digits. */
    public static function maskedAccount(?array $details): ?array
    {
        if (! $details) {
            return null;
        }

        if (! empty($details['account_number'])) {
            $details['account_number'] = '•••• '.substr($details['account_number'], -4);
        }

        return $details;
    }
}
