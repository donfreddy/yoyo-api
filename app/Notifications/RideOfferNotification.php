<?php

namespace App\Notifications;

use App\Models\RideRequest;
use App\Services\Notification\PushMessage;

/** Wakes the driver app for a new offer (the app shows the countdown screen). */
class RideOfferNotification extends AppNotification
{
    /** The offer made to one driver: the ride request with the distance to its pickup. */
    public function __construct(private readonly RideRequest $request) {}

    /** "ride.offer"; the driver app shows the offer on its countdown screen. */
    protected function type(): string
    {
        return 'ride.offer';
    }

    /** A fixed "New ride request" title; the body carries the distance and the earning. */
    protected function title(object $notifiable): string
    {
        return __('New ride request');
    }

    /** The distance to the pickup in kilometres (one decimal) and what the driver would earn, from the fare breakdown. */
    protected function body(object $notifiable): string
    {
        return __('Pickup :km km away · earn :amount', [
            'km' => number_format((float) $this->request->distance_km, 1),
            'amount' => money($this->request->ride->fare_breakdown['driver_earning'] ?? 0),
        ]);
    }

    /** Identifies the offer: the request id (as a string) and the ride uuid. */
    protected function payload(): array
    {
        return ['request_id' => (string) $this->request->id, 'ride_uuid' => $this->request->ride->uuid];
    }

    /** Push only: an offer expires after a short countdown, so it is never kept in the inbox. */
    protected function storeInInbox(): bool
    {
        return false;
    }

    /** The ride requests channel the driver app sets up for offers; it pops up on screen and is queued ahead of bulk pushes. */
    protected function pushChannel(): string
    {
        return PushMessage::CHANNEL_RIDE_REQUESTS;
    }

    /** Sent at high priority so a sleeping phone wakes before the offer expires. */
    protected function urgent(): bool
    {
        return true;
    }
}
