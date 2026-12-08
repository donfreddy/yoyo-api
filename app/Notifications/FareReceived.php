<?php

namespace App\Notifications;

use App\Models\Ride;

/** To the driver: a card / online fare was paid after the trip, so their earning is now in the wallet. */
class FareReceived extends AppNotification
{
    /** The ride whose fare was paid after the trip (online or from the wallet); its driver is notified on RidePaid. */
    public function __construct(private readonly Ride $ride) {}

    /** "ride.paid", which the driver app treats as money added to the wallet rather than a trip update. */
    protected function type(): string
    {
        return 'ride.paid';
    }

    /** A fixed "Fare received" title; the body carries the ride and the amount. */
    protected function title(object $notifiable): string
    {
        return __('Fare received');
    }

    /** The ride's booking number and the driver's earning that was added to their wallet. */
    protected function body(object $notifiable): string
    {
        return __('Ride :number was paid. Your earning of :amount was added to your wallet.', ['number' => $this->ride->booking_number, 'amount' => money($this->ride->driver_earning)]);
    }

    /** The "payments" preference switches the push off; the inbox entry is still stored. */
    protected function preference(): ?string
    {
        return 'payments';
    }

    /** The paid ride's uuid, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['ride_uuid' => $this->ride->uuid];
    }
}
