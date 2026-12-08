<?php

namespace Tests\Feature\Wallet;

use App\Enums\TransactionSource;
use App\Models\Driver;
use App\Services\Wallet\WalletService;
use Tests\Feature\Ride\RideTestCase;

class RideSettlementTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->onlineDriver(1);
    }

    public function test_cash_ride_charges_the_platform_share_to_the_driver(): void
    {
        $ride = $this->completeRide($this->driver);
        $share = round((float) $ride->total_fare - (float) $ride->driver_earning, 2);

        $this->assertGreaterThan(0, $share);
        $this->assertSame(-$share, (float) $this->driver->user->fresh()->wallet_balance);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $this->driver->user_id, 'source' => 'commission', 'type' => 'debit', 'reference_id' => $ride->id]);
        $this->assertSame('pending', $ride->payment_status->value); // cash is confirmed by collect-cash
    }

    public function test_wallet_ride_is_paid_from_the_rider_wallet_and_credits_the_driver(): void
    {
        app(WalletService::class)->credit($this->rider, 100, TransactionSource::TopUp);

        $ride = $this->completeRide($this->driver, booking: ['payment_method' => 'wallet']);

        $this->assertSame('paid', $ride->payment_status->value);
        $this->assertSame(round(100 - (float) $ride->total_fare, 2), (float) $this->rider->fresh()->wallet_balance);
        $this->assertSame((float) $ride->driver_earning, (float) $this->driver->user->fresh()->wallet_balance);
        $this->assertDatabaseHas('payments', ['ride_id' => $ride->id, 'method' => 'wallet', 'status' => 'paid', 'amount' => $ride->total_fare]);
    }

    public function test_wallet_booking_needs_the_upfront_price_in_the_wallet(): void
    {
        app(WalletService::class)->credit($this->rider, 1, TransactionSource::TopUp);

        $this->api()->postJson('/api/v1/rider/rides', [
            'quote_id' => $this->quote(), 'payment_method' => 'wallet', 'pickup_address' => 'Times Square', 'drop_address' => 'Wall St',
        ])->assertStatus(422)->assertJsonPath('error_code', 'insufficient_balance');
    }

    public function test_outstanding_dues_block_new_bookings(): void
    {
        app(WalletService::class)->debit($this->rider, 3, TransactionSource::CancellationFee, allowNegative: true);

        $this->api()->postJson('/api/v1/rider/rides', [
            'quote_id' => $this->quote(), 'payment_method' => 'cash', 'pickup_address' => 'Times Square', 'drop_address' => 'Wall St',
        ])->assertStatus(422)->assertJsonPath('error_code', 'outstanding_dues')->assertJsonPath('data.dues', 3);
    }

    public function test_cancellation_fee_becomes_dues_and_compensates_the_driver(): void
    {
        $this->ridePlan->update(['cancellation_fee' => 5]);
        $ride = $this->acceptRide($this->driver);
        $this->arriveAtPickup($this->driver, $ride);

        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel", ['reason' => 'Changed plans'])->assertOk();

        $this->assertSame(-5.0, (float) $this->rider->fresh()->wallet_balance);
        $this->assertSame(4.0, (float) $this->driver->user->fresh()->wallet_balance); // 20% commission kept
        $this->assertSame('paid', $ride->fresh()->payment_status->value);

        $this->actingAsUser($this->rider); // a new request loads the updated balance
        $this->api()->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.balance', -5)->assertJsonPath('data.dues', 5);
        $this->api()->getJson('/api/v1/wallet/transactions')->assertOk()
            ->assertJsonPath('data.0.source', 'cancellation_fee')
            ->assertJsonPath('data.0.signed_amount', -5)
            ->assertJsonPath('data.0.ride_uuid', $ride->uuid);
    }
}
