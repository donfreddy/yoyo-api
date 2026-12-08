<?php

namespace App\Services\Support;

use App\Enums\LostItemStatus;
use App\Enums\RideStatus;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\LostItem;
use App\Models\Ride;
use App\Models\User;
use App\Notifications\LostItemReported;
use App\Notifications\LostItemUpdated;

/**
 * Lost & Found: the rider reports an item after a completed trip (within `lost_items.report_window_days`),
 * the driver answers found / not found / returned, and support can follow up or close the case.
 */
class LostItemService
{
    /** @param  array{item_name: string, description?: ?string, contact_phone?: ?string}  $data */
    public function report(Ride $ride, User $rider, array $data): LostItem
    {
        if ($ride->status !== RideStatus::Completed || ! $ride->driver_id) {
            throw new ApiException(__('You can report a lost item once the trip is completed.'), 409, 'ride_not_completed');
        }

        $windowDays = (int) setting('lost_items.report_window_days');
        if ($ride->completed_at?->lt(now()->subDays($windowDays))) {
            throw new ApiException(__('Lost items can be reported up to :days days after the trip. Please contact support.', ['days' => $windowDays]), 422, 'report_window_closed');
        }

        $item = LostItem::create([
            'ride_id' => $ride->id,
            'rider_id' => $rider->id,
            'driver_id' => $ride->driver_id,
            'item_name' => $data['item_name'],
            'description' => $data['description'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? $rider->full_phone,
            'status' => LostItemStatus::Reported,
        ]);

        $ride->loadMissing('driver.user')->driver?->user?->notify(new LostItemReported($item->setRelation('ride', $ride)));

        return $item;
    }

    /** Saves the driver's answer and tells the rider if the status changed; 422 for a status drivers can't set, 409 once closed. */
    public function answerByDriver(LostItem $item, LostItemStatus $status, ?string $response): LostItem
    {
        if (! in_array($status, LostItemStatus::driverUpdates(), true)) {
            throw new ApiException(__('Choose found, returned or not found.'), 422, 'invalid_status');
        }
        if ($item->status === LostItemStatus::Closed) {
            throw new ApiException(__('This report is closed.'), 409, 'lost_item_closed');
        }

        return $this->apply($item, $status, ['driver_response' => $response]);
    }

    /** Support sets any status (closed cases too) with notes; the change is logged and the rider told if the status moved. */
    public function updateByAdmin(LostItem $item, Admin $admin, LostItemStatus $status, ?string $notes): LostItem
    {
        $item = $this->apply($item, $status, ['admin_notes' => $notes]);
        ActivityLog::record('lost_item_updated', "Set lost item #{$item->id} to {$status->value}", $item, ['notes' => $notes], $admin);

        return $item;
    }

    /** Saves the change and tells the rider when the status moved. */
    private function apply(LostItem $item, LostItemStatus $status, array $attributes): LostItem
    {
        $changed = $item->status !== $status;
        $item->update($attributes + [
            'status' => $status,
            'resolved_at' => in_array($status, LostItemStatus::open(), true) ? null : ($item->resolved_at ?? now()),
        ]);

        if ($changed) {
            $item->rider?->notify(new LostItemUpdated($item));
        }

        return $item;
    }
}
