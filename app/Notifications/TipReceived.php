<?php

namespace App\Notifications;

use App\Models\Payment;

class TipReceived extends AppNotification
{
    /** A rider's tip payment that just settled; the ride's driver is notified. */
    public function __construct(private readonly Payment $payment) {}

    /** "tip.received" for the driver; the rider who tipped gets "payment.paid" for the same payment. */
    protected function type(): string
    {
        return 'tip.received';
    }

    /** A fixed "You received a tip" title; the body carries the amount and the ride. */
    protected function title(object $notifiable): string
    {
        return __('You received a tip');
    }

    /** The tip amount and the ride's booking number, and that the tip was added to the driver's wallet. */
    protected function body(object $notifiable): string
    {
        return __(':amount tip for ride :number was added to your wallet.', ['amount' => money($this->payment->amount), 'number' => $this->payment->ride?->booking_number]);
    }

    /** The "payments" preference switches the push off; the inbox entry is still stored. */
    protected function preference(): ?string
    {
        return 'payments';
    }

    /** The uuid of the ride the tip was for. */
    protected function payload(): array
    {
        return ['ride_uuid' => $this->payment->ride?->uuid];
    }
}
