<?php

namespace Tests\Feature\Admin;

use App\Enums\PushCampaignStatus;
use App\Jobs\SendPushNotification;
use App\Models\City;
use App\Models\Country;
use App\Models\PushCampaign;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class PushCampaignAdminTest extends AdminTestCase
{
    private function user(string $type, string $phone, array $attributes = []): User
    {
        return User::create($attributes + ['user_type' => $type, 'name' => ucfirst($type).' '.$phone, 'country_code' => '+1', 'phone' => $phone, 'fcm_token' => "token-{$phone}"]);
    }

    private function zone(): Zone
    {
        $country = Country::create(['name' => 'Testland', 'iso2' => 'TL', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$']);
        $city = City::create(['country_id' => $country->id, 'name' => 'Test City', 'latitude' => 40.7, 'longitude' => -74]);

        return Zone::create(['city_id' => $city->id, 'name' => 'Downtown', 'coordinates' => [['lat' => 40, 'lng' => -75], ['lat' => 41, 'lng' => -75], ['lat' => 41, 'lng' => -73]]]);
    }

    public function test_a_campaign_reaches_its_audience_inbox_and_pushes_respect_preferences(): void
    {
        Queue::fake([SendPushNotification::class]);
        $rider = $this->user('rider', '5550001001');
        $mutedRider = $this->user('rider', '5550001002', ['notification_preferences' => ['promotions' => false]]);
        $this->user('rider', '5550001003', ['status' => 'suspended']);
        $driver = $this->user('driver', '5550001004');
        $this->actingAsAdmin();

        $this->post('/admin/push', ['title' => 'Weekend deal', 'body' => '20% off all rides this weekend.', 'audience' => 'riders', 'send_later' => 0])
            ->assertRedirect(route('admin.push.index'))->assertSessionHasNoErrors();

        $campaign = PushCampaign::sole();
        $this->assertSame(PushCampaignStatus::Sent, $campaign->status);
        $this->assertSame(2, $campaign->recipients_count);
        $this->assertNotNull($campaign->sent_at);
        $this->assertSame('campaign.message', $mutedRider->notifications()->sole()->data['type']);
        $this->assertSame('Weekend deal', $rider->notifications()->sole()->data['title']);
        $this->assertSame(0, $driver->notifications()->count());

        Queue::assertPushed(SendPushNotification::class, 1);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->user->is($rider) && $job->message->data['type'] === 'campaign.message');
        $this->get('/admin/push')->assertOk()->assertSee('Weekend deal')->assertSee(__('Sent'));
    }

    public function test_a_zone_campaign_reaches_drivers_based_there_and_riders_who_rode_there(): void
    {
        $zone = $this->zone();
        $localDriver = $this->user('driver', '5550002001');
        $localDriver->driver()->create(['approval_status' => 'approved', 'zone_id' => $zone->id]);
        $this->user('driver', '5550002002')->driver()->create(['approval_status' => 'approved']);
        $localRider = $this->createRide(['zone_id' => $zone->id])->rider;
        $this->user('rider', '5550002003');
        $this->actingAsAdmin();

        $this->post('/admin/push', ['title' => 'Road closure', 'body' => 'Main St is closed today.', 'audience' => 'all', 'zone_id' => $zone->id])->assertSessionHasNoErrors();

        $this->assertSame(2, PushCampaign::sole()->recipients_count);
        $this->assertSame(1, $localDriver->notifications()->count());
        $this->assertSame(1, $localRider->notifications()->count());
    }

    public function test_scheduled_campaigns_wait_for_the_scheduler_and_can_be_cancelled(): void
    {
        Storage::fake(config('ridex.uploads.disk'));
        $rider = $this->user('rider', '5550003001');
        $this->actingAsAdmin();

        $this->post('/admin/push', ['title' => 'Soon', 'body' => 'Later today.', 'audience' => 'all', 'send_later' => 1, 'scheduled_at' => now()->subMinute()->toDateTimeString()])
            ->assertSessionHasErrors('scheduled_at');
        $this->post('/admin/push', [
            'title' => 'Soon', 'body' => 'Later today.', 'audience' => 'all', 'send_later' => 1, 'scheduled_at' => now()->addHour()->toDateTimeString(),
            'image' => UploadedFile::fake()->image('offer.png', 1024, 512),
        ])->assertSessionHasNoErrors();
        $campaign = PushCampaign::sole();
        Storage::disk(config('ridex.uploads.disk'))->assertExists($campaign->image);

        $this->artisan('ridex:send-push-campaigns')->assertSuccessful();
        $this->assertSame(PushCampaignStatus::Scheduled, $campaign->fresh()->status);
        $this->assertSame(0, $rider->notifications()->count());

        $this->travel(61)->minutes();
        $this->artisan('ridex:send-push-campaigns')->expectsOutputToContain('Queued 1')->assertSuccessful();
        $this->assertSame(PushCampaignStatus::Sent, $campaign->fresh()->status);
        $this->assertSame(storage_url($campaign->image), $rider->notifications()->sole()->data['data']['image_url']);
        $this->delete(route('admin.push.destroy', $campaign))->assertSessionHas('error');

        $this->post('/admin/push', ['title' => 'Cancel me', 'body' => 'Never sent.', 'audience' => 'all', 'send_later' => 1, 'scheduled_at' => now()->addDay()->toDateTimeString()]);
        $scheduled = PushCampaign::where('title', 'Cancel me')->sole();
        $this->delete(route('admin.push.destroy', $scheduled))->assertRedirect(route('admin.push.index'));
        $this->assertModelMissing($scheduled);
    }

    public function test_viewing_and_sending_need_separate_permissions(): void
    {
        $this->actingAsAdmin('support');
        $this->get('/admin/push')->assertOk();
        $this->get('/admin/push/create')->assertForbidden();
        $this->post('/admin/push', ['title' => 'x', 'body' => 'y', 'audience' => 'all'])->assertForbidden();

        $this->actingAsAdmin('finance');
        $this->get('/admin/push')->assertForbidden();
    }
}
