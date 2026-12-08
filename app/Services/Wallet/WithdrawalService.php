<?php

namespace App\Services\Wallet;

use App\Enums\TransactionSource;
use App\Enums\WithdrawalStatus;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\User;
use App\Models\Withdrawal;
use App\Notifications\WithdrawalProcessed;
use Illuminate\Support\Facades\DB;

/**
 * Driver payouts. The amount is held (debited) when requested, so it cannot be spent twice while the
 * finance team reviews it; a rejection returns it to the wallet.
 */
class WithdrawalService
{
    private const OPEN_STATUSES = [WithdrawalStatus::Pending, WithdrawalStatus::Approved];

    /** Holds and returns payout amounts through the wallet ledger. */
    public function __construct(private readonly WalletService $wallet) {}

    /**
     * Debits the amount into a pending payout request for the finance team.
     * Refuses missing payout details, amounts below the minimum, a low balance and a second open request.
     */
    public function request(User $user, float $amount): Withdrawal
    {
        $details = $user->driver?->payout_details;
        if (empty($details)) {
            throw new ApiException(__('Add your payout details first.'), 422, 'payout_details_missing');
        }

        $minimum = (float) setting('wallet.min_withdrawal');
        if ($amount < $minimum) {
            throw new ApiException(__('The minimum withdrawal is :amount.', ['amount' => money($minimum)]), 422, 'below_minimum_withdrawal');
        }

        return DB::transaction(function () use ($user, $amount, $details) {
            if ($user->withdrawals()->whereIn('status', self::OPEN_STATUSES)->lockForUpdate()->exists()) {
                throw new ApiException(__('You already have a withdrawal in progress.'), 409, 'withdrawal_in_progress');
            }

            $withdrawal = $user->withdrawals()->create([
                'amount' => round($amount, 2),
                'currency' => setting('currency.code'),
                'method' => $details['method'] ?? 'bank_transfer',
                'account_details' => $details,
                'status' => WithdrawalStatus::Pending,
            ]);

            $this->wallet->debit($user, $amount, TransactionSource::Withdrawal, $withdrawal, __('Withdrawal request'));

            return $withdrawal;
        });
    }

    /** Approves a pending request and notifies the driver; 409 when it is no longer pending. */
    public function approve(Withdrawal $withdrawal, Admin $admin): Withdrawal
    {
        return $this->transition($withdrawal, [WithdrawalStatus::Pending], WithdrawalStatus::Approved, $admin);
    }

    /** Marks a pending or approved request paid with the transfer reference and notifies the driver; 409 when already closed. */
    public function markPaid(Withdrawal $withdrawal, Admin $admin, string $reference, ?string $note = null): Withdrawal
    {
        return $this->transition($withdrawal, self::OPEN_STATUSES, WithdrawalStatus::Paid, $admin, $note, $reference);
    }

    /** Rejects a pending or approved request, returns the held amount to the wallet and notifies the driver; 409 when already closed. */
    public function reject(Withdrawal $withdrawal, Admin $admin, string $note): Withdrawal
    {
        return $this->transition($withdrawal, self::OPEN_STATUSES, WithdrawalStatus::Rejected, $admin, $note);
    }

    /** @param  array<int, WithdrawalStatus>  $from */
    private function transition(Withdrawal $withdrawal, array $from, WithdrawalStatus $to, Admin $admin, ?string $note = null, ?string $reference = null): Withdrawal
    {
        $withdrawal = DB::transaction(function () use ($withdrawal, $from, $to, $admin, $note, $reference) {
            $withdrawal = Withdrawal::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if (! in_array($withdrawal->status, $from, true)) {
                throw new ApiException(__('This withdrawal is already :status.', ['status' => strtolower($withdrawal->status->label())]), 409, 'withdrawal_closed');
            }

            $withdrawal->update([
                'status' => $to,
                'admin_note' => $note ?? $withdrawal->admin_note,
                'transaction_reference' => $reference ?? $withdrawal->transaction_reference,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            if ($to === WithdrawalStatus::Rejected) {
                $this->wallet->credit($withdrawal->user, (float) $withdrawal->amount, TransactionSource::Withdrawal, $withdrawal, __('Withdrawal returned'), once: true);
            }

            ActivityLog::record("withdrawal_{$to->value}", "Withdrawal #{$withdrawal->id} ".strtolower($to->label()), $withdrawal, ['amount' => (float) $withdrawal->amount], $admin);

            return $withdrawal;
        });

        $withdrawal->user->notify(new WithdrawalProcessed($withdrawal));

        return $withdrawal;
    }
}
