<?php

namespace Tests\Feature\Driver;

use App\Enums\TransactionSource;
use App\Models\Driver;
use App\Models\DriverIncentive;
use App\Services\Wallet\WalletService;
use Tests\Feature\Ride\RideTestCase;

class EarningsAndIncentivesTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->onlineDriver(1);
        $this->driver->update(['city_id' => $this->city->id]);
        app(WalletService::class)->credit($this->rider, 200, TransactionSource::TopUp);
    }

    public function test_summary_splits_fares_commission_and_cash(): void
    {
        $cash = $this->completeRide($this->driver);
        $wallet = $this->completeRide($this->driver, booking: ['payment_method' => 'wallet']);

        $this->actingAsDriver($this->driver);
        $today = $this->api()->getJson('/api/v1/driver/earnings')->assertOk()->json('data');

        $this->assertSame(2, $today['trips']);
        $this->assertEquals(round($cash->driver_earning + $wallet->driver_earning, 2), $today['net']);
        $this->assertEquals(round($cash->commission_amount + $wallet->commission_amount, 2), $today['commission']);
        $this->assertEquals(round($today['net'] + $today['commission'], 2), $today['gross']);
        $this->assertEquals((float) $cash->total_fare, $today['cash_collected']);
        $this->assertSame([], $today['days']);

        $week = $this->api()->getJson('/api/v1/driver/earnings?period=week')->assertOk()->json('data');
        $this->assertCount(7, $week['days']);
        $this->assertSame(2, collect($week['days'])->sum('trips'));

        $this->api()->getJson('/api/v1/driver/earnings?period=year')->assertJsonValidationErrors('period');
        $this->api()->getJson('/api/v1/driver/earnings/trips')->assertOk()
            ->assertJsonPath('data.0.uuid', $wallet->uuid)
            ->assertJsonPath('data.0.earning', (float) $wallet->driver_earning);
    }

    public function test_trip_target_pays_its_reward_once(): void
    {
        DriverIncentive::create([
            'title' => 'Two trips today', 'period' => 'daily', 'target_type' => 'trips', 'target_value' => 2,
            'reward_amount' => 10, 'starts_on' => today()->subDay(), 'is_active' => true,
        ]);

        $this->completeRide($this->driver);
        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/incentives')->assertOk()
            ->assertJsonPath('data.0.progress', 1)->assertJsonPath('data.0.achieved', false);

        $balanceBefore = (float) $this->driver->user->fresh()->wallet_balance;
        $this->completeRide($this->driver);
        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/incentives')->assertOk()
            ->assertJsonPath('data.0.progress', 2)->assertJsonPath('data.0.achieved', true);
        $this->api()->getJson('/api/v1/driver/incentives')->assertOk();

        $this->assertSame(1, $this->driver->user->walletTransactions()->where('source', 'incentive')->count());
        $credited = $this->driver->user->walletTransactions()->where('source', 'incentive')->value('amount');
        $this->assertEquals(10, $credited);
        $this->assertGreaterThan($balanceBefore, (float) $this->driver->user->fresh()->wallet_balance);
    }

    public function test_online_hours_target_counts_sessions_in_the_period(): void
    {
        DriverIncentive::create([
            'title' => 'Online 2 hours', 'period' => 'daily', 'target_type' => 'online_hours', 'target_value' => 2,
            'reward_amount' => 5, 'starts_on' => today()->subDay(), 'is_active' => true,
        ]);
        $localNoon = today($this->driver->timezone())->setTime(12, 0)->setTimezone(config('app.timezone'));
        $this->travelTo($localNoon->copy()->addHours(3));
        $this->driver->onlineSessions()->create(['started_at' => $localNoon, 'ended_at' => $localNoon->copy()->addMinutes(150)]);

        $this->actingAsDriver($this->driver);
        $this->api()->getJson('/api/v1/driver/incentives')->assertOk()
            ->assertJsonPath('data.0.progress', 2.5)->assertJsonPath('data.0.achieved', true);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $this->driver->user_id, 'source' => 'incentive', 'amount' => 5]);
    }
}
