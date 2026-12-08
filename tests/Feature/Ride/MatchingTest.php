<?php

namespace Tests\Feature\Ride;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Driver;
use App\Models\Ride;
use Database\Seeders\AdminRolePermissionSeeder;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

class MatchingTest extends RideTestCase
{
    private const IDEMPOTENCY_KEY = 'booking-7f3a';

    /** A driver $kmNorth of the pickup with the given rating and acceptance record. */
    private function driverWith(float $kmNorth, float $rating, int $offers, int $accepted): Driver
    {
        $driver = $this->onlineDriver($kmNorth);
        $driver->forceFill(['total_requests' => $offers, 'accepted_requests' => $accepted])->save();
        $driver->user->forceFill(['rating' => $rating])->save();

        return $driver->fresh();
    }

    private function bookWithKey(string $quoteId): TestResponse
    {
        return $this->api()->withHeader('Idempotency-Key', self::IDEMPOTENCY_KEY)->postJson('/api/v1/rider/rides', [
            'quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'Times Square', 'drop_address' => 'Wall St',
        ]);
    }

    public function test_a_retried_booking_with_the_same_key_returns_the_ride_it_already_booked(): void
    {
        $driver = $this->onlineDriver(1);
        $quoteId = $this->quote();

        $uuid = $this->bookWithKey($quoteId)->assertCreated()->json('data.uuid');
        // The retry (a lost response, a double tap) books nothing new and offers nothing twice.
        $this->bookWithKey($quoteId)->assertOk()->assertJsonPath('data.uuid', $uuid);

        $this->assertSame(1, Ride::count());
        $this->assertSame(1, $driver->fresh()->total_requests);
    }

    public function test_a_used_quote_cannot_book_a_second_ride_without_a_key(): void
    {
        $quoteId = $this->quote(['ride_type' => 'scheduled', 'scheduled_at' => now()->addHours(2)->toIso8601String()]);
        $booking = ['quote_id' => $quoteId, 'payment_method' => 'cash', 'pickup_address' => 'Times Square'];

        $this->api()->postJson('/api/v1/rider/rides', $booking)->assertCreated();
        // Rides for later skip the one-ride-in-progress rule, so the used quote is what stops the duplicate.
        $this->api()->postJson('/api/v1/rider/rides', $booking)->assertStatus(422)->assertJsonPath('error_code', 'quote_expired');
        $this->assertSame(1, Ride::count());
    }

    public function test_the_default_ranking_still_offers_the_nearest_driver(): void
    {
        $near = $this->driverWith(1, 2.0, 10, 1);
        $this->driverWith(2, 5.0, 10, 10);

        $offer = $this->book()->requests()->sole();

        $this->assertSame([$near->id, null], [$offer->driver_id, $offer->score]);
    }

    public function test_scored_matching_weighs_rating_and_acceptance_and_explains_the_offer(): void
    {
        config(['ridex.dispatch.ranking' => 'scored']);
        $this->driverWith(1, 2.0, 10, 1);
        $reliable = $this->driverWith(2, 5.0, 10, 10);

        $ride = $this->book();
        $offer = $ride->requests()->sole();

        // 5 km radius, weights 50/20/15/15: 0.6 × 50 + 1 × 20 + 1 × 15 + 1 × 15 = 80, ahead of the nearer driver's 67.5.
        $this->assertSame($reliable->id, $offer->driver_id);
        $this->assertSame(80.0, $offer->score);
        $this->assertSame(['distance' => 0.6, 'idle' => 1, 'rating' => 1, 'acceptance' => 1], $offer->score_factors);

        $this->seed(AdminRolePermissionSeeder::class);
        $admin = Admin::create(['admin_role_id' => AdminRole::where('slug', AdminRole::SUPER_ADMIN)->value('id'), 'name' => 'Boss',
            'email' => 'boss@test.local', 'password' => 'secret-pass-1', 'is_active' => true]);
        $this->withoutVite()->actingAs($admin->fresh(), 'admin')->get(route('admin.rides.show', $ride))->assertOk()->assertSee('Score')->assertSee('Rating 1');
    }

    public function test_dispatch_decisions_are_logged_only_when_switched_on(): void
    {
        $this->onlineDriver(1);
        Log::spy();
        $this->book();
        Log::shouldNotHaveReceived('channel');

        config(['ridex.dispatch.log_decisions' => true]);
        Log::shouldReceive('channel')->with('dispatch')->andReturnSelf();
        Ride::query()->update(['status' => 'cancelled']);
        $this->onlineDriver(1);
        $ride = $this->book();

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === "{$ride->booking_number} offer" && count($context['offered']) === 1);
    }
}
