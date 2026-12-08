<?php

namespace Tests\Feature\Safety;

use App\Enums\RideStatus;
use App\Events\RideStatusChanged;
use App\Jobs\SendSms;
use App\Listeners\ShareTripWithContacts;
use App\Models\SosAlert;
use App\Models\User;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Ride\RideTestCase;

class SafetyTest extends RideTestCase
{
    private const CONTACT_PHONE = '+15550000099';

    private function addContact(array $attributes = []): TestResponse
    {
        return $this->api()->postJson('/api/v1/rider/emergency-contacts', $attributes + [
            'name' => 'Mom', 'country_code' => '+1', 'phone' => '555 000-0099', 'relationship' => 'Mother',
        ]);
    }

    public function test_riders_manage_emergency_contacts_up_to_the_limit(): void
    {
        config(['ridex.safety.max_emergency_contacts' => 2]);
        $this->actingAsUser($this->rider);

        $id = $this->addContact()->assertCreated()
            ->assertJsonPath('data.phone', '5550000099')
            ->assertJsonPath('data.auto_share_trips', false)
            ->json('data.id');
        $this->addContact(['name' => 'Again'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->addContact(['name' => 'Dad', 'phone' => '5550000098', 'auto_share_trips' => true])->assertCreated();
        $this->addContact(['name' => 'Sis', 'phone' => '5550000097'])->assertUnprocessable()->assertJsonPath('error_code', 'contacts_limit');

        $this->api()->putJson("/api/v1/rider/emergency-contacts/{$id}", ['name' => 'Mum', 'country_code' => '+1', 'phone' => '5550000099', 'auto_share_trips' => true])
            ->assertOk()
            ->assertJsonPath('data.name', 'Mum')
            ->assertJsonPath('data.auto_share_trips', true);
        $this->api()->getJson('/api/v1/rider/emergency-contacts')->assertOk()->assertJsonCount(2, 'data');

        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000002', 'name' => 'Other']));
        $this->api()->deleteJson("/api/v1/rider/emergency-contacts/{$id}")->assertNotFound();
        $this->actingAsUser($this->rider);
        $this->api()->deleteJson("/api/v1/rider/emergency-contacts/{$id}")->assertOk();
        $this->assertSame(1, $this->rider->emergencyContacts()->count());
    }

    public function test_sos_alerts_the_safety_team_and_texts_contacts_the_live_trip(): void
    {
        $this->actingAsUser($this->rider);
        $this->addContact()->assertCreated();
        $ride = $this->acceptRide($this->onlineDriver(1));
        $this->actingAsUser($this->rider);

        $this->api()->postJson('/api/v1/sos', ['lat' => 40.75, 'lng' => -73.98])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('message', 'Our safety team and your emergency contacts have been alerted.');

        $alert = SosAlert::sole();
        $this->assertSame($ride->id, $alert->ride_id); // the active ride is attached automatically
        $shareToken = $ride->fresh()->share_token;
        Queue::assertPushed(SendSms::class, fn (SendSms $job) => $job->phone === self::CONTACT_PHONE && str_contains($job->message, route('trip-share', $shareToken)));

        // Pressing again updates the open alert instead of texting everyone again.
        $this->api()->postJson('/api/v1/sos', ['lat' => 40.76, 'lng' => -73.99])->assertCreated()->assertJsonPath('data.id', $alert->id);
        $this->assertSame(1, SosAlert::count());
        $this->assertEquals(40.76, $alert->fresh()->lat);
        Queue::assertPushed(SendSms::class, 1);
    }

    public function test_drivers_raise_sos_only_for_their_own_rides(): void
    {
        $driver = $this->onlineDriver(1);
        $ride = $this->acceptRide($driver);

        $this->actingAsDriver($this->onlineDriver(2));
        $this->api()->postJson('/api/v1/sos', ['ride_uuid' => $ride->uuid])->assertNotFound();

        $this->actingAsDriver($driver);
        $this->api()->postJson('/api/v1/sos', ['ride_uuid' => $ride->uuid])
            ->assertCreated()
            ->assertJsonPath('message', 'Our safety team has been alerted.');
        $this->assertDatabaseHas('sos_alerts', ['user_id' => $driver->user_id, 'ride_id' => $ride->id, 'lat' => null]);
        Queue::assertNotPushed(SendSms::class);
    }

    public function test_starting_a_trip_texts_the_live_link_to_auto_share_contacts(): void
    {
        $this->actingAsUser($this->rider);
        $this->addContact(['auto_share_trips' => true])->assertCreated();
        $this->addContact(['name' => 'Dad', 'phone' => '5550000098'])->assertCreated();
        $driver = $this->onlineDriver(1);
        $ride = $this->acceptRide($driver);
        $this->arriveAtPickup($driver, $ride);
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/start", ['otp' => $ride->otp])->assertOk();

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === ShareTripWithContacts::class);
        app(ShareTripWithContacts::class)->handle(new RideStatusChanged($ride->fresh(), RideStatus::Arrived));

        Queue::assertPushed(SendSms::class, 1); // only the contact with auto-share on
        Queue::assertPushed(SendSms::class, fn (SendSms $job) => $job->phone === self::CONTACT_PHONE && str_contains($job->message, $ride->fresh()->share_token));
    }
}
