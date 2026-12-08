<?php

namespace Tests\Feature\Notification;

use App\Enums\CancelledBy;
use App\Jobs\SendPushNotification;
use App\Listeners\PublishChatActivity;
use App\Listeners\PublishRideOffer;
use App\Listeners\PublishRideStatus;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Notifications\RideStatusUpdate;
use App\Services\Notification\PushMessage;
use App\Services\Notification\PushService;
use App\Services\Realtime\FirebaseCredentials;
use App\Services\Ride\RideService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Ride\RideTestCase;

class PushNotificationTest extends RideTestCase
{
    private Driver $driver;

    /** RSA key shared by the class (generation is slow). */
    private static ?string $privateKey = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->onlineDriver(1);
        $this->rider->forceFill(['fcm_token' => 'rider-device-token'])->save();
        $this->driver->user->forceFill(['fcm_token' => 'driver-device-token'])->save();
    }

    private function configureFirebase(): void
    {
        if (self::$privateKey === null) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), self::$privateKey);
        }
        config(['services.firebase.project_id' => 'ridex-test']);
        app(FirebaseCredentials::class)->save([
            'type' => 'service_account', 'project_id' => 'ridex-test', 'private_key_id' => 'key1',
            'private_key' => self::$privateKey, 'client_email' => 'fcm@ridex-test.iam.gserviceaccount.com',
        ]);
    }

    public function test_ride_events_push_to_rider_and_driver(): void
    {
        $ride = $this->acceptRide($this->driver);

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->driver->user) && $job->message->data['type'] === 'ride.offer' && $job->message->urgent);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->rider)
            && $job->message->data['type'] === 'ride.accepted'
            && $job->message->data['ride_uuid'] === $ride->uuid);
        $this->assertSame(0, $this->rider->notifications()->count()); // transient: push only

        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel")->assertOk();
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->driver->user)
            && $job->message->data['type'] === 'ride.cancelled'
            && $job->message->body === "The rider cancelled ride {$ride->booking_number}.");
    }

    public function test_ride_pushes_and_live_updates_skip_ahead_of_bulk_work(): void
    {
        $ride = $this->acceptRide($this->driver);
        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'I am outside'])->assertCreated();
        SendPushNotification::dispatch($this->rider, new PushMessage('Weekend offer', '20% off', ['type' => 'campaign.message']));

        foreach (['ride.offer', 'ride.accepted', 'chat.message'] as $type) {
            Queue::assertPushedOn('notifications', SendPushNotification::class, fn ($job) => $job->message->data['type'] === $type);
        }
        foreach ([PublishRideOffer::class, PublishRideStatus::class, PublishChatActivity::class] as $listener) {
            Queue::assertPushedOn('notifications', CallQueuedListener::class, fn ($job) => $job->class === $listener);
        }
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->message->title === 'Weekend offer' && $job->queue === null);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->message->data['type'] === 'chat.message' && $job->message->urgent);
    }

    public function test_the_rider_is_told_at_once_when_their_driver_cancels(): void
    {
        $ride = $this->acceptRide($this->driver);

        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/cancel", ['reason' => 'Flat tyre'])->assertOk();

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->rider)
            && $job->message->data['type'] === 'ride.searching'
            && $job->message->title === 'Your driver cancelled'
            && $job->message->urgent);
    }

    public function test_a_driver_is_not_told_the_rider_cancelled_when_support_did(): void
    {
        $ride = $this->acceptRide($this->driver);

        app(RideService::class)->cancel($ride, CancelledBy::Admin, null, 'Duplicate booking', 0.0);

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->driver->user)
            && $job->message->data['type'] === 'ride.cancelled'
            && $job->message->body === "Ride {$ride->booking_number} was cancelled.");
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->rider) && $job->message->data['type'] === 'ride.cancelled');
    }

    public function test_riders_can_mute_ride_update_pushes_but_keep_receipts_in_the_inbox(): void
    {
        $this->rider->forceFill(['notification_preferences' => ['ride_updates' => false]])->save();

        $ride = $this->completeRide($this->driver);

        Queue::assertNotPushed(SendPushNotification::class, fn ($job) => $job->user->is($this->rider));
        $this->assertSame(1, $this->rider->notifications()->count());
        $this->assertSame('ride.completed', $this->rider->notifications()->first()->data['type']);

        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.data.ride_uuid', $ride->uuid);
        $this->api()->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 1);
        $id = $this->rider->notifications()->first()->id;
        $this->api()->postJson("/api/v1/notifications/{$id}/read")->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->api()->postJson('/api/v1/notifications/read-all')->assertOk();
    }

    public function test_fcm_delivery_and_unregistered_tokens_are_dropped(): void
    {
        $this->configureFirebase();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['name' => 'projects/ridex-test/messages/1'])
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404),
        ]);
        $message = (new RideStatusUpdate($this->completeRide($this->driver)))->toPush($this->rider);

        (new SendPushNotification($this->rider, $message))->handle(app(PushService::class));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/ridex-test/messages:send'
            && $r['message']['token'] === 'rider-device-token'
            && $r['message']['data']['type'] === 'ride.completed'
            && $r->hasHeader('Authorization', 'Bearer ya29.token'));
        $this->assertSame('rider-device-token', $this->rider->fresh()->fcm_token);

        (new SendPushNotification($this->rider, $message))->handle(app(PushService::class));
        $this->assertNull($this->rider->fresh()->fcm_token);
    }

    public function test_document_expiry_reminders_are_sent_once_before_and_once_after(): void
    {
        $user = $this->driver->user;
        $expiring = DriverDocument::create(['driver_id' => $this->driver->id, 'document_type' => 'driving_license', 'file_front' => 'x.jpg', 'status' => 'approved', 'expires_at' => today()->addDays(10)]);
        $superseded = DriverDocument::create(['driver_id' => $this->driver->id, 'document_type' => 'national_id', 'file_front' => 'x.jpg', 'status' => 'approved', 'expires_at' => today()->addDays(5)]);
        DriverDocument::create(['driver_id' => $this->driver->id, 'document_type' => 'national_id', 'file_front' => 'y.jpg', 'status' => 'pending', 'expires_at' => today()->addYears(5)]);

        $this->artisan('ridex:remind-expiring-documents')->assertSuccessful();
        $this->artisan('ridex:remind-expiring-documents')->assertSuccessful();

        $this->assertSame(['document.expiring'], $user->notifications()->get()->pluck('data.type')->all());
        $this->assertNull($superseded->fresh()->expiry_reminder_sent_at);

        $this->travelTo(today()->addDays(11)->setTime(9, 0));
        $this->artisan('ridex:remind-expiring-documents')->assertSuccessful();
        $this->assertSame(['document.expired', 'document.expiring'], $user->notifications()->latest()->get()->pluck('data.type')->all());
    }
}
