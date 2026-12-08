<?php

namespace App\Notifications;

use App\Enums\UserStatus;

class AccountStatusChanged extends AppNotification
{
    /** The status an admin just set on a rider or driver account, and the optional reason shown to them. */
    public function __construct(private readonly UserStatus $status, private readonly ?string $reason = null) {}

    /** "account.<status>", e.g. "account.suspended", or "account.active" after a reactivation. */
    protected function type(): string
    {
        return 'account.'.$this->status->value;
    }

    /** "Account reactivated" when the account is active again, otherwise the new status, e.g. "Account suspended". */
    protected function title(object $notifiable): string
    {
        return $this->status === UserStatus::Active ? __('Account reactivated') : __('Account :status', ['status' => strtolower(__($this->status->label()))]);
    }

    /** Confirms the reactivation, or gives the admin's reason (or asks the user to contact support when there is none). */
    protected function body(object $notifiable): string
    {
        return $this->status === UserStatus::Active
            ? __('Your account is active again.')
            : ($this->reason ? __('Reason: :reason', ['reason' => $this->reason]) : __('Please contact support for details.'));
    }

    /** The new status and the reason, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['status' => $this->status->value, 'reason' => $this->reason];
    }

    /** The status change is emailed too, when the user has an email address and kept emails on. */
    protected function mailable(): bool
    {
        return true;
    }
}
