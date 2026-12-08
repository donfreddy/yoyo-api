<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /** Purpose, method, gateway, amount, refunds, status and failure reason; the checkout and return links only while it is still open. */
    public function toArray(Request $request): array
    {
        $open = in_array($this->status, [PaymentStatus::Pending, PaymentStatus::Processing], true);

        return [
            'uuid' => $this->uuid,
            'purpose' => $this->purpose->value,
            'method' => $this->method->value,
            'gateway' => $this->gateway,
            'amount' => (float) $this->amount,
            'refunded_amount' => (float) $this->refunded_amount,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'failure_reason' => $this->failure_reason,
            // Re-open the hosted page if the rider closed it before paying.
            'checkout_url' => $open ? ($this->gateway_response['checkout_url'] ?? null) : null,
            // The app closes its web view when it navigates here.
            'return_url' => $open ? route('payments.return', $this->uuid) : null,
            'ride_uuid' => $this->whenLoaded('ride', fn () => $this->ride?->uuid),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
