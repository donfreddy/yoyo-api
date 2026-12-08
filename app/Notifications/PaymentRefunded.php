<?php

namespace App\Notifications;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Models\Payment;

/** A refund from Admin → Payments: how much, for what, and where the money went. */
class PaymentRefunded extends AppNotification
{
    /** The refunded payment and the amount refunded this time (a refund can be partial). */
    public function __construct(private readonly Payment $payment, private readonly float $amount) {}

    /** "payment.refunded", for full and partial refunds alike. */
    protected function type(): string
    {
        return 'payment.refunded';
    }

    /** A fixed "Refund issued" title; the body says how much and where it went. */
    protected function title(object $notifiable): string
    {
        return __('Refund issued');
    }

    /** What was refunded and where it went: the wallet, or back through the payment gateway (which can take a few days). */
    protected function body(object $notifiable): string
    {
        $amount = money($this->amount);
        $what = match ($this->payment->purpose) {
            PaymentPurpose::Ride => __(':amount for ride :number was refunded.', ['amount' => $amount, 'number' => $this->payment->ride?->booking_number]),
            PaymentPurpose::WalletTopup => __(':amount of your wallet top-up was refunded.', ['amount' => $amount]),
            PaymentPurpose::Tip => __(':amount of your tip was refunded.', ['amount' => $amount]),
        };

        // Same rule as PaymentService::refund: card and online payments go back to the gateway, the rest to the wallet.
        $toWallet = $this->payment->gateway === null || $this->payment->method === PaymentMethod::Wallet;

        return $what.' '.($toWallet ? __('It was added to your wallet.') : __('It goes back to where you paid and can take a few days to show.'));
    }

    /** The "payments" preference switches the push off; the inbox entry and the email still go out. */
    protected function preference(): ?string
    {
        return 'payments';
    }

    /** The payment uuid and, when the payment belongs to a ride, the ride uuid. */
    protected function payload(): array
    {
        return ['payment_uuid' => $this->payment->uuid, 'ride_uuid' => $this->payment->ride?->uuid];
    }

    /** Refunds are emailed too, when the user has an email address and kept emails on. */
    protected function mailable(): bool
    {
        return true;
    }
}
