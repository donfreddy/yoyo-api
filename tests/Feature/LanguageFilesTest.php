<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LanguageController;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Server texts are complete in every language: the same keys everywhere, and every :placeholder kept. */
class LanguageFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_language_the_apps_ship_has_server_translations(): void
    {
        foreach (array_diff(LanguageController::APP_LANGUAGES, ['en']) as $code) {
            $this->assertFileExists(lang_path("{$code}.json"));
            $this->assertDirectoryExists(lang_path($code));
        }
    }

    public function test_json_translations_share_their_keys_and_keep_placeholders(): void
    {
        $files = File::glob(lang_path('*.json'));
        $this->assertNotEmpty($files);
        $keys = array_keys(self::strings($files[0]));

        foreach ($files as $file) {
            $strings = self::strings($file);
            $this->assertEqualsCanonicalizing($keys, array_keys($strings), basename($file).' has different keys');
            foreach ($strings as $english => $translated) {
                $this->assertSame(self::placeholders($english), self::placeholders($translated), basename($file).": {$english}");
            }
        }
    }

    public function test_validation_and_auth_messages_match_english(): void
    {
        foreach (File::directories(lang_path()) as $directory) {
            foreach (File::glob(lang_path('en/*.php')) as $englishFile) {
                $name = basename($directory).'/'.basename($englishFile);
                $this->assertFileExists("{$directory}/".basename($englishFile));
                $english = Arr::dot(require $englishFile);
                $translated = Arr::dot(require "{$directory}/".basename($englishFile));

                // Empty groups such as 'attributes' => [] have nothing to compare.
                foreach (array_filter($english, is_string(...)) as $key => $message) {
                    $this->assertArrayHasKey($key, $translated, "{$name}: {$key}");
                    $this->assertSame(self::placeholders($message), self::placeholders($translated[$key]), "{$name}: {$key}");
                }
            }
        }
    }

    public function test_api_messages_follow_the_requested_language(): void
    {
        $this->seed(LanguageSeeder::class);
        $response = $this->api()->withHeader('X-Locale', 'es')->postJson('/api/v1/auth/otp/send', ['country_code' => '+1'])->assertUnprocessable();

        $expected = __('validation.required', ['attribute' => __('validation.attributes.phone', [], 'es')], 'es');
        $this->assertSame($expected, $response->json('errors.phone.0'));
        $this->assertNotSame(__('validation.required', ['attribute' => 'phone'], 'en'), $expected);

        $this->api()->withHeader('X-Locale', 'ar')->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', __('Unauthenticated.', [], 'ar'));
        $this->assertNotSame('Unauthenticated.', __('Unauthenticated.', [], 'ar'));
    }

    public function test_without_a_language_header_signed_in_users_get_their_saved_language(): void
    {
        $this->seed(LanguageSeeder::class);
        $rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551234567', 'phone_verified_at' => now(), 'language' => 'fr']);

        // The test client sends "Accept-Language: en-us" unless told otherwise.
        $this->actingAsUser($rider)->api()->withHeader('Accept-Language', '')
            ->putJson('/api/v1/profile/notification-preferences', ['preferences' => ['promotions' => false]])
            ->assertOk()
            ->assertJsonPath('message', __('Preferences saved.', [], 'fr'));
    }

    private static function strings(string $file): array
    {
        return json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function placeholders(string $text): array
    {
        preg_match_all('/:[a-zA-Z_]+/', $text, $matches);
        $names = array_unique($matches[0]);
        sort($names);

        return $names;
    }
}
