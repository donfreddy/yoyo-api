<?php

namespace Tests\Feature\Wallet;

use App\Enums\TransactionSource;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $wallet;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wallet = app(WalletService::class);
        $this->user = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551110000']);
    }

    public function test_credits_and_debits_keep_an_auditable_ledger(): void
    {
        $this->wallet->credit($this->user, 20, TransactionSource::TopUp);
        $debit = $this->wallet->debit($this->user, 7.5, TransactionSource::RidePayment);

        $this->assertSame('12.50', $this->user->fresh()->wallet_balance);
        $this->assertSame(['20.00', '12.50'], [$debit->balance_before, $debit->balance_after]);
        $this->assertSame(-7.5, $debit->signed_amount);
        $this->assertSame(2, $this->user->walletTransactions()->count());
    }

    public function test_debits_cannot_overdraw_unless_the_platform_recovers_a_charge(): void
    {
        $this->wallet->credit($this->user, 5, TransactionSource::TopUp);

        try {
            $this->wallet->debit($this->user, 6, TransactionSource::RidePayment);
            $this->fail('Overdraft should be refused');
        } catch (ApiException $e) {
            $this->assertSame('insufficient_balance', $e->errorCode);
        }

        $this->wallet->debit($this->user, 6, TransactionSource::CancellationFee, allowNegative: true);
        $this->assertSame('-1.00', $this->user->fresh()->wallet_balance);
    }

    public function test_idempotent_entries_are_keyed_by_type_source_and_reference(): void
    {
        $withdrawal = Withdrawal::create(['user_id' => $this->user->id, 'amount' => 5, 'currency' => 'USD', 'account_details' => ['account_name' => 'X'], 'status' => 'pending']);
        $this->wallet->credit($this->user, 10, TransactionSource::TopUp);

        $this->wallet->debit($this->user, 5, TransactionSource::Withdrawal, $withdrawal, once: true);
        $this->wallet->debit($this->user, 5, TransactionSource::Withdrawal, $withdrawal, once: true);
        $this->wallet->credit($this->user, 5, TransactionSource::Withdrawal, $withdrawal, once: true); // the return is a different entry

        $this->assertSame('10.00', $this->user->fresh()->wallet_balance);
        $this->assertSame(3, $this->user->walletTransactions()->count());
    }
}
