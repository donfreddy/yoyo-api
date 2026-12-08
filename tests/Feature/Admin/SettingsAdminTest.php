<?php

namespace Tests\Feature\Admin;

use App\Enums\ReferralStatus;
use App\Models\ActivityLog;
use App\Models\AdminRole;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Support\SettingsCatalog;
use Database\Seeders\SettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;

class SettingsAdminTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingSeeder::class);
    }

    /** Current values of a section as the form would post them. */
    private function payload(string $section, array $overrides = []): array
    {
        $settings = [];
        foreach (SettingsCatalog::fields($section) as $key => $field) {
            if ($field['type'] !== 'file' && ! ($field['secret'] ?? false)) {
                data_set($settings, $key, $field['type'] === 'boolean' ? (int) setting($key) : setting($key));
            }
        }
        foreach ($overrides as $key => $value) {
            data_set($settings, $key, $value);
        }

        return ['settings' => $settings];
    }

    public function test_every_editable_setting_is_seeded_with_the_catalog_type(): void
    {
        $rows = Setting::pluck('type', 'key');

        foreach (array_keys(SettingsCatalog::all()) as $section) {
            foreach (SettingsCatalog::fields($section) as $key => $field) {
                $this->assertSame($field['type'], $rows[$key] ?? null, "Setting [{$key}] must be seeded as {$field['type']}.");
            }
        }
    }

    public function test_the_default_phone_country_is_any_country_and_reaches_the_apps(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.settings.edit', 'localization'))->assertOk()->assertSee('Canada (+1)')->assertSee('Bangladesh (+880)');
        $this->put(route('admin.settings.update', 'localization'), $this->payload('localization', ['localization.default_country' => 'XX']))
            ->assertSessionHasErrors('settings.localization.default_country');
        $this->put(route('admin.settings.update', 'localization'), $this->payload('localization', ['localization.default_country' => 'CA']))
            ->assertSessionHasNoErrors();

        // The country tells the apps Canada apart from the other +1 countries; the code is for older app builds.
        $config = $this->getJson('/api/v1/config')->assertOk()->json('data.localization');
        $this->assertSame(['CA', '+1'], [$config['default_country'], $config['default_country_code']]);
    }

    public function test_the_currency_comes_from_the_iso_list_and_its_symbol_can_be_typed(): void
    {
        $this->actingAsAdmin();
        // The symbol picker starts on the saved currency's symbols, plus a typed one.
        $symbolPicker = fn (array $symbols, string $current) => 'searchableSelect('
            .Js::from(array_map(fn (string $symbol) => ['value' => $symbol, 'label' => $symbol], $symbols)).', '.Js::from($current);

        $this->get(route('admin.settings.edit', 'localization'))->assertOk()
            ->assertSee('Bangladeshi Taka')
            ->assertSee($symbolPicker(['$', 'US$', 'USD'], '$'), false);

        $this->put(route('admin.settings.update', 'localization'), $this->payload('localization', ['currency.code' => 'XYZ']))
            ->assertSessionHasErrors('settings.currency.code');
        $this->put(route('admin.settings.update', 'localization'), $this->payload('localization', ['currency.code' => 'BDT', 'currency.symbol' => 'Tk']))
            ->assertSessionHasNoErrors();

        $this->assertSame(['BDT', 'Tk'], [setting('currency.code'), setting('currency.symbol')]);
        $this->get(route('admin.settings.edit', 'localization'))->assertSee($symbolPicker(['৳', 'BDT', 'Tk'], 'Tk'), false);

        // After a failed save, the picker follows the currency that was sent.
        $this->put(route('admin.settings.update', 'localization'), $this->payload('localization', ['currency.code' => 'INR', 'currency.symbol' => '₹', 'currency.decimals' => 9]))
            ->assertSessionHasErrors('settings.currency.decimals');
        $this->get(route('admin.settings.edit', 'localization'))->assertSee($symbolPicker(['₹', 'INR'], '₹'), false);
    }

    public function test_each_settings_page_follows_its_permission(): void
    {
        $this->actingAsAdmin('operations');
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/integrations')->assertForbidden();
        $this->get('/admin/dispatch-settings')->assertOk()->assertSee(__('Starting radius (km)'));
        $this->get('/admin')->assertSee(route('admin.dispatch-settings.edit'))->assertDontSee(route('admin.settings.index'));

        $this->actingAsAdmin('finance');
        $this->get('/admin/referrals')->assertOk()->assertSee(__('Reward for the inviter'));
        $this->get('/admin/dispatch-settings')->assertForbidden();

        $this->actingAsAdmin();
        $this->get('/admin/settings')->assertRedirect(route('admin.settings.edit', 'general'));
        foreach (SettingsCatalog::SETTINGS_PAGE as $section) {
            $this->get(route('admin.settings.edit', $section))->assertOk()->assertSee(SettingsCatalog::section($section)['title']);
        }
        $this->get('/admin/settings/dispatch')->assertNotFound();
        $this->get('/admin')->assertSee(route('admin.integrations.edit'))->assertSee(route('admin.referrals.index'));
    }

    public function test_saved_settings_reach_the_apps_and_the_audit_log(): void
    {
        $this->actingAsAdmin();

        $this->put(route('admin.settings.update', 'localization'), $this->payload('localization', ['currency.code' => 'EUR', 'currency.symbol' => '€', 'currency.position' => 'right']))
            ->assertRedirect(route('admin.settings.edit', 'localization'))
            ->assertSessionHasNoErrors();
        $this->put(route('admin.settings.update', 'rides'), $this->payload('rides', ['features.multiple_stops' => 0]))->assertSessionHasNoErrors();

        $config = $this->getJson('/api/v1/config')->assertOk()->json('data');
        $this->assertSame('EUR', $config['currency']['code']);
        $this->assertSame('right', $config['currency']['position']);
        $this->assertFalse($config['settings']['features']['multiple_stops']);
        $this->assertSame('10.00 €', money(10));

        $log = ActivityLog::where('description', 'Updated settings: '.__('Localization & currency'))->firstOrFail();
        $this->assertEqualsCanonicalizing(['currency.code', 'currency.symbol', 'currency.position'], $log->properties['changed']);
        $this->assertSame(['USD', 'EUR'], [$log->properties['old']['currency.code'], $log->properties['new']['currency.code']]);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->actingAsAdmin();

        $this->put(route('admin.settings.update', 'general'), $this->payload('general', ['branding.primary_color' => 'red', 'branding.support_email' => 'nope']))
            ->assertSessionHasErrors(['settings.branding.primary_color', 'settings.branding.support_email']);
        $this->put(route('admin.dispatch-settings.update'), $this->payload('dispatch', ['dispatch.search_radius_km' => 8, 'dispatch.max_search_radius_km' => 5]))
            ->assertSessionHasErrors('settings.dispatch.max_search_radius_km');
        $this->put(route('admin.integrations.update'), $this->payload('integrations', ['map.tile_attribution' => '<img src=x onerror=alert(1)>']))
            ->assertSessionHasErrors('settings.map.tile_attribution');

        $this->assertSame('#0F9D58', setting('branding.primary_color'));
    }

    public function test_logo_upload_replaces_the_default_and_can_be_removed(): void
    {
        Storage::fake(config('ridex.uploads.disk'));
        $this->actingAsAdmin();
        $this->assertSame(asset('images/logo.png'), $this->getJson('/api/v1/config')->json('data.branding.logo_url'));

        $this->put(route('admin.settings.update', 'general'), $this->payload('general', ['branding.logo' => UploadedFile::fake()->image('logo.png', 512, 512)]))
            ->assertSessionHasNoErrors();
        $path = Setting::getValue('branding.logo');
        Storage::disk(config('ridex.uploads.disk'))->assertExists($path);
        $this->assertSame(storage_url($path), $this->getJson('/api/v1/config')->json('data.branding.logo_url'));
        $this->get(route('admin.settings.edit', 'general'))->assertSee(storage_url($path))->assertSee(__('Remove this file'));

        $this->put(route('admin.settings.update', 'general'), $this->payload('general') + ['clear' => ['branding' => ['logo' => 1]]])->assertSessionHasNoErrors();
        Storage::disk(config('ridex.uploads.disk'))->assertMissing($path);
        $this->assertNull(Setting::getValue('branding.logo'));
    }

    public function test_api_keys_are_super_admin_only_encrypted_and_write_only(): void
    {
        $this->actingAsAdmin('operations');
        $this->put(route('admin.integrations.update'), $this->payload('integrations'))->assertForbidden();

        $this->actingAsAdmin();
        $this->put(route('admin.integrations.update'), $this->payload('integrations', ['map.google_api_key_server' => 'AIza-server-key-7f3c', 'auth.otp_provider' => 'log']))
            ->assertRedirect(route('admin.integrations.edit'))->assertSessionHasNoErrors();

        $row = Setting::where('key', 'map.google_api_key_server')->first();
        $this->assertTrue($row->is_encrypted);
        $this->assertStringNotContainsString('AIza', $row->getRawOriginal('value'));
        $this->assertSame('AIza-server-key-7f3c', setting('map.google_api_key_server'));
        $this->get(route('admin.integrations.edit'))->assertSee('7f3c')->assertDontSee('AIza-server-key-7f3c');

        // Blank keeps the saved key, "remove" clears it; the audit log never holds the value.
        $this->put(route('admin.integrations.update'), $this->payload('integrations'))->assertSessionHasNoErrors();
        $this->assertSame('AIza-server-key-7f3c', setting('map.google_api_key_server'));
        $this->put(route('admin.integrations.update'), $this->payload('integrations') + ['clear' => ['map' => ['google_api_key_server' => 1]]])->assertSessionHasNoErrors();
        $this->assertNull(setting('map.google_api_key_server'));
        $this->assertStringNotContainsString('AIza', ActivityLog::pluck('properties')->toJson());
    }

    public function test_the_apps_maps_keys_are_explained_rather_than_stored(): void
    {
        $this->actingAsAdmin();
        $this->get(route('admin.integrations.edit'))->assertOk()
            ->assertDontSee('iOS Maps SDK key')->assertDontSee('Android Maps SDK key')
            ->assertSee('android/secrets.properties')->assertSee('ios/Flutter/Secrets.xcconfig');

        $this->getJson('/api/v1/config')->assertOk()->assertJsonMissingPath('data.settings.map.google_api_key_ios');
    }

    public function test_dispatch_managers_tune_dispatch_without_other_settings(): void
    {
        $this->actingAsAdmin('operations');

        $this->put(route('admin.dispatch-settings.update'), $this->payload('dispatch', ['dispatch.mode' => 'broadcast', 'dispatch.broadcast_batch_size' => 8]))
            ->assertRedirect(route('admin.dispatch-settings.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame('broadcast', setting('dispatch.mode'));
        $this->assertSame(8, setting('dispatch.broadcast_batch_size'));
        $this->put(route('admin.settings.update', 'general'), $this->payload('general'))->assertForbidden();
    }

    public function test_referrals_list_and_reward_settings(): void
    {
        $referrer = User::create(['user_type' => 'rider', 'name' => 'Ana Inviter', 'country_code' => '+1', 'phone' => '5550009001']);
        $referred = User::create(['user_type' => 'rider', 'name' => 'Ben Newcomer', 'country_code' => '+1', 'phone' => '5550009002']);
        Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $referred->id, 'referral_code' => $referrer->referral_code,
            'referrer_reward' => 5, 'referred_reward' => 3, 'status' => ReferralStatus::Completed, 'rewarded_at' => now()]);

        $this->actingAsAdmin('support');
        $this->get('/admin/referrals')->assertForbidden();

        $this->actingAsAdmin('finance');
        $this->get('/admin/referrals?status=completed')->assertOk()->assertSee('Ana Inviter')->assertSee('Ben Newcomer')->assertSee(money(8));
        $this->get('/admin/referrals?status=pending')->assertOk()->assertDontSee('Ben Newcomer');

        $this->put(route('admin.referrals.settings'), $this->payload('referral', ['referral.referrer_reward' => 7.5]))
            ->assertRedirect(route('admin.referrals.index'))->assertSessionHasNoErrors();
        $this->assertSame(7.5, setting('referral.referrer_reward'));
    }

    public function test_an_upgrade_adds_new_settings_and_permissions_without_touching_saved_values(): void
    {
        Setting::setValue('ride.max_stops', 2, 'ride');
        Setting::where('key', 'no_show.driver_reports')->delete();
        Permission::where('slug', 'no_shows.review')->delete();

        (require database_path('migrations/2026_10_15_140000_seed_new_settings_and_permissions.php'))->up();

        $this->assertSame(2, setting('ride.max_stops'));
        $this->assertTrue(Setting::where('key', 'no_show.driver_reports')->exists());
        $this->assertTrue(AdminRole::where('slug', 'operations')->sole()->permissions()->where('slug', 'no_shows.review')->exists());
    }
}
