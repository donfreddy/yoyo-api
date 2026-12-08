<?php

namespace Tests\Feature\Ride;

use App\Enums\RideStatus;
use App\Models\Ride;
use App\Services\Ride\RideService;
use Illuminate\Testing\TestResponse;

class ScheduledRideTest extends RideTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.features.scheduled_rides' => true, 'ridex.ride.scheduled_min_minutes_ahead' => 30]);
    }

    private function bookLater(string $at): TestResponse
    {
        $quoteId = $this->quote(['ride_type' => 'scheduled', 'scheduled_at' => $at]);

        return $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'Times Square']);
    }

    public function test_a_pickup_time_with_an_offset_is_stored_as_the_real_moment(): void
    {
        $local = now()->addHours(2)->setTimezone('+06:00');
        $this->bookLater($local->toIso8601String())->assertCreated();

        $this->assertSame($local->copy()->utc()->format('Y-m-d H:i'), Ride::sole()->scheduled_at->utc()->format('Y-m-d H:i'));
    }

    public function test_a_time_that_passed_while_booking_and_too_many_bookings_are_refused(): void
    {
        config(['ridex.pricing.quote_ttl_minutes' => 60]); // set before quoting: the lifetime is fixed then
        $quoteId = $this->quote(['ride_type' => 'scheduled', 'scheduled_at' => now()->addMinutes(31)->toIso8601String()]);
        $this->travel(40)->minutes();
        $this->actingAsUser($this->rider);
        $this->api()->postJson('/api/v1/rider/rides', ['quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'x'])
            ->assertStatus(422)->assertJsonPath('error_code', 'schedule_time_passed');

        config(['ridex.ride.max_scheduled_per_rider' => 2]);
        $this->bookLater(now()->addHours(2)->toIso8601String())->assertCreated();
        $this->bookLater(now()->addHours(3)->toIso8601String())->assertCreated();
        $this->bookLater(now()->addHours(4)->toIso8601String())->assertStatus(422)->assertJsonPath('error_code', 'too_many_scheduled');
    }

    public function test_an_overdue_scheduled_ride_is_cancelled_instead_of_sent_late(): void
    {
        config(['ridex.dispatch.scheduled_expire_minutes' => 60]);
        $this->onlineDriver(1);
        $this->bookLater(now()->addHours(1)->toIso8601String())->assertCreated();
        $ride = Ride::sole();

        $this->travel(3)->hours();
        $this->artisan('ridex:dispatch-tick')->expectsOutputToContain('cancelled 1 overdue')->assertSuccessful();

        $ride->refresh();
        $this->assertSame([RideStatus::Cancelled, 'system'], [$ride->status, $ride->cancelled_by->value]);
        $this->assertSame(0.0, (float) $ride->cancellation_fee);
        $this->assertSame(0, $ride->requests()->count());
    }

    public function test_releasing_never_undoes_a_cancellation_made_at_the_same_moment(): void
    {
        $this->bookLater(now()->addHours(1)->toIso8601String())->assertCreated();
        $stale = Ride::sole();
        $this->api()->postJson("/api/v1/rider/rides/{$stale->uuid}/cancel")->assertOk();

        app(RideService::class)->releaseScheduled($stale); // the scheduler still held the old copy

        $this->assertSame(RideStatus::Cancelled, $stale->fresh()->status);
    }
}
