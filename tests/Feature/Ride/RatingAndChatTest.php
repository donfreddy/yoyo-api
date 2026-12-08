<?php

namespace Tests\Feature\Ride;

use App\Jobs\SendPushNotification;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

class RatingAndChatTest extends RideTestCase
{
    public function test_rider_and_driver_rate_each_other_once_after_the_trip(): void
    {
        $unfinished = $this->book(); // nobody online → never completed
        $this->api()->postJson("/api/v1/rider/rides/{$unfinished->uuid}/rate", ['rating' => 5])->assertStatus(409)->assertJsonPath('error_code', 'ride_not_completed');

        $driver = $this->onlineDriver(1);
        $ride = $this->completeRide($driver);
        $this->actingAsUser($this->rider);

        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertOk()->assertJsonPath('data.my_rating', null);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/rate", ['rating' => 4, 'tags' => ['polite']])->assertUnprocessable()->assertJsonValidationErrors('tags.0');
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/rate", ['rating' => 6])->assertUnprocessable()->assertJsonValidationErrors('rating');
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/rate", ['rating' => 4, 'review' => 'Smooth ride', 'tags' => ['safe_driving', 'clean_car']])
            ->assertCreated()
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.tags', ['safe_driving', 'clean_car']);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/rate", ['rating' => 1])->assertStatus(409)->assertJsonPath('error_code', 'already_rated');
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertJsonPath('data.my_rating.rating', 4)->assertJsonPath('data.my_rating.review', 'Smooth ride');
        $this->assertEquals(4, $driver->user->fresh()->rating);
        $this->assertSame(1, $driver->user->fresh()->total_ratings);

        $this->actingAsDriver($driver);
        $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")->assertJsonPath('data.my_rating', null); // the rider's rating is not the driver's
        $this->api()->postJson("/api/v1/driver/trips/{$ride->uuid}/rate", ['rating' => 3, 'tags' => ['polite']])->assertCreated();
        $this->assertEquals(3, $this->rider->fresh()->rating);

        // The average covers every trip.
        $this->api()->postJson("/api/v1/driver/trips/{$this->completeRide($driver)->uuid}/rate", ['rating' => 4])->assertCreated();
        $this->assertEquals(3.5, $this->rider->fresh()->rating);
        $this->assertSame(2, $this->rider->fresh()->total_ratings);

        // Only the two people on the ride can rate it.
        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000002', 'name' => 'Other']));
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/rate", ['rating' => 1])->assertNotFound();
    }

    public function test_rating_tags_are_served_per_app(): void
    {
        $this->api()->getJson('/api/v1/content/rating-tags?app=rider')->assertOk()->assertJsonPath('data.0', ['key' => 'safe_driving', 'label' => 'Safe driving']);
        $this->api()->getJson('/api/v1/content/rating-tags?app=driver')->assertOk()->assertJsonPath('data.0.key', 'polite');
        $this->api()->getJson('/api/v1/content/rating-tags')->assertUnprocessable();
    }

    public function test_rider_and_driver_chat_while_the_trip_is_on(): void
    {
        $driver = $this->onlineDriver(1);
        $driver->user->forceFill(['fcm_token' => 'driver-device'])->save();
        $ride = $this->acceptRide($driver);

        $this->actingAsUser($this->rider);
        $first = $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'I am at the main gate'])
            ->assertCreated()
            ->assertJsonPath('data.is_mine', true)
            ->json('data.id');
        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'Red jacket', 'type' => 'quick_reply'])->assertCreated();
        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'x', 'type' => 'location'])->assertUnprocessable();
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($driver->user) && $job->message->data['type'] === 'chat.message');

        $this->actingAsDriver($driver);
        $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")->assertJsonPath('data.unread_messages', 2);
        $this->api()->getJson("/api/v1/rides/{$ride->uuid}/chat")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.message', 'I am at the main gate')
            ->assertJsonPath('data.0.is_mine', false);
        $this->api()->getJson("/api/v1/rides/{$ride->uuid}/chat?after_id={$first}")->assertJsonCount(1, 'data');
        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat/read")->assertOk();
        $this->api()->getJson("/api/v1/driver/trips/{$ride->uuid}")->assertJsonPath('data.unread_messages', 0);
        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'Coming!'])->assertCreated();

        $this->actingAsUser($this->rider);
        $this->api()->getJson("/api/v1/rider/rides/{$ride->uuid}")->assertJsonPath('data.unread_messages', 1);

        $this->actingAsUser(User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000002', 'name' => 'Other']));
        $this->api()->getJson("/api/v1/rides/{$ride->uuid}/chat")->assertForbidden()->assertJsonPath('error_code', 'not_participant');

        // Closed once the ride ends; the history stays readable.
        $this->actingAsUser($this->rider);
        $this->api()->postJson("/api/v1/rider/rides/{$ride->uuid}/cancel")->assertOk();
        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'Hello?'])->assertStatus(409)->assertJsonPath('error_code', 'chat_closed');
        $this->api()->getJson("/api/v1/rides/{$ride->uuid}/chat")->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_chat_can_be_switched_off(): void
    {
        config(['ridex.features.in_app_chat' => false]);
        $ride = $this->acceptRide($this->onlineDriver(1));
        $this->actingAsUser($this->rider);

        $this->api()->postJson("/api/v1/rides/{$ride->uuid}/chat", ['message' => 'Hi'])->assertForbidden()->assertJsonPath('error_code', 'chat_disabled');
    }
}
