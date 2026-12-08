<?php

namespace App\Services\Wallet;

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of wallet balances. Every movement is an append-only ledger row written in the same
 * locked transaction as the cached users.wallet_balance, so balances can always be audited and rebuilt.
 */
class WalletService
{
    /** Adds money and a ledger row; with $once a repeat for the same reference returns the first row. Throws on a non-positive amount. */
    public function credit(
        User $user,
        float $amount,
        TransactionSource $source,
        ?Model $reference = null,
        ?string $description = null,
        array $meta = [],
        ?Admin $admin = null,
        bool $once = false,
    ): WalletTransaction {
        return $this->post($user, TransactionType::Credit, $amount, $source, $reference, $description, $meta, $admin, $once, allowNegative: true);
    }

    /** Riders cannot overdraw unless the platform is recovering a charge (fees, completed rides), which becomes dues. */
    public function debit(
        User $user,
        float $amount,
        TransactionSource $source,
        ?Model $reference = null,
        ?string $description = null,
        array $meta = [],
        ?Admin $admin = null,
        bool $once = false,
        bool $allowNegative = false,
    ): WalletTransaction {
        return $this->post($user, TransactionType::Debit, $amount, $source, $reference, $description, $meta, $admin, $once, $allowNegative);
    }

    /**
     * $once makes the entry idempotent per (user, type, source, reference): a retried settlement returns the
     * existing row instead of moving money twice.
     */
    private function post(
        User $user,
        TransactionType $type,
        float $amount,
        TransactionSource $source,
        ?Model $reference,
        ?string $description,
        array $meta,
        ?Admin $admin,
        bool $once,
        bool $allowNegative,
    ): WalletTransaction {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Wallet amounts must be positive; the type sets the direction.');
        }
        if ($once && $reference === null) {
            throw new InvalidArgumentException('Idempotent wallet entries need a reference.');
        }

        return DB::transaction(function () use ($user, $type, $amount, $source, $reference, $description, $meta, $admin, $once, $allowNegative) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($once && ($existing = $this->existingEntry($locked, $type, $source, $reference))) {
                return $existing;
            }

            $before = (float) $locked->wallet_balance;
            $after = round($type === TransactionType::Credit ? $before + $amount : $before - $amount, 2);

            if ($after < 0 && ! $allowNegative) {
                throw new ApiException(__('Your wallet balance is too low.'), 422, 'insufficient_balance', data: ['balance' => $before, 'required' => $amount]);
            }

            $transaction = $locked->walletTransactions()->create([
                'type' => $type,
                'source' => $source,
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'currency' => (string) setting('currency.code'),
                'description' => $description,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'created_by_admin_id' => $admin?->id,
                'meta' => $meta ?: null,
            ]);

            $locked->forceFill(['wallet_balance' => $after])->save();
            $user->wallet_balance = $after;

            return $transaction;
        });
    }

    /** The row already written for this user, direction, source and reference, if any (the $once check). */
    private function existingEntry(User $user, TransactionType $type, TransactionSource $source, Model $reference): ?WalletTransaction
    {
        return $user->walletTransactions()
            ->where('type', $type)
            ->where('source', $source)
            ->where('reference_type', $reference->getMorphClass())
            ->where('reference_id', $reference->getKey())
            ->first();
    }
}
