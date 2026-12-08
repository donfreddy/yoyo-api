<?php

namespace App\Notifications;

use App\Models\Vehicle;

class VehicleReviewed extends AppNotification
{
    /** A vehicle an admin just approved or rejected; its driver is notified. */
    public function __construct(private readonly Vehicle $vehicle) {}

    /** Whether the admin approved the vehicle; otherwise the message reports a rejection. */
    private function approved(): bool
    {
        return $this->vehicle->isApproved();
    }

    /** "vehicle.approved" or "vehicle.rejected", following the admin's decision. */
    protected function type(): string
    {
        return $this->approved() ? 'vehicle.approved' : 'vehicle.rejected';
    }

    /** "Vehicle approved" or "Vehicle rejected"; the body names the vehicle. */
    protected function title(object $notifiable): string
    {
        return $this->approved() ? __('Vehicle approved') : __('Vehicle rejected');
    }

    /** The vehicle and its plate, plus the admin's reason when it was rejected. */
    protected function body(object $notifiable): string
    {
        return $this->approved()
            ? __(':vehicle (:plate) is approved.', ['vehicle' => $this->vehicle->display_name, 'plate' => $this->vehicle->plate_number])
            : __(':vehicle (:plate) was rejected: :reason', ['vehicle' => $this->vehicle->display_name, 'plate' => $this->vehicle->plate_number, 'reason' => $this->vehicle->rejection_reason]);
    }

    /** The reviewed vehicle's id, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['vehicle_id' => $this->vehicle->id];
    }
}
