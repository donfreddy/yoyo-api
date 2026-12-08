<?php

namespace Tests\Feature\Admin;

use App\Support\SettingsCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class AdminInputHardeningTest extends AdminTestCase
{
    /** The catalog section that holds a setting. */
    private function sectionOf(string $key): string
    {
        return collect(array_keys(SettingsCatalog::all()))->first(fn (string $section) => array_key_exists($key, SettingsCatalog::fields($section)));
    }

    public function test_a_live_server_cannot_send_sign_in_codes_to_the_log(): void
    {
        $section = $this->sectionOf('auth.otp_provider');
        $this->assertArrayHasKey('log', SettingsCatalog::fields($section)['auth.otp_provider']['options']);

        $this->app->instance('env', 'production');

        $this->assertSame(['twilio', 'firebase'], array_keys(SettingsCatalog::fields($section)['auth.otp_provider']['options']));
        $this->assertTrue(Validator::make(['auth' => ['otp_provider' => 'log']], ['auth.otp_provider' => SettingsCatalog::fields($section)['auth.otp_provider']['rules']])->fails());
    }

    public function test_the_map_attribution_allows_plain_links_only(): void
    {
        $rules = SettingsCatalog::fields($this->sectionOf('map.tile_attribution'))['map.tile_attribution']['rules'];
        $passes = fn (string $value) => Validator::make(['value' => $value], ['value' => $rules])->passes();

        $this->assertTrue($passes('&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'));
        $this->assertFalse($passes('<a href="jav&#x61;script:alert(1)">x</a>'));
        $this->assertFalse($passes('<a href="https://x.test" onclick="alert(1)">x</a>'));
        $this->assertFalse($passes('<img src=x onerror=alert(1)>'));
    }

    public function test_vehicle_icons_cannot_be_svg(): void
    {
        $this->actingAsAdmin();
        $svg = UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->post(route('admin.vehicle-types.store'), ['name' => 'Test', 'slug' => 'test', 'capacity' => 4, 'icon' => $svg])
            ->assertSessionHasErrors('icon');
    }
}
