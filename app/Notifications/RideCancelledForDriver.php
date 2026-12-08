<?php

namespace App\Notifications;

use App\Enums\CancelledBy;
use App\Models\Ride;
use App\Services\Notification\PushMessage;

/** Tells the assigned driver to stop heading to the pickup. */
class RideCancelledForDriver extends AppNotification
{
    /** The cancelled ride; its assigned driver is notified unless they cancelled it themselves. */
    public function __construct(private readonly Ride $ride) {}

    /** "ride.cancelled"; an open trip screen for this ride shows the cancellation itself instead of a second notice. */
    protected function type(): string
    {
        return 'ride.cancelled';
    }

    /** A fixed "Ride cancelled" title; the body says whether the rider cancelled. */
    protected function title(object $notifiable): string
    {
        return __('Ride cancelled');
    }

    /** Names the ride; when the rider cancelled, says so and whether the driver receives part of the cancellation fee. */
    protected function body(object $notifiable): string
    {
        $number = ['number' => $this->ride->booking_number];

        // Support (admin) or the system can cancel too; only a rider's cancellation pays the driver part of the fee.
        if ($this->ride->cancelled_by !== CancelledBy::Rider) {
            return __('Ride :number was cancelled.', $number);
        }

        return (float) $this->ride->cancellation_fee > 0
            ? __('The rider cancelled ride :number. You receive part of the cancellation fee.', $number)
            : __('The rider cancelled ride :number.', $number);
    }

    /** The ride uuid, which the driver app matches against the trip it has open. */
    protected function payload(): array
    {
        return ['ride_uuid' => $this->ride->uuid];
    }

    /** Push only: a cancelled pickup is a transient update that would only clutter the inbox. */
    protected function storeInInbox(): bool
    {
        return false;
    }

    /** The ride updates channel, so the notice pops up on screen and is queued ahead of bulk pushes. */
    protected function pushChannel(): string
    {
        return PushMessage::CHANNEL_RIDE_UPDATES;
    }

    /** Sent at high priority so the phone wakes at once and the driver stops heading to the pickup. */
    protected function urgent(): bool
    {
        return true;
    }
}
