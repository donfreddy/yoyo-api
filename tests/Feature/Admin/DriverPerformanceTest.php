<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Enums\RideRequestStatus;
use App\Enums\RideStatus;
use App\Models\Driver;
use App\Models\User;
use App\Services\Driver\PerformanceService;

class DriverPerformanceTest extends AdminTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(12, 0)); // "today" must not cross midnight during the test

        $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550003333', 'name' => 'Pat Performer']);
        $this->driver = $user->driver()->create(['approval_status' => 'approved']);
        $this->driver->forceFill(['total_requests' => 10, 'accepted_requests' => 9])->save();

        foreach ([[20.0, 4.0, PaymentMethod::Cash], [30.0, 6.0, PaymentMethod::Wallet]] as [$fare, $commission, $method]) {
            $this->createRide([
                'driver_id' => $this->driver->id, 'status' => RideStatus::Completed, 'completed_at' => now()->subHour(),
                'total_fare' => $fare, 'commission_amount' => $commission, 'driver_earning' => $fare - $commission, 'payment_method' => $method,
            ]);
        }

        $statuses = [RideRequestStatus::Accepted, RideRequestStatus::Accepted, RideRequestStatus::Accepted, RideRequestStatus::Rejected,
            RideRequestStatus::Timeout, RideRequestStatus::Cancelled, RideRequestStatus::Pending];
        foreach ($statuses as $status) {
            $this->offer($status);
        }
        $this->offer(RideRequestStatus::Rejected)->forceFill(['created_at' => now()->subDays(40)])->save(); // outside every period

        $this->driver->onlineSessions()->create(['started_at' => now()->subMinutes(90), 'ended_at' => now()->subMinutes(15)]);
    }

    private function offer(RideRequestStatus $status)
    {
        return $this->driver->rideRequests()->create(['ride_id' => $this->createRide()->id, 'dispatch_round' => 1, 'status' => $status]);
    }

    public function test_today_matches_the_driver_app_and_counts_only_answered_offers(): void
    {
        $today = app(PerformanceService::class)->summary($this->driver, 'today');

        $this->assertSame(2, $today['trips']);
        $this->assertSame(40.0, $today['net']);
        $this->assertSame(20.0, $today['cash_collected']);
        $this->assertSame(75, $today['online_minutes']);
        $this->assertSame(['total' => 5, 'accepted' => 3, 'declined' => 1, 'missed' => 1, 'withdrawn' => 1, 'acceptance_rate' => 60.0], $today['offers']);
    }

    public function test_driver_page_shows_the_chosen_period(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.drivers.show', $this->driver))
            ->assertOk()
            ->assertSee('Performance')
            ->assertSee(money(40))
            ->assertSee('1 h 15 min')
            ->assertSee('60%')
            ->assertSee('3 of 5 offers')
            ->assertSee('90%'); // lifetime rate from the dispatch counters

        $this->get(route('admin.drivers.show', [$this->driver, 'period' => 'month']))->assertOk()->assertSee('3 of 5 offers');
        $this->get(route('admin.drivers.show', [$this->driver, 'period' => 'decade']))->assertOk()->assertSee('3 of 5 offers');
        $this->get(route('admin.drivers.index'))->assertOk()->assertSee('Pat Performer')->assertSee('90%');
    }

    public function test_a_driver_without_offers_shows_no_rate(): void
    {
        $this->driver->rideRequests()->delete();
        $this->actingAsAdmin();

        $this->get(route('admin.drivers.show', [$this->driver, 'period' => 'week']))->assertOk()->assertSee('No offers');
        $this->assertNull(app(PerformanceService::class)->summary($this->driver, 'week')['offers']['acceptance_rate']);
    }

    public function test_driver_page_shows_where_a_driver_in_destination_mode_is_heading(): void
    {
        $this->actingAsAdmin();
        $this->get(route('admin.drivers.show', $this->driver))->assertOk()->assertDontSee('Heading to');

        $this->driver->destinations()->create(['address' => 'Harlem, New York', 'lat' => 40.8116, 'lng' => -73.9465]);
        $this->get(route('admin.drivers.show', $this->driver))->assertOk()->assertSee('Heading to')->assertSee('Harlem, New York');
    }
}
