<?php

namespace App\Notifications;

use App\Enums\PaymentMethod;
use App\Enums\RideStatus;
use App\Models\Ride;
use App\Services\Notification\PushMessage;

/** Keeps the rider informed while the app is in the background. */
class RideStatusUpdate extends AppNotification
{
    private const INBOX_STATUSES = [RideStatus::Completed, RideStatus::Cancelled, RideStatus::NoDriverFound];

    // Searching: the driver cancelled before pickup and another one is being found.
    private const URGENT_STATUSES = [RideStatus::Accepted, RideStatus::Arrived, RideStatus::Searching];

    /** The ride whose status just changed; its rider is notified. */
    public function __construct(private readonly Ride $ride) {}

    /** "ride.<status>", e.g. "ride.arrived"; "ride.searching" means the driver cancelled and another one is being found. */
    protected function type(): string
    {
        return 'ride.'.$this->ride->status->value;
    }

    /** One title per status, e.g. "Your driver has arrived"; Searching reads "Your driver cancelled". */
    protected function title(object $notifiable): string
    {
        return match ($this->ride->status) {
            RideStatus::Accepted => __('Your driver is on the way'),
            RideStatus::Arrived => __('Your driver has arrived'),
            RideStatus::Started => __('Trip started'),
            RideStatus::Completed => __('Trip completed'),
            RideStatus::NoDriverFound => __('No drivers available'),
            RideStatus::Searching => __('Your driver cancelled'),
            default => __('Ride cancelled'),
        };
    }

    /**
     * Status details: the driver, vehicle and plate on acceptance; on completion, the cash to pay or the fare charged.
     * A cancellation names the ride and any cancellation fee.
     */
    protected function body(object $notifiable): string
    {
        $ride = $this->ride;
        $driver = $ride->driver?->user?->name;

        return match ($ride->status) {
            RideStatus::Accepted => __(':driver is coming in a :vehicle (:plate).', ['driver' => $driver, 'vehicle' => $ride->vehicle?->display_name, 'plate' => $ride->vehicle?->plate_number]),
            RideStatus::Arrived => __(':driver is waiting at the pickup point.', ['driver' => $driver]),
            RideStatus::Started => __('Enjoy your ride! You can share your trip from the app.'),
            RideStatus::Completed => $ride->payment_method === PaymentMethod::Cash
                ? __('Please pay :amount in cash to your driver.', ['amount' => money($ride->total_fare)])
                : __('Your fare was :amount. Thanks for riding with us!', ['amount' => money($ride->total_fare)]),
            RideStatus::NoDriverFound => __('Sorry, no driver accepted your ride. Please try again.'),
            RideStatus::Searching => __('We are finding you another driver.'),
            default => (float) $ride->cancellation_fee > 0
                ? __('Ride :number was cancelled. A cancellation fee of :fee applies.', ['number' => $ride->booking_number, 'fee' => money($ride->cancellation_fee)])
                : __('Ride :number was cancelled.', ['number' => $ride->booking_number]),
        };
    }

    /** The ride uuid, so a tap in the rider app opens that ride's screen. */
    protected function payload(): array
    {
        return ['ride_uuid' => $this->ride->uuid];
    }

    /** The "ride_updates" preference switches these pushes off; finished rides still reach the inbox. */
    protected function preference(): ?string
    {
        return 'ride_updates';
    }

    /** Only completed, cancelled and "no driver found" rides are kept in the inbox; updates during the ride are push only. */
    protected function storeInInbox(): bool
    {
        return in_array($this->ride->status, self::INBOX_STATUSES, true);
    }

    /** The ride updates channel, so the update pops up on screen and is queued ahead of bulk pushes. */
    protected function pushChannel(): string
    {
        return PushMessage::CHANNEL_RIDE_UPDATES;
    }

    /** High priority when the driver accepts, arrives or cancels (Searching), so the rider sees it at once. */
    protected function urgent(): bool
    {
        return in_array($this->ride->status, self::URGENT_STATUSES, true);
    }

    /** The receipt of a finished trip. */
    protected function mailable(): bool
    {
        return $this->ride->status === RideStatus::Completed;
    }
}
