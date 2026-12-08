<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Realtime\FirebaseCredentials;
use App\Services\Realtime\FirebaseService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class FirebaseConfigTest extends AdminTestCase
{
    private const STORED_PATH = 'firebase/service-account.json.enc';

    private const DATABASE_URL = 'https://ridex-test.firebaseio.com';

    /** @var array{private: string, public: string}|null RSA key pair shared by the class (generation is slow). */
    private static ?array $rsa = null;

    protected function setUp(): void
    {
        parent::setUp();
        // A project that matches the test key, independent of the developer's .env.
        config(['services.firebase.project_id' => 'ridex-test', 'services.firebase.database_url' => self::DATABASE_URL]);
    }

    private static function rsa(): array
    {
        if (self::$rsa === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$rsa = ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
        }

        return self::$rsa;
    }

    private static function serviceAccount(array $overrides = []): array
    {
        return array_merge([
            'type' => 'service_account',
            'project_id' => 'ridex-test',
            'private_key_id' => str_repeat('ab12', 10),
            'private_key' => self::rsa()['private'],
            'client_email' => 'firebase-adminsdk@ridex-test.iam.gserviceaccount.com',
            'client_id' => '1234567890',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], $overrides);
    }

    private function upload(array|string $content, string $name = 'service-account.json'): TestResponse
    {
        $json = is_string($content) ? $content : json_encode($content);

        return $this->put(route('admin.firebase.update'), ['key_file' => UploadedFile::fake()->createWithContent($name, $json)]);
    }

    public function test_only_super_admins_see_and_open_firebase_configuration(): void
    {
        $this->actingAsAdmin();
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.firebase.edit'));
        $this->get(route('admin.firebase.edit'))->assertOk()->assertSee('Not Configured');

        foreach (['operations', 'finance', 'support'] as $role) {
            $this->actingAsAdmin($role);

            $this->get(route('admin.dashboard'))->assertOk()->assertDontSee(route('admin.firebase.edit'));
            $this->get(route('admin.firebase.edit'))->assertForbidden();
            $this->upload(self::serviceAccount())->assertForbidden();
            $this->delete(route('admin.firebase.destroy'))->assertForbidden();
            $this->post(route('admin.firebase.rules'))->assertForbidden();
        }

        Storage::disk('local')->assertMissing(self::STORED_PATH);
    }

    public function test_valid_key_is_stored_encrypted_and_used_by_firebase(): void
    {
        $this->actingAsAdmin();
        $account = self::serviceAccount();

        $this->upload($account)->assertRedirect(route('admin.firebase.edit'))->assertSessionHasNoErrors()->assertSessionHas('success');

        $stored = Storage::disk('local')->get(self::STORED_PATH);
        $this->assertStringNotContainsString('PRIVATE KEY', $stored);
        $this->assertStringNotContainsString($account['client_email'], $stored);
        $this->assertSame($account, app(FirebaseCredentials::class)->get());
        $this->assertDatabaseMissing('settings', ['key' => 'firebase.project_id']); // the upload never switches projects

        $log = ActivityLog::firstWhere('action', 'updated');
        $this->assertEquals(['project_id' => 'ridex-test', 'client_email' => $account['client_email'], 'private_key_id' => $account['private_key_id']], $log->properties);

        $this->get(route('admin.firebase.edit'))->assertOk()
            ->assertSee($account['client_email'])->assertSee('Admin upload')->assertDontSee('PRIVATE KEY');

        // Realtime tokens are now signed with the uploaded key.
        $rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550003333', 'name' => 'Rae Rider']);
        $firebase = app(FirebaseService::class);
        $this->assertTrue($firebase->isConfigured());
        $claims = JWT::decode($firebase->customToken($rider), new Key(self::rsa()['public'], 'RS256'));
        $this->assertSame($account['client_email'], $claims->iss);
    }

    public static function invalidKeyFiles(): array
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $ecPem);

        return [
            'not JSON' => ['{"type": "service_account",', 'service-account.json', 'not valid JSON'],
            'google-services.json' => [['project_info' => ['project_id' => 'ridex-test'], 'client' => []], 'google-services.json', 'not a service account key'],
            'missing private key' => [self::serviceAccount(['private_key' => null]), 'service-account.json', 'missing: private_key'],
            'invalid project ID' => [self::serviceAccount(['project_id' => 'Bad_Project']), 'service-account.json', 'project ID'],
            'not a service account email' => [self::serviceAccount(['client_email' => 'someone@gmail.com']), 'service-account.json', 'service account email'],
            'corrupted key' => [self::serviceAccount(['private_key' => "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----\n"]), 'service-account.json', 'not a valid RSA private key'],
            'EC key' => [self::serviceAccount(['private_key' => $ecPem]), 'service-account.json', 'not a valid RSA private key'],
            'wrong extension' => [self::serviceAccount(), 'service-account.txt', 'extensions'],
        ];
    }

    #[DataProvider('invalidKeyFiles')]
    public function test_invalid_key_files_are_rejected(array|string $content, string $name, string $error): void
    {
        $this->actingAsAdmin();

        $this->upload($content, $name)->assertSessionHasErrors('key_file');

        $this->assertStringContainsString($error, session('errors')->first('key_file'));
        Storage::disk('local')->assertMissing(self::STORED_PATH);
    }

    public function test_key_pointing_at_a_server_file_is_rejected(): void
    {
        // OpenSSL would happily load a real key file from a "file://" path.
        $path = storage_path('framework/testing-firebase-key.pem');
        file_put_contents($path, self::rsa()['private']);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        $this->actingAsAdmin();

        $this->upload(self::serviceAccount(['private_key' => 'file://'.$path]))->assertSessionHasErrors('key_file');

        Storage::disk('local')->assertMissing(self::STORED_PATH);
    }

    public function test_missing_and_oversized_files_are_rejected(): void
    {
        $this->actingAsAdmin();

        $this->put(route('admin.firebase.update'))->assertSessionHasErrors('key_file');
        $this->put(route('admin.firebase.update'), ['key_file' => UploadedFile::fake()->create('big.json', FirebaseCredentials::MAX_FILE_KB + 1)])
            ->assertSessionHasErrors('key_file');

        Storage::disk('local')->assertMissing(self::STORED_PATH);
    }

    public function test_upload_overrides_the_env_key_file_and_removal_falls_back_to_it(): void
    {
        $path = storage_path('framework/testing-firebase-env.json');
        file_put_contents($path, json_encode(['client_email' => 'env-key@ridex-test.iam.gserviceaccount.com', 'private_key' => self::rsa()['private']]));
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        config(['services.firebase.credentials' => $path]);
        $this->actingAsAdmin();

        $this->get(route('admin.firebase.edit'))->assertSee('env-key@ridex-test.iam.gserviceaccount.com')->assertSee('FIREBASE_CREDENTIALS file');

        $this->upload(self::serviceAccount())->assertSessionHasNoErrors();
        $this->assertSame('firebase-adminsdk@ridex-test.iam.gserviceaccount.com', app(FirebaseCredentials::class)->get()['client_email']);

        $this->delete(route('admin.firebase.destroy'))->assertRedirect(route('admin.firebase.edit'));
        Storage::disk('local')->assertMissing(self::STORED_PATH);
        $this->assertSame('env-key@ridex-test.iam.gserviceaccount.com', app(FirebaseCredentials::class)->get()['client_email']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'deleted', 'description' => 'Removed the uploaded Firebase service account key']);
    }

    public function test_page_warns_when_settings_do_not_fit_the_key(): void
    {
        $this->actingAsAdmin();
        $this->upload(self::serviceAccount())->assertSessionHasNoErrors();

        $this->get(route('admin.firebase.edit'))->assertDontSee('belongs to project')->assertDontSee('Realtime Database URL is set');

        config(['services.firebase.project_id' => 'ridex-live', 'services.firebase.database_url' => null]);
        $this->get(route('admin.firebase.edit'))
            ->assertSee('This key belongs to project ridex-test, but the apps use project ridex-live')
            ->assertSee('Realtime Database URL is set');

        config(['services.firebase.project_id' => null]);
        $this->get(route('admin.firebase.edit'))->assertSee('Set FIREBASE_PROJECT_ID=ridex-test');
    }

    public function test_rules_file_is_deployed_to_the_realtime_database(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'ridex-test.firebaseio.com/.settings/rules.json*' => Http::response(['status' => 'ok']),
        ]);
        app(FirebaseCredentials::class)->save(self::serviceAccount());
        $this->actingAsAdmin();

        $this->post(route('admin.firebase.rules'))->assertRedirect(route('admin.firebase.edit'))->assertSessionHas('success');

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_starts_with($request->url(), self::DATABASE_URL.'/.settings/rules.json?access_token=ya29.test')
            && json_decode($request->body(), true) === json_decode(file_get_contents(base_path('firebase/database.rules.json')), true));
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'description' => 'Deployed the Realtime Database security rules']);
    }

    public function test_refused_or_impossible_rules_deploy_explains_why(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'ridex-test.firebaseio.com/*' => Http::response(['error' => 'Unauthorized request.'], 401),
        ]);
        app(FirebaseCredentials::class)->save(self::serviceAccount());
        $this->actingAsAdmin();

        $this->post(route('admin.firebase.rules'))->assertSessionHas('error', 'Firebase refused the request: Unauthorized request.');

        config(['services.firebase.database_url' => null]);
        $this->post(route('admin.firebase.rules'))->assertSessionHas('error');

        Http::assertSentCount(2); // the token and the refused PUT; nothing without a database URL
        $this->assertDatabaseMissing('activity_logs', ['description' => 'Deployed the Realtime Database security rules']);
    }

    public function test_page_shows_push_registration_per_app(): void
    {
        $phone = 5550004000;
        foreach ([['rider', 'ios', null], ['rider', 'android', 'fcm-token-1'], ['driver', 'ios', null], ['rider', null, null]] as [$type, $device, $token]) {
            User::create(['user_type' => $type, 'country_code' => '+1', 'phone' => (string) $phone++, 'device_type' => $device, 'fcm_token' => $token]);
        }
        $this->actingAsAdmin();
        $this->upload(self::serviceAccount())->assertSessionHasNoErrors();

        $this->get(route('admin.firebase.edit'))->assertOk()
            ->assertSeeInOrder(['Rider app · push notifications', '1 of 2 signed-in phones', 'Driver app · push notifications', '0 of 1 signed-in phone'])
            ->assertSee('0 of 1 signed-in phone</dd>', false)
            ->assertSee('APNs key');
    }

    public function test_replacing_the_key_fetches_a_new_access_token(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'ridex-test.firebaseio.com/*' => Http::response(['ok' => true]),
        ]);
        $credentials = app(FirebaseCredentials::class);

        $credentials->save(self::serviceAccount());
        app(FirebaseService::class)->update('rides/r1', ['status' => 'searching']);
        app(FirebaseService::class)->update('rides/r1', ['status' => 'accepted']);
        $credentials->save(self::serviceAccount(['private_key_id' => str_repeat('cd34', 10)]));
        app(FirebaseService::class)->update('rides/r1', ['status' => 'arrived']);

        $this->assertCount(2, Http::recorded(fn ($request) => str_starts_with($request->url(), 'https://oauth2.googleapis.com')));
    }
}
