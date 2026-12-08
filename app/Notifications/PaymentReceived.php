<?php

namespace App\Notifications;

use App\Enums\PaymentPurpose;
use App\Models\Payment;

class PaymentReceived extends AppNotification
{
    /** A payment that just settled (ride fare, wallet top-up or tip); the user who paid is notified. */
    public function __construct(private readonly Payment $payment) {}

    /** "payment.paid" for every purpose: ride fare, wallet top-up and tip. */
    protected function type(): string
    {
        return 'payment.paid';
    }

    /** "Wallet topped up" for a top-up, "Payment received" for a ride fare or a tip. */
    protected function title(object $notifiable): string
    {
        return $this->payment->purpose === PaymentPurpose::WalletTopup ? __('Wallet topped up') : __('Payment received');
    }

    /** The amount and what it paid for: added to the wallet, a tip passed on to the driver, or the ride's booking number. */
    protected function body(object $notifiable): string
    {
        return match ($this->payment->purpose) {
            PaymentPurpose::WalletTopup => __(':amount was added to your wallet.', ['amount' => money($this->payment->amount)]),
            PaymentPurpose::Tip => __('Thanks! Your tip of :amount was sent to your driver.', ['amount' => money($this->payment->amount)]),
            PaymentPurpose::Ride => __('We received :amount for ride :number.', ['amount' => money($this->payment->amount), 'number' => $this->payment->ride?->booking_number]),
        };
    }

    /** The "payments" preference switches the push off; the inbox entry and the email still go out. */
    protected function preference(): ?string
    {
        return 'payments';
    }

    /** The payment uuid and, for a ride fare or tip, the ride uuid (a tap in the rider app then opens that ride's receipt). */
    protected function payload(): array
    {
        return ['payment_uuid' => $this->payment->uuid, 'ride_uuid' => $this->payment->ride?->uuid];
    }

    /** Emailed as a receipt too, when the user has an email address and kept emails on. */
    protected function mailable(): bool
    {
        return true;
    }
}
