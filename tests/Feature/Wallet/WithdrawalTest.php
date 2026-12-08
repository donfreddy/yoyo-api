<?php

namespace Tests\Feature\Wallet;

use App\Enums\TransactionSource;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Driver;
use App\Notifications\WithdrawalProcessed;
use App\Services\Wallet\WalletService;
use App\Services\Wallet\WithdrawalService;
use Tests\Feature\Ride\RideTestCase;

class WithdrawalTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.wallet.min_withdrawal' => 20]);
        $this->driver = $this->onlineDriver(1);
        app(WalletService::class)->credit($this->driver->user, 100, TransactionSource::RideEarning);
        $this->actingAsDriver($this->driver);
    }

    private function savePayoutDetails(): void
    {
        $this->api()->putJson('/api/v1/driver/payout-details', [
            'method' => 'bank_transfer', 'account_name' => 'Sam Carter', 'bank_name' => 'Chase', 'account_number' => '000123456789',
        ])->assertOk()->assertJsonPath('data.payout_details.account_number', '•••• 6789');
        $this->actingAsDriver($this->driver);
    }

    public function test_payout_details_are_required_and_stored_encrypted(): void
    {
        $this->api()->postJson('/api/v1/driver/withdrawals', ['amount' => 50])->assertStatus(422)->assertJsonPath('error_code', 'payout_details_missing');
        $this->api()->putJson('/api/v1/driver/payout-details', ['method' => 'bank_transfer', 'account_name' => 'Sam'])
            ->assertJsonValidationErrors(['bank_name', 'account_number']);

        $this->savePayoutDetails();

        $raw = \DB::table('drivers')->where('id', $this->driver->id)->value('payout_details');
        $this->assertStringNotContainsString('000123456789', $raw);
        $this->assertSame('000123456789', $this->driver->fresh()->payout_details['account_number']);
    }

    public function test_request_holds_the_amount_until_the_finance_team_decides(): void
    {
        $this->savePayoutDetails();

        $this->api()->postJson('/api/v1/driver/withdrawals', ['amount' => 10])->assertStatus(422)->assertJsonPath('error_code', 'below_minimum_withdrawal');
        $this->api()->postJson('/api/v1/driver/withdrawals', ['amount' => 150])->assertStatus(422)->assertJsonPath('error_code', 'insufficient_balance');
        $this->api()->postJson('/api/v1/driver/withdrawals', ['amount' => 60])->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->api()->postJson('/api/v1/driver/withdrawals', ['amount' => 20])->assertStatus(409)->assertJsonPath('error_code', 'withdrawal_in_progress');

        $this->assertSame(40.0, (float) $this->driver->user->fresh()->wallet_balance);
        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/withdrawals')->assertOk()
            ->assertJsonPath('data.balance', 40)
            ->assertJsonPath('data.open.amount', 60)
            ->assertJsonPath('data.payout_details.account_number', '•••• 6789');
    }

    public function test_rejection_returns_the_money_and_payment_is_recorded(): void
    {
        $this->savePayoutDetails();
        $role = AdminRole::create(['slug' => 'finance', 'name' => 'Finance']);
        $admin = Admin::create(['admin_role_id' => $role->id, 'name' => 'Fin', 'email' => 'fin@ridex.test', 'password' => 'secret123']);
        $withdrawals = app(WithdrawalService::class);

        $first = $withdrawals->request($this->driver->user, 60);
        $withdrawals->reject($first, $admin, 'Account name mismatch');
        $this->assertSame(100.0, (float) $this->driver->user->fresh()->wallet_balance);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->driver->user_id, 'type' => WithdrawalProcessed::class]);

        $second = $withdrawals->request($this->driver->user, 30);
        $withdrawals->approve($second, $admin);
        $paid = $withdrawals->markPaid($second, $admin, 'TRX-991');

        $this->assertSame('paid', $paid->status->value);
        $this->assertSame('TRX-991', $paid->transaction_reference);
        $this->assertSame(70.0, (float) $this->driver->user->fresh()->wallet_balance);
        $this->expectException(ApiException::class);
        $withdrawals->reject($paid, $admin, 'Too late');
    }
}
