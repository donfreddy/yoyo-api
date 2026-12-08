<?php

namespace Tests\Feature\Admin;

use App\Enums\RideStatus;
use App\Enums\TransactionSource;
use App\Models\DriverIncentive;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentRefunded;
use App\Services\Wallet\WalletService;
use App\Services\Wallet\WithdrawalService;
use Illuminate\Support\Facades\Notification;

class FinanceAdminTest extends AdminTestCase
{
    private User $driverUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driverUser = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5552223333', 'name' => 'Dan Driver']);
        $this->driverUser->driver()->create([
            'approval_status' => 'approved',
            'payout_details' => ['method' => 'bank_transfer', 'account_name' => 'Dan Driver', 'bank_name' => 'Chase', 'account_number' => '000111222333'],
        ]);
        app(WalletService::class)->credit($this->driverUser, 100, TransactionSource::RideEarning);
    }

    public function test_finance_can_adjust_wallets_and_read_the_ledger(): void
    {
        $this->actingAsAdmin('support');
        $this->get('/admin/transactions')->assertForbidden();

        $admin = $this->actingAsAdmin('finance');
        $this->post("/admin/users/{$this->driverUser->id}/wallet-adjustments", ['type' => 'debit', 'amount' => 30, 'reason' => 'Chargeback recovery'])
            ->assertSessionHas('success');
        $this->post("/admin/users/{$this->driverUser->id}/wallet-adjustments", ['type' => 'credit', 'amount' => 5, 'reason' => 'x'])
            ->assertSessionHasErrors('reason');

        $this->assertSame(70.0, (float) $this->driverUser->fresh()->wallet_balance);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $this->driverUser->id, 'source' => 'admin_adjustment', 'created_by_admin_id' => $admin->id, 'description' => 'Chargeback recovery']);

        $this->get('/admin/transactions?user='.$this->driverUser->id)->assertOk()
            ->assertSee('Chargeback recovery')->assertSee('Dan Driver');
        $this->get('/admin/drivers/'.$this->driverUser->driver->id)->assertOk()->assertSee(__('Adjust'))->assertSee('Chargeback recovery');
    }

    public function test_withdrawal_queue_pays_out_or_returns_the_money(): void
    {
        $withdrawals = app(WithdrawalService::class);
        $first = $withdrawals->request($this->driverUser, 40);

        $this->actingAsAdmin('operations');
        $this->get('/admin/withdrawals')->assertForbidden();

        $this->actingAsAdmin('finance');
        $this->get('/admin/withdrawals')->assertOk()->assertSee('000111222333')->assertSee('Chase');
        $this->get('/admin')->assertSee(route('admin.withdrawals.index'));

        $this->post("/admin/withdrawals/{$first->id}/approve")->assertSessionHas('success');
        $this->post("/admin/withdrawals/{$first->id}/pay", [])->assertSessionHasErrors('reference');
        $this->post("/admin/withdrawals/{$first->id}/pay", ['reference' => 'ACH-7788'])->assertSessionHas('success');
        $this->post("/admin/withdrawals/{$first->id}/reject", ['reason' => 'Too late now'])->assertSessionHas('error'); // already paid

        $second = $withdrawals->request($this->driverUser->fresh(), 20);
        $this->post("/admin/withdrawals/{$second->id}/reject", ['reason' => 'Bank details mismatch'])->assertSessionHas('success');

        $this->assertSame(60.0, (float) $this->driverUser->fresh()->wallet_balance);
        $this->assertSame('paid', $first->fresh()->status->value);
        $this->assertSame('ACH-7788', $first->fresh()->transaction_reference);
    }

    public function test_payments_list_and_partial_refund_to_wallet(): void
    {
        $payment = Payment::create(['user_id' => $this->driverUser->id, 'purpose' => 'ride', 'method' => 'wallet', 'amount' => 20, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAsAdmin('finance');
        $this->get('/admin/payments')->assertOk()->assertSee(__('Refund'));
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => 50, 'reason' => 'Overcharge'])->assertSessionHasErrors('amount');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => 5, 'reason' => 'Overcharge'])->assertSessionHas('success');

        $this->assertSame('partially_refunded', $payment->fresh()->status->value);
        $this->assertSame(105.0, (float) $this->driverUser->fresh()->wallet_balance); // wallet payments refund as wallet credit
    }

    public function test_refunding_a_ride_payment_shows_on_the_ride_and_tells_the_rider(): void
    {
        Notification::fake();
        $ride = $this->createRide(['status' => RideStatus::Completed, 'payment_method' => 'wallet', 'payment_status' => 'paid', 'total_fare' => 20]);
        $payment = Payment::create(['user_id' => $ride->rider_id, 'ride_id' => $ride->id, 'purpose' => 'ride', 'method' => 'wallet', 'amount' => 20, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAsAdmin('finance');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => 5, 'reason' => 'Overcharge'])->assertSessionHas('success');
        $this->assertSame('partially_refunded', $ride->fresh()->payment_status->value);
        Notification::assertSentTo($ride->rider, PaymentRefunded::class, fn ($n) => $n->toArray($ride->rider)['body'] === "$5.00 for ride {$ride->booking_number} was refunded. It was added to your wallet.");

        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => 15, 'reason' => 'Trip never happened'])->assertSessionHas('success');
        $this->assertSame('refunded', $ride->fresh()->payment_status->value);
    }

    public function test_a_refunded_online_ride_is_not_due_again(): void
    {
        config(['ridex.auth.demo_mode' => true]); // the demo gateway
        $ride = $this->createRide(['status' => RideStatus::Completed, 'payment_method' => 'online', 'payment_status' => 'paid', 'total_fare' => 20]);
        $payment = Payment::create(['user_id' => $ride->rider_id, 'ride_id' => $ride->id, 'purpose' => 'ride', 'method' => 'online', 'amount' => 20, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAsAdmin('finance');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => 20, 'reason' => 'Trip never happened'])->assertSessionHas('success');

        $this->actingAsUser($ride->rider);
        $this->api()->postJson("/api/v1/rider/payments/rides/{$ride->uuid}/pay", ['gateway' => 'demo'])->assertStatus(409)->assertJsonPath('error_code', 'nothing_to_pay');
    }

    public function test_incentives_are_managed_from_the_admin(): void
    {
        $this->actingAsAdmin('operations');
        $this->post('/admin/incentives', ['title' => 'Weekend warrior', 'period' => 'weekly', 'target_type' => 'trips', 'target_value' => 0, 'reward_amount' => 20, 'starts_on' => today()->toDateString()])
            ->assertSessionHasErrors('target_value');
        $this->post('/admin/incentives', ['title' => 'Weekend warrior', 'period' => 'weekly', 'target_type' => 'trips', 'target_value' => 25, 'reward_amount' => 20, 'starts_on' => today()->toDateString(), 'is_active' => 1])
            ->assertRedirect('/admin/incentives');

        $incentive = DriverIncentive::firstOrFail();
        $this->get('/admin/incentives')->assertOk()->assertSee('Weekend warrior');
        $this->get("/admin/incentives/{$incentive->id}/edit")->assertOk();
        $this->put("/admin/incentives/{$incentive->id}", ['title' => 'Weekend hero', 'period' => 'weekly', 'target_type' => 'trips', 'target_value' => 20, 'reward_amount' => 25, 'starts_on' => today()->toDateString(), 'is_active' => 0])
            ->assertRedirect('/admin/incentives');
        $this->assertFalse($incentive->fresh()->is_active);

        $this->delete("/admin/incentives/{$incentive->id}")->assertRedirect('/admin/incentives');
        $this->assertSoftDeleted($incentive);
    }
}
