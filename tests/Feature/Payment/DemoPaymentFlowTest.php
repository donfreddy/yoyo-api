<?php

namespace Tests\Feature\Payment;

use App\Enums\TransactionSource;
use App\Listeners\PublishRidePayment;
use App\Models\Driver;
use App\Models\Payment;
use App\Notifications\FareReceived;
use App\Notifications\PaymentReceived;
use App\Notifications\TipReceived;
use App\Services\Wallet\WalletService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Ride\RideTestCase;

/** Hosted-checkout flows end to end through the demo gateway (the path every real gateway follows). */
class DemoPaymentFlowTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.auth.demo_mode' => true, 'ridex.wallet.min_topup' => 5, 'ridex.wallet.max_balance' => 500]);
        $this->driver = $this->onlineDriver(1);
    }

    /** Opens the demo checkout page like the app's web view and presses a button. */
    private function payOnDemoPage(array $payment, string $result = 'paid'): void
    {
        $this->get($payment['checkout_url'])->assertOk()->assertSee(__('Test mode · no real money'));
        $this->post($payment['checkout_url'], ['result' => $result])->assertRedirect($payment['return_url']);
        $this->get($payment['return_url'])->assertOk();
    }

    public function test_wallet_top_up_is_credited_once_after_paying(): void
    {
        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/payments/methods')->assertOk()
            ->assertJsonPath('data.top_up_gateways.0.name', 'demo');

        $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => 2, 'gateway' => 'demo'])->assertStatus(422)->assertJsonPath('error_code', 'below_minimum_topup');
        $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => 20, 'gateway' => 'stripe'])->assertStatus(422)->assertJsonPath('error_code', 'gateway_unavailable');

        $payment = $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => 20, 'gateway' => 'demo'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data');
        $this->get(str_replace('signature=', 'signature=x', $payment['checkout_url']))->assertForbidden(); // links are signed

        $this->payOnDemoPage($payment);
        $this->api()->postJson("/api/v1/payments/{$payment['uuid']}/confirm")->assertOk()->assertJsonPath('data.status', 'paid');
        $this->api()->postJson("/api/v1/payments/{$payment['uuid']}/confirm")->assertOk();

        $this->assertSame(20.0, (float) $this->rider->fresh()->wallet_balance);
        $this->assertSame(1, $this->rider->walletTransactions()->where('source', 'top_up')->count());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->rider->id, 'type' => PaymentReceived::class]);
    }

    public function test_declined_checkout_charges_nothing(): void
    {
        $this->actingAsUser($this->rider);
        $payment = $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => 20, 'gateway' => 'demo'])->json('data');

        $this->payOnDemoPage($payment, 'declined');

        $this->api()->postJson("/api/v1/payments/{$payment['uuid']}/confirm")->assertOk()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.checkout_url', null);
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_online_ride_is_paid_after_the_trip_and_credits_the_driver(): void
    {
        $ride = $this->completeRide($this->driver, booking: ['payment_method' => 'online']);
        $this->assertSame('pending', $ride->payment_status->value);
        $this->assertSame(0.0, (float) $this->driver->user->fresh()->wallet_balance); // not paid yet
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $this->driver->user_id, 'type' => FareReceived::class]);

        $this->actingAsUser($this->rider);
        $payment = $this->api()->postJson("/api/v1/rider/payments/rides/{$ride->uuid}/pay", ['gateway' => 'demo'])
            ->assertCreated()->json('data');
        $this->payOnDemoPage($payment);

        $this->assertSame('paid', $ride->fresh()->payment_status->value);
        $this->assertSame((float) $ride->driver_earning, (float) $this->driver->user->fresh()->wallet_balance);
        $this->api()->postJson("/api/v1/rider/payments/rides/{$ride->uuid}/pay", ['gateway' => 'demo'])->assertStatus(409)->assertJsonPath('error_code', 'nothing_to_pay');
        // The driver is told, and ride screens still open re-read the ride.
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->driver->user_id, 'type' => FareReceived::class]);
        $this->assertCount(1, Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === PublishRidePayment::class));
    }

    public function test_an_unpaid_online_ride_blocks_the_next_booking_until_paid(): void
    {
        $ride = $this->completeRide($this->driver, booking: ['payment_method' => 'online']);
        $booking = ['payment_method' => 'cash', 'pickup_address' => 'Times Square', 'drop_address' => 'Wall St'];

        $this->actingAsUser($this->rider);
        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $this->quote()] + $booking)
            ->assertStatus(422)->assertJsonPath('error_code', 'unpaid_ride')->assertJsonPath('data.ride_uuid', $ride->uuid);

        $payment = $this->api()->postJson("/api/v1/rider/payments/rides/{$ride->uuid}/pay", ['gateway' => 'demo'])->json('data');
        $this->payOnDemoPage($payment);

        $this->actingAsUser($this->rider);
        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $this->quote()] + $booking)->assertCreated();
    }

    public function test_drivers_and_riders_owing_money_can_top_up_with_the_wallet_method_off(): void
    {
        config(['ridex.payment.wallet.enabled' => false]);

        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/payments/methods')->assertOk()->assertJsonCount(0, 'data.top_up_gateways');
        $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => 20, 'gateway' => 'demo'])->assertStatus(422)->assertJsonPath('error_code', 'wallet_disabled');

        app(WalletService::class)->debit($this->rider, 3, TransactionSource::CancellationFee, allowNegative: true);
        $this->actingAsUser($this->rider);
        $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => 5, 'gateway' => 'demo'])->assertCreated();

        $this->actingAsUser($this->driver->user);
        $this->api()->getJson('/api/v1/payments/methods')->assertOk()->assertJsonPath('data.top_up_gateways.0.name', 'demo');
    }

    public function test_a_second_payment_for_the_same_ride_becomes_wallet_credit(): void
    {
        $ride = $this->completeRide($this->driver, booking: ['payment_method' => 'online']);
        $this->actingAsUser($this->rider);
        $first = $this->api()->postJson("/api/v1/rider/payments/rides/{$ride->uuid}/pay", ['gateway' => 'demo'])->json('data');
        $second = $this->api()->postJson("/api/v1/rider/payments/rides/{$ride->uuid}/pay", ['gateway' => 'demo'])->json('data');

        $this->payOnDemoPage($first);
        $this->payOnDemoPage($second);

        $this->assertSame((float) $ride->total_fare, (float) $this->rider->fresh()->wallet_balance);
        $this->assertSame((float) $ride->driver_earning, (float) $this->driver->user->fresh()->wallet_balance); // credited once
        $this->assertSame(1, $this->driver->user->notifications()->where('type', FareReceived::class)->count());
    }

    public function test_tips_go_to_the_driver(): void
    {
        app(WalletService::class)->credit($this->rider, 50, TransactionSource::TopUp);
        $ride = $this->completeRide($this->driver);
        $driverBalance = (float) $this->driver->user->fresh()->wallet_balance;

        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/tip", ['amount' => 1000, 'method' => 'wallet'])->assertStatus(422)->assertJsonPath('error_code', 'invalid_tip_amount');
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/tip", ['amount' => 3, 'method' => 'wallet'])->assertCreated()->assertJsonPath('data.status', 'paid');

        $online = $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/tip", ['amount' => 2, 'method' => 'online', 'gateway' => 'demo'])->assertCreated()->json('data');
        $this->payOnDemoPage($online);

        $this->assertSame(5.0, (float) $ride->fresh()->tip_amount);
        $this->assertSame(round($driverBalance + 5, 2), (float) $this->driver->user->fresh()->wallet_balance);
        $this->assertSame(47.0, (float) $this->rider->fresh()->wallet_balance);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->driver->user_id, 'type' => TipReceived::class]);

        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}/receipt")->assertOk()
            ->assertJsonPath('data.tip', 5)
            ->assertJsonCount(2, 'data.payments') // the two tips; the cash fare is collected by the driver
            ->assertJsonPath('data.booking_number', $ride->booking_number);
    }

    public function test_payment_method_can_change_before_the_trip_and_to_wallet_after_it(): void
    {
        $ride = $this->acceptRide($this->driver);
        $this->actingAsUser($this->rider);
        $this->api()->putJson("/api/v1/rider/rides/{$ride->uuid}/payment-method", ['payment_method' => 'wallet'])
            ->assertStatus(422)->assertJsonPath('error_code', 'insufficient_balance');
        $this->api()->putJson("/api/v1/rider/rides/{$ride->uuid}/payment-method", ['payment_method' => 'online'])
            ->assertOk()->assertJsonPath('data.payment_method', 'online');

        $this->arriveAtPickup($this->driver, $ride);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk();
        $completed = $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/complete", ['distance_km' => $ride->estimated_distance_km])->assertOk();
        $this->assertStringContainsString('in the app', $completed->json('message')); // no cash to collect

        app(WalletService::class)->credit($this->rider, 100, TransactionSource::TopUp);
        $this->actingAsUser($this->rider);
        $this->api()->putJson("/api/v1/rider/rides/{$ride->uuid}/payment-method", ['payment_method' => 'cash'])
            ->assertStatus(409)->assertJsonPath('error_code', 'payment_method_locked');
        $this->api()->putJson("/api/v1/rider/rides/{$ride->uuid}/payment-method", ['payment_method' => 'wallet'])
            ->assertOk()->assertJsonPath('data.payment_status', 'paid')->assertJsonPath('data.payment_method', 'wallet');

        $this->assertSame(1, Payment::where('ride_id', $ride->id)->where('status', 'paid')->count());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->driver->user_id, 'type' => FareReceived::class]);
    }
}
