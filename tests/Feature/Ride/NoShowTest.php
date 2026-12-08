<?php

namespace Tests\Feature\Ride;

use App\Enums\NoShowStatus;
use App\Enums\TransactionSource;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Driver;
use App\Models\NoShowReport;
use App\Models\Ride;
use App\Models\WalletTransaction;
use Database\Seeders\AdminRolePermissionSeeder;
use Illuminate\Testing\TestResponse;

class NoShowTest extends RideTestCase
{
    private const CANCELLATION_FEE = 4.0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ridePlan->update(['cancellation_fee' => self::CANCELLATION_FEE]);
    }

    /** A ride whose driver has been waiting at the pickup for $minutes. */
    private function waitingRide(Driver $driver, int $minutes): Ride
    {
        $ride = $this->acceptRide($driver);
        $this->arriveAtPickup($driver, $ride);
        $this->travel($minutes)->minutes();
        $driver->update(['location_updated_at' => now()]);
        // A fresh login: the test's authenticated user keeps the driver it loaded earlier.
        $this->actingAsDriver($driver->fresh());

        return $ride->fresh();
    }

    private function reportRider(Ride $ride): TestResponse
    {
        return $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/cancel", ['reason' => 'No show', 'rider_no_show' => true]);
    }

    public function test_a_rider_no_show_charges_the_plan_fee_by_default_and_keeps_the_evidence(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->waitingRide($driver, 4);

        $this->reportRider($ride)->assertOk();

        $report = NoShowReport::sole();
        $this->assertSame([self::CANCELLATION_FEE, NoShowStatus::Open], [(float) $report->fee_amount, $report->status]);
        $this->assertSame(0, $report->distance_to_pickup_m);
        $this->assertGreaterThanOrEqual(4 * 60, $report->waited_seconds);
        $this->assertSame(self::CANCELLATION_FEE, (float) $ride->fresh()->cancellation_fee);
        // A retry can't charge twice: the ride is already cancelled.
        $this->reportRider($ride)->assertStatus(409);
        $this->assertSame(1, NoShowReport::count());
    }

    public function test_the_wait_the_place_and_the_fee_follow_the_settings(): void
    {
        config(['ridex.no_show.rider_min_wait_minutes' => 10]);
        $driver = $this->onlineDriver(1);
        $ride = $this->waitingRide($driver, 5);
        $this->reportRider($ride)->assertStatus(422)->assertJsonPath('error_code', 'no_show_too_early');

        // Moved 1 km away with a fresh fix: not at the pickup any more.
        $this->travel(6)->minutes();
        $driver->update(['current_lat' => self::PICKUP['lat'] + 0.01, 'location_updated_at' => now()]);
        $this->actingAsDriver($driver->fresh());
        $this->reportRider($ride)->assertStatus(422)->assertJsonPath('error_code', 'not_at_pickup');

        config(['ridex.no_show.rider_fee_mode' => 'fixed', 'ridex.no_show.rider_fee' => 2.5, 'ridex.no_show.require_at_pickup' => false]);
        $this->reportRider($ride)->assertOk();
        $this->assertSame(2.5, (float) $ride->fresh()->cancellation_fee);
    }

    public function test_no_fee_mode_cancels_for_free(): void
    {
        config(['ridex.no_show.rider_fee_mode' => 'none']);
        $driver = $this->onlineDriver(1);
        $this->reportRider($this->waitingRide($driver, 4))->assertOk();

        $this->assertSame(0.0, (float) NoShowReport::sole()->fee_amount);
        $this->assertSame(0, WalletTransaction::where('source', TransactionSource::CancellationFee)->count());
    }

    public function test_a_rider_can_report_a_driver_who_never_arrives_and_gets_another_driver(): void
    {
        config(['ridex.no_show.driver_wait_minutes' => 15]);
        $late = $this->onlineDriver(1);
        $next = $this->onlineDriver(2);
        $ride = $this->acceptRide($late);

        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertJsonPath('data.driver_no_show_available_at', $ride->accepted_at->addMinutes(15)->toIso8601String());
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/driver-no-show")->assertStatus(422)->assertJsonPath('error_code', 'driver_no_show_too_early');

        $this->travel(16)->minutes();
        $next->update(['location_updated_at' => now()]);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/driver-no-show")->assertOk()
            ->assertJsonPath('data.status', 'searching')
            ->assertJsonPath('data.no_show.type', 'driver_no_show');

        $this->assertSame($next->id, $ride->requests()->pending()->value('driver_id'));
        $this->assertFalse($late->fresh()->is_on_trip);
        // Without a penalty (the default) no money moves.
        $this->assertSame(0, WalletTransaction::where('source', TransactionSource::NoShowPenalty)->count());
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/driver-no-show")->assertStatus(409);
    }

    public function test_a_driver_penalty_moves_once_and_a_reversal_returns_it(): void
    {
        config(['ridex.no_show.driver_wait_minutes' => 5, 'ridex.no_show.driver_penalty' => 3]);
        $late = $this->onlineDriver(1);
        $ride = $this->acceptRide($late);
        $this->travel(6)->minutes();
        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/driver-no-show")->assertOk();

        $this->assertSame(-3.0, (float) $late->user->fresh()->wallet_balance);
        $this->assertSame(3.0, (float) $this->rider->fresh()->wallet_balance);

        $this->review(NoShowReport::sole(), 'reverse');
        $this->assertSame(0.0, (float) $late->user->fresh()->wallet_balance);
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_the_rider_disputes_a_fee_and_a_reversal_refunds_it_once(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->waitingRide($driver, 4);
        $this->reportRider($ride)->assertOk();
        $this->assertSame(-self::CANCELLATION_FEE, (float) $this->rider->fresh()->wallet_balance);

        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertJsonPath('data.no_show.can_dispute', true);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/no-show-dispute", ['reason' => 'I was at the gate'])->assertOk();
        $this->assertSame(NoShowStatus::Disputed, NoShowReport::sole()->status);

        $this->review(NoShowReport::sole(), 'reverse');
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
        $this->assertSame(0.0, (float) $driver->user->fresh()->wallet_balance);
        $this->assertSame(NoShowStatus::Reversed, NoShowReport::sole()->status);
        // The receipt shows the fee refunded: nothing paid in the end.
        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}/receipt")->assertOk()
            ->assertJsonPath('data.payment_status', 'refunded')
            ->assertJsonPath('data.total_paid', 0);
        // A second decision is refused, so the money can't come back twice.
        $this->review(NoShowReport::sole(), 'reverse')->assertSessionHas('error');
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_waiting_is_billed_with_the_chosen_rounding(): void
    {
        foreach (['down' => 1, 'up' => 2, 'nearest' => 2] as $rounding => $minutes) {
            config(['ridex.ride.waiting_rounding' => $rounding]);
            $driver = $this->onlineDriver(1);
            $ride = $this->acceptRide($driver);
            $this->arriveAtPickup($driver, $ride);
            $this->travel(95)->seconds();
            $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")->assertJsonPath('data.waiting.rounding', $rounding);
            $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk();

            $this->assertSame($minutes, $ride->fresh()->waiting_minutes, $rounding);
            $ride->forceFill(['status' => 'completed'])->save();
            $driver->update(['is_on_trip' => false, 'is_online' => false]);
        }
    }

    /** Reviews a report as a super admin. */
    private function review(NoShowReport $report, string $decision): TestResponse
    {
        $this->seed(AdminRolePermissionSeeder::class);
        $admin = Admin::firstOrCreate(['email' => 'boss@test.local'], [
            'admin_role_id' => AdminRole::where('slug', AdminRole::SUPER_ADMIN)->value('id'), 'name' => 'Boss', 'password' => 'secret-pass-1', 'is_active' => true,
        ]);

        return $this->actingAs($admin->fresh(), 'admin')->from('/admin/no-shows')->post(route('admin.no-shows.review', $report), ['decision' => $decision, 'note' => 'Checked']);
    }
}
