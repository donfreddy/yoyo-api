<?php

namespace App\Notifications;

use App\Models\LostItem;

/** To the driver: a rider left something in the car. */
class LostItemReported extends AppNotification
{
    /** A rider's new lost item report, with its ride loaded; the ride's driver is notified. */
    public function __construct(private readonly LostItem $item) {}

    /** "lost_item.reported": a new report waiting for the driver's answer. */
    protected function type(): string
    {
        return 'lost_item.reported';
    }

    /** A fixed "A rider lost an item" title, without the rider's details. */
    protected function title(object $notifiable): string
    {
        return __('A rider lost an item');
    }

    /** The item and the ride's booking number, asking the driver to check the car and answer in the app. */
    protected function body(object $notifiable): string
    {
        return __(':item from ride :number. Please check your car and answer in the app.', ['item' => $this->item->item_name, 'number' => $this->item->ride?->booking_number]);
    }

    /** The new report's id, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['lost_item_id' => $this->item->id];
    }
}
