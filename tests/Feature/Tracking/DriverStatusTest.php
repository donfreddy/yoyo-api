<?php

namespace Tests\Feature\Tracking;

use App\Enums\DocumentType;
use App\Models\Driver;
use App\Models\SurgeSetting;
use Tests\Feature\Ride\RideTestCase;

class DriverStatusTest extends RideTestCase
{
    /** Online driver with a complete, approved KYC file. */
    private function verifiedDriver(float $kmNorth = 1, bool $online = false): Driver
    {
        $driver = $this->onlineDriver($kmNorth, ['is_online' => $online]);
        $driver->user->update(['name' => 'Dee']);
        $driver->update(['city_id' => $this->city->id]);
        foreach (DocumentType::requiredForDriver() as $type) {
            $driver->documents()->create(['document_type' => $type, 'file_front' => 'x.png', 'status' => 'approved', 'expires_at' => $type->expires() ? now()->addYear() : null]);
        }
        foreach (DocumentType::requiredForVehicle() as $type) {
            $driver->documents()->create(['document_type' => $type, 'vehicle_id' => $driver->current_vehicle_id, 'file_front' => 'x.png', 'status' => 'approved', 'expires_at' => now()->addYear()]);
        }

        return $driver->fresh();
    }

    public function test_go_online_and_offline_track_sessions(): void
    {
        $driver = $this->verifiedDriver();
        // Midday in the driver's city, so the 45 minutes never cross into the next local day.
        $this->travelTo(today($driver->timezone())->setTime(12, 0));
        $this->actingAsDriver($driver);

        $this->api()->postJson('/api/v1/driver/status', ['online' => true])->assertOk()->assertJsonPath('data.is_online', true);
        $this->assertSame(1, $driver->onlineSessions()->whereNull('ended_at')->count());

        $this->travel(45)->minutes();
        $this->api()->getJson('/api/v1/driver/home')->assertOk()->assertJsonPath('data.online_minutes_today', 45);

        $this->api()->postJson('/api/v1/driver/status', ['online' => false])->assertOk()->assertJsonPath('data.is_online', false);
        $this->assertSame(0, $driver->onlineSessions()->whereNull('ended_at')->count());
    }

    public function test_expired_document_blocks_going_online(): void
    {
        $driver = $this->verifiedDriver();
        $driver->documents()->where('document_type', 'insurance')->update(['expires_at' => now()->subDay()]);
        $this->actingAsDriver($driver);

        $this->api()->postJson('/api/v1/driver/status', ['online' => true])
            ->assertStatus(422)->assertJsonPath('error_code', 'cannot_go_online')
            ->assertJsonFragment(['Insurance for P'.substr($driver->currentVehicle->plate_number, 1).' is not approved.']);
    }

    public function test_cash_debt_blocks_going_online(): void
    {
        $driver = $this->verifiedDriver();
        $driver->user->forceFill(['wallet_balance' => -100])->save();
        $this->actingAsDriver($driver);

        $this->api()->postJson('/api/v1/driver/status', ['online' => true])->assertStatus(422)->assertJsonPath('error_code', 'cannot_go_online');
    }

    public function test_going_offline_hands_open_offers_to_the_next_driver(): void
    {
        $first = $this->verifiedDriver(1, online: true);
        $second = $this->verifiedDriver(2, online: true);
        $ride = $this->book();
        $this->assertSame([$first->id], $ride->requests()->pending()->pluck('driver_id')->all());

        $this->actingAsDriver($first);
        $this->api()->postJson('/api/v1/driver/status', ['online' => false])->assertOk();

        $this->assertSame([$second->id], $ride->requests()->pending()->pluck('driver_id')->all());
    }

    public function test_cannot_go_offline_during_a_trip(): void
    {
        $driver = $this->verifiedDriver(online: true);
        $driver->update(['is_on_trip' => true]);
        $this->actingAsDriver($driver);

        $this->api()->postJson('/api/v1/driver/status', ['online' => false])->assertStatus(409)->assertJsonPath('error_code', 'on_trip');
    }

    public function test_home_shows_pending_offer_and_today_stats(): void
    {
        config(['ridex.wallet.driver_min_balance' => -25]);
        $driver = $this->verifiedDriver(online: true);
        $this->book();
        $this->actingAsDriver($driver);

        $this->api()->getJson('/api/v1/driver/home')
            ->assertOk()
            ->assertJsonPath('data.is_online', true)
            ->assertJsonPath('data.today.trips', 0)
            ->assertJsonPath('data.pending_offer.ride.pickup.address', 'Times Square')
            ->assertJsonPath('data.wallet.balance', 0)
            ->assertJsonPath('data.wallet.min_balance', -25)
            ->assertJsonPath('data.location_interval_seconds', 5);
    }

    public function test_heatmap_bins_recent_requests_and_lists_surging_zones(): void
    {
        $driver = $this->verifiedDriver(online: true);
        $driver->update(['city_id' => $this->city->id]);
        $this->book();
        SurgeSetting::create(['name' => 'Always', 'type' => 'peak_hour', 'multiplier' => 1.5, 'zone_id' => $this->zone->id, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'start_time' => '00:00:00', 'end_time' => '23:59:59']);
        $this->actingAsDriver($driver);

        $this->api()->getJson('/api/v1/driver/heatmap')
            ->assertOk()
            ->assertJsonPath('data.cells.0.requests', 1)
            ->assertJsonPath('data.cells.0.lat', 40.76)
            ->assertJsonPath('data.surge_zones.0.multiplier', 1.5);
    }
}
