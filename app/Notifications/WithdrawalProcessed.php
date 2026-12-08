<?php

namespace App\Notifications;

use App\Enums\WithdrawalStatus;
use App\Models\Withdrawal;

class WithdrawalProcessed extends AppNotification
{
    /** A driver's payout request an admin just approved, marked paid or rejected; the driver is notified. */
    public function __construct(private readonly Withdrawal $withdrawal) {}

    /** "withdrawal.approved", "withdrawal.paid" or "withdrawal.rejected". */
    protected function type(): string
    {
        return 'withdrawal.'.$this->withdrawal->status->value;
    }

    /** "Withdrawal paid" or "Withdrawal rejected"; any other status reads "Withdrawal approved". */
    protected function title(object $notifiable): string
    {
        return match ($this->withdrawal->status) {
            WithdrawalStatus::Paid => __('Withdrawal paid'),
            WithdrawalStatus::Rejected => __('Withdrawal rejected'),
            default => __('Withdrawal approved'),
        };
    }

    /** Paid: sent to the driver's account. Rejected: returned to the wallet, with the admin's note. Approved: being processed. */
    protected function body(object $notifiable): string
    {
        $amount = money($this->withdrawal->amount);

        return match ($this->withdrawal->status) {
            WithdrawalStatus::Paid => __(':amount has been sent to your account.', ['amount' => $amount]),
            WithdrawalStatus::Rejected => __(':amount was returned to your wallet. Reason: :reason', ['amount' => $amount, 'reason' => $this->withdrawal->admin_note]),
            default => __('Your withdrawal of :amount is being processed.', ['amount' => $amount]),
        };
    }

    /** The withdrawal id, kept with the inbox entry and sent as push data. */
    protected function payload(): array
    {
        return ['withdrawal_id' => $this->withdrawal->id];
    }

    /** Payout decisions are emailed too, when the driver has an email address and kept emails on. */
    protected function mailable(): bool
    {
        return true;
    }
}
