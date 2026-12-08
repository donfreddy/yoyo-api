<?php

namespace Tests\Feature\Support;

use App\Models\Ride;
use App\Models\SupportTicket;
use App\Models\User;
use Tests\Feature\Ride\RideTestCase;

class SupportTest extends RideTestCase
{
    private const TICKET = ['category' => 'fare_dispute', 'subject' => 'Charged too much', 'description' => 'The fare was higher than quoted.'];

    public function test_users_open_tickets_and_follow_the_thread(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->completeRide($driver);
        $this->actingAsUser($this->rider);

        $this->api()->postJson('/api/v1/support-tickets', self::TICKET)->assertUnprocessable()->assertJsonValidationErrors('ride_uuid');
        $id = $this->api()->postJson('/api/v1/support-tickets', self::TICKET + ['ride_uuid' => $ride->uuid, 'disputed_amount' => 3.5])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.ride.uuid', $ride->uuid)
            ->assertJsonPath('data.disputed_amount', 3.5)
            ->json('data.id');
        $this->assertDatabaseHas('support_tickets', ['id' => $id, 'priority' => 'high']);

        $this->api()->postJson("/api/v1/support-tickets/{$id}/reply", ['message' => 'Any update?'])
            ->assertOk()
            ->assertJsonPath('data.replies.0.message', 'Any update?')
            ->assertJsonPath('data.replies.0.is_mine', true);
        $this->api()->getJson('/api/v1/support-tickets')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.total', 1);

        // Safety reports from drivers go to the top of the queue.
        $this->actingAsDriver($driver);
        $this->api()->postJson('/api/v1/support-tickets', ['category' => 'safety', 'subject' => 'Rider was aggressive', 'description' => 'Details...', 'ride_uuid' => $ride->uuid])
            ->assertCreated();
        $this->assertDatabaseHas('support_tickets', ['user_id' => $driver->user_id, 'ride_id' => $ride->id, 'priority' => 'urgent']);
        $this->api()->getJson("/api/v1/support-tickets/{$id}")->assertNotFound();

        // Someone else's ride cannot be attached.
        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000002', 'name' => 'Other']));
        $this->api()->postJson('/api/v1/support-tickets', self::TICKET + ['ride_uuid' => $ride->uuid])->assertNotFound();

        SupportTicket::whereKey($id)->update(['status' => 'closed']);
        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/support-tickets/{$id}/reply", ['message' => 'Hello?'])->assertStatus(409)->assertJsonPath('error_code', 'ticket_closed');
        $this->api()->getJson("/api/v1/support-tickets/{$id}")->assertJsonPath('data.can_reply', false);
    }

    public function test_lost_items_go_from_rider_to_driver_and_back(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->completeRide($driver);
        $this->actingAsUser($this->rider);

        $id = $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/lost-items", ['item_name' => 'Black umbrella', 'description' => 'Back seat'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'reported')
            ->assertJsonPath('data.contact_phone', '+15550000001')
            ->json('data.id');
        $this->assertContains('lost_item.reported', $driver->user->notifications()->get()->pluck('data.type'));

        $this->actingAsDriver($driver);
        $this->api()->getJson('/api/v1/driver/lost-items')->assertOk()->assertJsonPath('data.0.item_name', 'Black umbrella')->assertJsonPath('data.0.ride.uuid', $ride->uuid);
        $this->api()->putJson("/api/v1/driver/lost-items/{$id}", ['status' => 'closed'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->api()->putJson("/api/v1/driver/lost-items/{$id}", ['status' => 'found', 'response' => 'Found it, call me'])->assertOk()->assertJsonPath('data.status', 'found');

        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/rider/lost-items')->assertOk()->assertJsonPath('data.0.driver_response', 'Found it, call me');
        $this->assertContains('lost_item.found', $this->rider->notifications()->get()->pluck('data.type'));

        $this->actingAsDriver($this->onlineDriver(2));
        $this->api()->putJson("/api/v1/driver/lost-items/{$id}", ['status' => 'returned'])->assertNotFound();

        Ride::whereKey($ride->id)->update(['completed_at' => now()->subDays(15)]);
        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/lost-items", ['item_name' => 'Keys'])->assertUnprocessable()->assertJsonPath('error_code', 'report_window_closed');
    }

    public function test_lost_items_need_a_completed_trip_of_the_rider(): void
    {
        $ride = $this->book(); // never completed
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/lost-items", ['item_name' => 'Phone'])->assertStatus(409)->assertJsonPath('error_code', 'ride_not_completed');

        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000002', 'name' => 'Other']));
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/lost-items", ['item_name' => 'Phone'])->assertNotFound();
    }
}
