<?php

namespace Tests\Feature\Admin;

use App\Enums\LostItemStatus;
use App\Enums\RideStatus;
use App\Enums\SosStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\ChatMessage;
use App\Models\LostItem;
use App\Models\Rating;
use App\Models\Ride;
use App\Models\SosAlert;
use App\Models\User;
use App\Services\Support\SupportTicketService;

class SupportAdminTest extends AdminTestCase
{
    private Ride $ride;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ride = $this->createRide(['status' => RideStatus::Completed, 'completed_at' => now()]);
        $this->rider = $this->ride->rider;
    }

    public function test_sos_queue_is_acknowledged_then_closed(): void
    {
        $alert = SosAlert::create(['user_id' => $this->rider->id, 'ride_id' => $this->ride->id, 'lat' => 40.75, 'lng' => -73.98, 'status' => SosStatus::Active]);
        $this->rider->emergencyContacts()->create(['name' => 'Mom', 'country_code' => '+1', 'phone' => '5550000099']);
        $admin = $this->actingAsAdmin('support');

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('1 SOS alert needs attention');
        $this->get(route('admin.sos.index'))->assertOk()
            ->assertSee('Rita Rider')
            ->assertSee('+15550000099')
            ->assertSee('https://maps.google.com/?q=40.75,-73.98', false)
            ->assertSee('Acknowledge');

        $this->post(route('admin.sos.acknowledge', $alert))->assertSessionHas('success');
        $this->assertSame(SosStatus::Acknowledged, $alert->fresh()->status);
        $this->assertSame($admin->id, $alert->fresh()->handled_by);
        $this->get(route('admin.dashboard'))->assertDontSee('SOS alert needs attention');

        $this->post(route('admin.sos.close', $alert), ['outcome' => 'active'])->assertSessionHasErrors('outcome');
        $this->post(route('admin.sos.close', $alert), ['outcome' => 'false_alarm', 'notes' => 'Pocket dial'])->assertSessionHas('success');
        $this->assertSame(SosStatus::FalseAlarm, $alert->fresh()->status);
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'sos_closed', 'causer_id' => $admin->id]);
        $this->post(route('admin.sos.acknowledge', $alert))->assertSessionHas('error'); // already closed

        $this->get(route('admin.sos.index'))->assertDontSee('Rita Rider');
        $this->get(route('admin.sos.index', ['status' => 'false_alarm']))->assertSee('Pocket dial');
    }

    public function test_help_desk_replies_assigns_and_resolves_tickets(): void
    {
        $tickets = app(SupportTicketService::class);
        $ticket = $tickets->open($this->rider, ['category' => 'fare_dispute', 'subject' => 'Charged twice', 'description' => 'Please refund', 'disputed_amount' => 5], $this->ride);
        $tickets->open($this->rider, ['category' => 'account', 'subject' => 'Change my email', 'description' => 'New address']);
        $admin = $this->actingAsAdmin('support');

        $this->get(route('admin.tickets.index'))->assertOk()->assertSeeInOrder(['Charged twice', 'Change my email']); // high priority first
        $this->get(route('admin.tickets.index', ['search' => 'email']))->assertSee('Change my email')->assertDontSee('Charged twice');
        $this->get(route('admin.tickets.show', $ticket))->assertOk()->assertSee('Please refund')->assertSee($this->ride->booking_number);

        $this->post(route('admin.tickets.reply', $ticket), ['message' => 'Refund on its way'])->assertSessionHas('success');
        $ticket->refresh();
        $this->assertSame(TicketStatus::AwaitingReply, $ticket->status);
        $this->assertSame($admin->id, $ticket->assigned_to);
        $this->assertSame(['support.awaiting_reply'], $this->rider->notifications()->get()->pluck('data.type')->all());

        $this->put(route('admin.tickets.assign', $ticket), ['priority' => 'urgent', 'assigned_to' => ''])->assertSessionHas('success');
        $this->assertSame(TicketPriority::Urgent, $ticket->fresh()->priority);
        $this->assertNull($ticket->fresh()->assigned_to);

        $this->put(route('admin.tickets.status', $ticket), ['status' => 'resolved'])->assertSessionHas('success');
        $this->assertNotNull($ticket->fresh()->resolved_at);
        $this->put(route('admin.tickets.status', $ticket), ['status' => 'closed'])->assertSessionHas('success');
        $this->assertSame(2, $this->rider->notifications()->count()); // resolved once, not again on close
        $this->post(route('admin.tickets.reply', $ticket), ['message' => 'One more thing'])->assertSessionHas('error');
    }

    public function test_lost_and_found_cases_are_followed_up(): void
    {
        $item = LostItem::create(['ride_id' => $this->ride->id, 'rider_id' => $this->rider->id, 'item_name' => 'Black umbrella', 'contact_phone' => '+15550001234', 'status' => LostItemStatus::Reported]);
        $this->actingAsAdmin('support');

        $this->get(route('admin.lost-items.index'))->assertOk()->assertSee('Black umbrella');
        $this->put(route('admin.lost-items.update', $item), ['status' => 'returned', 'admin_notes' => 'Picked up at the office'])->assertSessionHas('success');
        $this->assertSame(LostItemStatus::Returned, $item->fresh()->status);
        $this->assertNotNull($item->fresh()->resolved_at);
        $this->assertSame(['lost_item.returned'], $this->rider->notifications()->get()->pluck('data.type')->all());

        $this->get(route('admin.lost-items.index'))->assertDontSee('Black umbrella');
        $this->get(route('admin.lost-items.index', ['status' => 'returned']))->assertSee('Picked up at the office');
    }

    public function test_dashboard_shows_the_support_queues_to_those_who_handle_them(): void
    {
        app(SupportTicketService::class)->open($this->rider, ['category' => 'safety', 'subject' => 'Driver was speeding', 'description' => 'Very fast'], $this->ride);
        LostItem::create(['ride_id' => $this->ride->id, 'rider_id' => $this->rider->id, 'item_name' => 'Black umbrella', 'status' => LostItemStatus::Found]);

        $this->actingAsAdmin('support');
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Support tickets')->assertSee('Driver was speeding')->assertSee('Urgent')
            ->assertSee('Lost &amp; Found', false)->assertSee('Black umbrella')->assertSee('Found, to return');

        $this->actingAsAdmin('finance');
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Driver was speeding')->assertDontSee('Black umbrella');
        $this->get(route('admin.tickets.index'))->assertForbidden();
        $this->get(route('admin.sos.index'))->assertForbidden();
        $this->get(route('admin.lost-items.index'))->assertForbidden();
    }

    public function test_ride_page_shows_ratings_chat_and_related_cases(): void
    {
        $driverUser = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550002222', 'name' => 'Dan Driver']);
        $this->ride->update(['driver_id' => $driverUser->driver()->create(['approval_status' => 'approved'])->id]);
        Rating::create(['ride_id' => $this->ride->id, 'rater_id' => $this->rider->id, 'ratee_id' => $driverUser->id, 'rater_type' => Rating::RATER_RIDER, 'rating' => 4, 'review' => 'Great music', 'tags' => ['clean_car']]);
        ChatMessage::create(['ride_id' => $this->ride->id, 'sender_id' => $this->rider->id, 'receiver_id' => $driverUser->id, 'type' => 'text', 'message' => 'At the gate']);
        SosAlert::create(['user_id' => $this->rider->id, 'ride_id' => $this->ride->id, 'status' => SosStatus::Resolved]);
        $this->actingAsAdmin();

        $this->get(route('admin.rides.show', $this->ride))->assertOk()
            ->assertSee('Rider → driver')->assertSee('Great music')->assertSee('Clean car')
            ->assertSee('At the gate')
            ->assertSee('Safety & support');
    }
}
