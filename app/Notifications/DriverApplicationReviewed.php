<?php

namespace App\Notifications;

use App\Models\Driver;

/** Driver application approved or rejected by an admin. */
class DriverApplicationReviewed extends AppNotification
{
    /** The reviewed driver, whether an admin approved the application, and the reason when it was rejected. */
    public function __construct(private readonly Driver $driver, private readonly bool $approved, private readonly ?string $reason = null) {}

    /** "driver.approved" or "driver.rejected", following the admin's decision. */
    protected function type(): string
    {
        return $this->approved ? 'driver.approved' : 'driver.rejected';
    }

    /** "You are approved!", or "Application needs attention" for a rejection. */
    protected function title(object $notifiable): string
    {
        return $this->approved ? __('You are approved!') : __('Application needs attention');
    }

    /** Tells an approved driver they can go online now, or gives the admin's rejection reason. */
    protected function body(object $notifiable): string
    {
        return $this->approved
            ? __('Welcome aboard. You can now go online and start accepting rides.')
            : __('Your application was not approved: :reason', ['reason' => $this->reason]);
    }

    /** The driver id and the rejection reason (null when approved, and then left out of the push). */
    protected function payload(): array
    {
        return ['driver_id' => $this->driver->id, 'reason' => $this->reason];
    }

    /** The decision is emailed too, when the driver has an email address and kept emails on. */
    protected function mailable(): bool
    {
        return true;
    }
}
