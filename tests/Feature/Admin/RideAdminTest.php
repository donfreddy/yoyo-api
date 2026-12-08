<?php

namespace Tests\Feature\Admin;

use App\Enums\RideStatus;
use App\Models\Ride;
use App\Models\User;

class RideAdminTest extends AdminTestCase
{
    private Ride $ride;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ride = $this->createRide();
        $this->ride->statusLogs()->create(['to_status' => 'searching', 'note' => 'Booked']);
    }

    public function test_index_filters_and_show(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.rides.index'))->assertOk()->assertSee($this->ride->booking_number);
        $this->get(route('admin.rides.index', ['search' => 'Rita']))->assertOk()->assertSee($this->ride->booking_number);
        $this->get(route('admin.rides.index', ['status' => 'completed']))->assertOk()->assertDontSee($this->ride->booking_number);
        $this->get(route('admin.rides.show', $this->ride))->assertOk()->assertSee('Times Square')->assertSee('Dispatch log');
    }

    public function test_admin_cancels_without_fee(): void
    {
        $admin = $this->actingAsAdmin();

        $this->post(route('admin.rides.cancel', $this->ride), ['reason' => 'Duplicate booking'])->assertSessionHas('success');

        $ride = $this->ride->fresh();
        $this->assertSame(RideStatus::Cancelled, $ride->status);
        $this->assertSame('admin', $ride->cancelled_by->value);
        $this->assertEquals(0, $ride->cancellation_fee);
        $this->assertDatabaseHas('ride_status_logs', ['ride_id' => $ride->id, 'to_status' => 'cancelled', 'actor_type' => 'admin', 'actor_id' => $admin->id]);

        // Already final: a second cancel is refused with a flash message, not an error page.
        $this->post(route('admin.rides.cancel', $this->ride), ['reason' => 'Again please'])->assertSessionHas('error');
    }

    public function test_live_map_page_and_data(): void
    {
        $this->actingAsAdmin();

        $online = ['is_online' => true, 'current_lat' => 40.75, 'current_lng' => -73.98, 'location_updated_at' => now()];
        foreach ([
            ['approved', $online],                                                  // available
            ['approved', ['is_on_trip' => true] + $online],                         // on a trip
            ['approved', ['location_updated_at' => now()->subHour()] + $online],    // no recent GPS
            ['approved', ['is_online' => false] + $online],                         // offline: not shown
            ['under_review', $online],                                               // not approved: not shown
        ] as $i => [$approval, $state]) {
            $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => "555000400{$i}", 'name' => "Driver {$i}"]);
            $user->driver()->create(['approval_status' => $approval])->forceFill($state)->save();
        }

        config(['ridex.map.tile_url' => 'https://tiles.example.test/{z}/{x}/{y}.png']);
        $this->get(route('admin.live-map'))->assertOk()->assertSee('live-map', false)
            ->assertSee('data-tile-url="https://tiles.example.test/{z}/{x}/{y}.png"', false)
            ->assertSee('data-countdown', false)
            ->assertSee('data-next-label="Next update in :s s"', false);
        $this->getJson(route('admin.live-map.data'))
            ->assertOk()
            ->assertJsonPath('counts', ['free' => 1, 'on_trip' => 1, 'stale' => 1, 'searching' => 1, 'rides' => 1])
            ->assertJsonCount(3, 'drivers')
            ->assertJsonPath('rides.0.booking_number', $this->ride->booking_number);
    }

    public function test_permissions(): void
    {
        $this->actingAsAdmin('finance'); // rides.view but not rides.cancel

        $this->get(route('admin.rides.show', $this->ride))->assertOk()->assertDontSee('Cancel ride');
        $this->post(route('admin.rides.cancel', $this->ride), ['reason' => 'Nope nope'])->assertForbidden();
    }
}
