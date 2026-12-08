<?php

namespace Tests\Feature\Profile;

use App\Models\Banner;
use App\Models\CancellationReason;
use App\Models\City;
use App\Models\Country;
use App\Models\Faq;
use App\Models\Language;
use App\Models\Page;
use App\Models\VehicleType;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_are_filtered_by_app_and_translated(): void
    {
        CancellationReason::create(['app' => 'rider', 'reason' => 'Changed my mind', 'translations' => ['ar' => ['reason' => 'غيرت رأيي']], 'sort_order' => 2]);
        CancellationReason::create(['app' => 'rider', 'reason' => 'Driver late', 'sort_order' => 1]);
        CancellationReason::create(['app' => 'driver', 'reason' => 'Rider not there']);
        CancellationReason::create(['app' => 'rider', 'reason' => 'Hidden', 'is_active' => false]);
        Language::create(['code' => 'ar', 'name' => 'Arabic', 'direction' => 'rtl', 'is_active' => true]);
        Language::create(['code' => 'en', 'name' => 'English', 'is_active' => true]);

        $this->api()->getJson('/api/v1/content/cancellation-reasons?app=rider')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.reason', 'Driver late');

        $this->api()->withHeaders(['X-Locale' => 'ar'])->getJson('/api/v1/content/cancellation-reasons?app=rider')
            ->assertJsonPath('data.1.reason', 'غيرت رأيي');

        $this->api()->getJson('/api/v1/content/cancellation-reasons')->assertJsonValidationErrors('app');
    }

    public function test_uploaded_file_urls_follow_the_host_the_app_used(): void
    {
        VehicleType::create(['name' => 'Moto', 'slug' => 'moto', 'service_types' => ['ride'], 'icon' => 'vehicle-types/moto.png', 'is_active' => true]);

        // The Android emulator reaches a local server as 10.0.2.2, not the APP_URL host.
        $this->api()->getJson('http://10.0.2.2:8000/api/v1/config')
            ->assertOk()
            ->assertJsonPath('data.vehicle_types.0.icon_url', 'http://10.0.2.2:8000/storage/vehicle-types/moto.png');
    }

    public function test_active_cities(): void
    {
        $country = Country::create(['name' => 'US', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$']);
        City::create(['country_id' => $country->id, 'name' => 'New York', 'latitude' => 40.7, 'longitude' => -74]);
        City::create(['country_id' => $country->id, 'name' => 'Closed', 'latitude' => 1, 'longitude' => 1, 'is_active' => false]);

        $this->api()->getJson('/api/v1/content/cities')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.country', 'US');
    }

    public function test_banners_follow_the_app_and_the_zone_at_a_point(): void
    {
        $country = Country::create(['name' => 'US', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$']);
        $city = City::create(['country_id' => $country->id, 'name' => 'New York', 'latitude' => 40.7, 'longitude' => -74]);
        $zone = Zone::create(['city_id' => $city->id, 'name' => 'Midtown',
            'coordinates' => [['lat' => 40.7, 'lng' => -74.02], ['lat' => 40.8, 'lng' => -74.02], ['lat' => 40.8, 'lng' => -73.9], ['lat' => 40.7, 'lng' => -73.9]]]);
        Banner::create(['title' => 'Everywhere', 'image' => 'banners/a.png', 'app' => 'both', 'action_type' => 'screen', 'action_value' => 'wallet', 'sort_order' => 1]);
        Banner::create(['title' => 'Midtown riders', 'image' => 'banners/b.png', 'app' => 'rider', 'zone_id' => $zone->id, 'sort_order' => 2]);
        Banner::create(['title' => 'Drivers', 'image' => 'banners/c.png', 'app' => 'driver', 'sort_order' => 3]);

        $this->api()->getJson('/api/v1/content/banners?app=rider')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action_type', 'screen')->assertJsonPath('data.0.action_value', 'wallet');
        $this->api()->getJson('/api/v1/content/banners?app=rider&lat=40.75&lng=-73.98')->assertJsonCount(2, 'data')->assertJsonPath('data.1.title', 'Midtown riders');
        $this->api()->getJson('/api/v1/content/banners?app=driver&lat=40.75&lng=-73.98')->assertJsonCount(2, 'data')->assertJsonPath('data.1.title', 'Drivers');
        $this->api()->getJson('/api/v1/content/banners?app=rider&lat=40.75')->assertJsonValidationErrors('lng');
    }

    public function test_apps_list_their_pages_and_each_has_a_public_address(): void
    {
        $this->withoutVite();
        Language::create(['code' => 'en', 'name' => 'English', 'is_active' => true]);
        Language::create(['code' => 'ar', 'name' => 'Arabic', 'direction' => 'rtl', 'is_active' => true]);
        Page::create([
            'slug' => 'privacy-policy', 'title' => 'Privacy', 'content' => '<p>We keep little.</p>', 'app' => 'both',
            'translations' => ['ar' => ['title' => 'الخصوصية', 'content' => '<p>نحتفظ بالقليل.</p>']],
        ]);
        Page::create(['slug' => 'driver-rules', 'title' => 'Driver rules', 'content' => '<p>Drive safely.</p>', 'app' => 'driver']);
        Page::create(['slug' => 'old-terms', 'title' => 'Old terms', 'content' => '<p>Gone.</p>', 'app' => 'both', 'is_active' => false]);

        $this->api()->getJson('/api/v1/content/pages?app=rider')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Privacy')
            ->assertJsonPath('data.0.url', route('pages.show', 'privacy-policy'));
        $this->api()->getJson('/api/v1/content/pages?app=driver')->assertJsonCount(2, 'data');

        $this->get('/pages/privacy-policy')->assertOk()->assertSee('<p>We keep little.</p>', false);
        $this->get('/pages/privacy-policy?lang=ar')->assertOk()->assertSee('dir="rtl"', false)->assertSee('الخصوصية');
        $this->get('/pages/old-terms')->assertNotFound();
    }

    public function test_pages_and_faqs(): void
    {
        Page::create(['slug' => 'terms', 'title' => 'Terms', 'content' => '<p>Be nice</p>']);
        Faq::create(['app' => 'both', 'category' => 'general', 'question' => 'Q?', 'answer' => 'A.']);

        $this->api()->getJson('/api/v1/content/pages/terms')->assertOk()->assertJsonPath('data.title', 'Terms');
        $this->api()->getJson('/api/v1/content/pages/missing')->assertNotFound();
        $this->api()->getJson('/api/v1/content/faqs?app=driver')->assertOk()->assertJsonPath('data.0.question', 'Q?');
    }
}
