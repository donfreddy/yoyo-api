<?php

namespace App\Notifications;

use App\Enums\LostItemStatus;
use App\Models\LostItem;

/** To the rider: the driver or support answered a lost item report. */
class LostItemUpdated extends AppNotification
{
    /** A lost item report whose status the driver or support just changed; its rider is notified. */
    public function __construct(private readonly LostItem $item) {}

    /** "lost_item.<status>", e.g. "lost_item.found" or "lost_item.closed". */
    protected function type(): string
    {
        return 'lost_item.'.$this->item->status->value;
    }

    /** "Your <item> was found", "returned" or "not found"; any other status reads "Update on your <item>". */
    protected function title(object $notifiable): string
    {
        return match ($this->item->status) {
            LostItemStatus::Found => __('Your :item was found', ['item' => $this->item->item_name]),
            LostItemStatus::Returned => __('Your :item was returned', ['item' => $this->item->item_name]),
            LostItemStatus::NotFound => __('Your :item was not found', ['item' => $this->item->item_name]),
            default => __('Update on your :item', ['item' => $this->item->item_name]),
        };
    }

    /** The driver's response when there is one, otherwise a pointer to the app for the details. */
    protected function body(object $notifiable): string
    {
        return $this->item->driver_response ?: __('Open the app to see the details.');
    }

    /** The updated report's id, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['lost_item_id' => $this->item->id];
    }
}
