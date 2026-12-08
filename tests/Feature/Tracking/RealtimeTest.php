<?php

namespace Tests\Feature\Tracking;

use App\Listeners\PublishRideStatus;
use App\Services\Dispatch\DispatchService;
use App\Services\Realtime\FirebaseService;
use App\Services\Realtime\RealtimePublisher;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Ride\RideTestCase;

class RealtimeTest extends RideTestCase
{
    private string $publicKey;

    private function configureFirebase(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatePem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        $path = storage_path('framework/testing-firebase.json');
        file_put_contents($path, json_encode(['client_email' => 'svc@ridex-test.iam.gserviceaccount.com', 'private_key' => $privatePem]));
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        config(['services.firebase.credentials' => $path, 'services.firebase.database_url' => 'https://ridex-test.firebaseio.com']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'ridex-test.firebaseio.com/*' => Http::response(['ok' => true]),
        ]);
    }

    public function test_unconfigured_firebase_is_a_silent_no_op(): void
    {
        Http::fake();
        $driver = $this->onlineDriver(1);
        $ride = $this->book();

        app(RealtimePublisher::class)->publishRide($ride);

        Http::assertNothingSent();
        $this->actingAsDriver($driver);
        $this->api()->postJson('/api/v1/realtime/token')->assertStatus(503)->assertJsonPath('error_code', 'realtime_unavailable');
    }

    public function test_ride_status_is_published_with_participants(): void
    {
        $this->configureFirebase();
        $driver = $this->onlineDriver(1);
        $ride = $this->book();
        app(DispatchService::class)->accept($ride->requests()->pending()->first(), $driver);

        app(RealtimePublisher::class)->publishRide($ride->fresh());

        Http::assertSent(fn ($r) => $r->method() === 'PATCH'
            && str_starts_with($r->url(), "https://ridex-test.firebaseio.com/rides/{$ride->uuid}.json?access_token=ya29.test")
            && $r['status'] === 'accepted'
            && $r['participants'] === ['user_'.$this->rider->id => true, 'user_'.$driver->user_id => true]
            && isset($r['driver']['eta_to_pickup_min']));
        // The accepted ride's offer node is removed for the driver.
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), "drivers/user_{$driver->user_id}/offers/{$ride->uuid}.json"));
    }

    public function test_booking_and_accept_write_the_ride_before_responding(): void
    {
        $this->configureFirebase();
        $driver = $this->onlineDriver(1);

        // The queue is faked (RideTestCase), so every write recorded here was made inside the request.
        $ride = $this->acceptRide($driver);

        $rideWrites = Http::recorded(fn ($r) => $r->method() === 'PATCH' && str_starts_with($r->url(), "https://ridex-test.firebaseio.com/rides/{$ride->uuid}.json"))
            ->map(fn (array $sent) => [$sent[0]['status'], array_keys($sent[0]['participants'])])->values()->all();
        $this->assertSame([
            ['searching', ['user_'.$this->rider->id]],
            ['accepted', ['user_'.$this->rider->id, 'user_'.$driver->user_id]],
        ], $rideWrites);
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE'); // withdrawing offers stays on the queue
    }

    public function test_other_changes_are_published_from_the_queue_only(): void
    {
        $this->configureFirebase();
        $driver = $this->onlineDriver(1);
        $ride = $this->acceptRide($driver);

        $this->arriveAtPickup($driver, $ride);

        Http::assertNotSent(fn ($r) => $r->method() === 'PATCH' && ($r->data()['status'] ?? null) === 'arrived');
        // Booking, accept and arrival each still get the queued full publish.
        $this->assertCount(3, Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === PublishRideStatus::class));
    }

    public function test_offer_is_published_to_the_driver_node(): void
    {
        $this->configureFirebase();
        $driver = $this->onlineDriver(1);
        $ride = $this->book();

        app(RealtimePublisher::class)->publishOffer($ride->requests()->first());

        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), "drivers/user_{$driver->user_id}/offers/{$ride->uuid}.json") && $r['request_id'] > 0);
    }

    public function test_custom_token_is_signed_by_the_service_account(): void
    {
        $this->configureFirebase();
        $this->actingAsUser($this->rider);

        $data = $this->api()->postJson('/api/v1/realtime/token')->assertOk()->json('data');

        $claims = JWT::decode($data['token'], new Key($this->publicKey, 'RS256'));
        $this->assertSame('user_'.$this->rider->id, $claims->uid);
        $this->assertSame('rider', $claims->claims->user_type);
        $this->assertSame(FirebaseService::uidFor($this->rider), $data['uid']);
        $this->assertSame('https://ridex-test.firebaseio.com', $data['database_url']);
    }

    public function test_firebase_errors_never_break_the_request(): void
    {
        $this->configureFirebase();
        Http::fake(['*' => Http::response('boom', 500)]);
        $ride = $this->book();

        app(RealtimePublisher::class)->publishRide($ride); // must not throw

        $this->assertTrue(true);
    }
}
