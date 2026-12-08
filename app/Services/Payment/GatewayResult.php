<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;

/** A provider's answer, normalised to paid / failed / pending. */
final class GatewayResult
{
    /** Built only through paid(), failed() and pending(); raw holds the provider's reply as received. */
    private function __construct(
        public readonly PaymentStatus $status,
        public readonly ?string $transactionId = null,
        public readonly ?string $failureReason = null,
        public readonly array $raw = [],
    ) {}

    /** @param  string|null  $transactionId  the charge / capture id, used later for refunds */
    public static function paid(?string $transactionId, array $raw = []): self
    {
        return new self(PaymentStatus::Paid, $transactionId, raw: $raw);
    }

    /** A declined, cancelled or expired payment or refund, with a reason the payer and the admin can read. */
    public static function failed(string $reason, array $raw = []): self
    {
        return new self(PaymentStatus::Failed, failureReason: $reason, raw: $raw);
    }

    /** No final answer yet (page still open or provider still processing); the payment stays open for the next check. */
    public static function pending(array $raw = []): self
    {
        return new self(PaymentStatus::Pending, raw: $raw);
    }

    /** Whether the provider confirmed the charge (or refund) went through. */
    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid;
    }
}
