<?php

namespace Tests\Feature\Profile;

use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551234567', 'phone_verified_at' => now()]);
    }

    public function test_guest_gets_401_envelope(): void
    {
        $this->api()->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('error_code', 'unauthenticated');
    }

    public function test_profile_completion_with_avatar(): void
    {
        Storage::fake('public');
        $this->actingAsUser($this->rider);

        $this->api()->post('/api/v1/profile', [
            'name' => 'Ann Lee', 'email' => 'ann@example.com', 'gender' => 'female', 'address' => '12 Main St, Springfield',
            'avatar' => UploadedFile::fake()->image('me.jpg'),
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ann Lee')
            ->assertJsonPath('data.address', '12 Main St, Springfield')
            ->assertJsonPath('data.is_profile_complete', true);

        Storage::disk('public')->assertExists($this->rider->fresh()->avatar);
    }

    public function test_email_must_be_unique_within_same_app(): void
    {
        User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000000', 'email' => 'taken@example.com']);
        User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550000001', 'email' => 'driver@example.com']);
        $this->actingAsUser($this->rider);

        $this->api()->postJson('/api/v1/profile', ['email' => 'taken@example.com'])->assertJsonValidationErrors('email');
        $this->api()->postJson('/api/v1/profile', ['email' => 'driver@example.com'])->assertOk(); // other app – allowed
    }

    public function test_a_verified_driver_keeps_their_identity_but_can_change_their_email(): void
    {
        $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550002222', 'name' => 'Dee Driver', 'date_of_birth' => '1990-01-01']);
        $user->driver()->create(['approval_status' => 'approved']);
        $this->actingAsUser($user);
        $locked = 'Your name, date of birth and photo were verified with your documents. Contact support to change them.';

        $this->api()->getJson('/api/v1/auth/me')->assertJsonPath('data.identity_locked', true);
        $this->api()->postJson('/api/v1/profile', ['name' => 'Someone Else'])->assertJsonValidationErrors(['name' => $locked]);
        $this->api()->postJson('/api/v1/driver/onboarding/profile', ['name' => 'Someone Else', 'date_of_birth' => '1990-01-01'])->assertJsonValidationErrors(['name' => $locked]);
        $this->api()->post('/api/v1/profile', ['avatar' => UploadedFile::fake()->image('me.jpg')])->assertJsonValidationErrors(['avatar' => $locked]);
        $this->api()->postJson('/api/v1/profile', ['email' => 'dee@example.com', 'address' => '4 Elm Rd'])->assertOk()
            ->assertJsonPath('data.name', 'Dee Driver')->assertJsonPath('data.address', '4 Elm Rd');

        // Riders edit everything.
        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/auth/me')->assertJsonPath('data.identity_locked', false);
        $this->api()->postJson('/api/v1/profile', ['name' => 'Ann Lee'])->assertOk();
    }

    public function test_change_phone_with_otp(): void
    {
        $this->actingAsUser($this->rider);
        $code = $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+44', 'phone' => '7700900123', 'purpose' => 'change_phone'])
            ->json('data.debug_code');

        $this->api()->postJson('/api/v1/profile/phone', ['country_code' => '+44', 'phone' => '7700900123', 'code' => $code])
            ->assertOk()->assertJsonPath('data.full_phone', '+447700900123');
    }

    public function test_login_code_cannot_be_used_to_change_phone(): void
    {
        $this->actingAsUser($this->rider);
        $code = $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+44', 'phone' => '7700900123'])->json('data.debug_code');

        $this->api()->postJson('/api/v1/profile/phone', ['country_code' => '+44', 'phone' => '7700900123', 'code' => $code])
            ->assertStatus(422)->assertJsonPath('error_code', 'otp_not_found');
    }

    public function test_cannot_take_another_accounts_phone(): void
    {
        User::create(['user_type' => 'rider', 'country_code' => '+44', 'phone' => '7700900123']);
        $this->actingAsUser($this->rider);
        $code = $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+44', 'phone' => '7700900123', 'purpose' => 'change_phone'])->json('data.debug_code');

        $this->api()->postJson('/api/v1/profile/phone', ['country_code' => '+44', 'phone' => '7700900123', 'code' => $code])
            ->assertStatus(422)->assertJsonPath('error_code', 'phone_taken');
    }

    public function test_language_and_notification_preferences(): void
    {
        Language::create(['code' => 'ar', 'name' => 'Arabic', 'direction' => 'rtl', 'is_active' => true]);
        $this->actingAsUser($this->rider);

        $this->api()->putJson('/api/v1/profile/language', ['language' => 'ar'])->assertOk();
        $this->api()->putJson('/api/v1/profile/language', ['language' => 'xx'])->assertJsonValidationErrors('language');

        $this->api()->putJson('/api/v1/profile/notification-preferences', ['preferences' => ['promotions' => false, 'hacker' => true]])
            ->assertOk()
            ->assertJsonPath('data.notification_preferences.promotions', false)
            ->assertJsonMissingPath('data.notification_preferences.hacker');

        $this->assertFalse($this->rider->fresh()->wantsNotification('promotions'));
        $this->assertTrue($this->rider->fresh()->wantsNotification('ride_updates'));
    }

    public function test_rider_token_cannot_use_driver_endpoints(): void
    {
        $this->actingAsUser($this->rider);

        $this->api()->getJson('/api/v1/driver/onboarding')->assertForbidden();
    }

    public function test_logout_revokes_token(): void
    {
        $token = $this->rider->createToken('android')->plainTextToken;

        $this->api()->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(0, $this->rider->tokens()->count());
    }

    public function test_fcm_token_update(): void
    {
        $this->actingAsUser($this->rider);

        $this->api()->postJson('/api/v1/auth/fcm-token', ['fcm_token' => 'new-token', 'device_type' => 'ios'])->assertOk();
        $this->assertSame('new-token', $this->rider->fresh()->fcm_token);
    }

    public function test_delete_account_scrubs_data_and_frees_phone(): void
    {
        $this->rider->update(['name' => 'Ann', 'email' => 'ann@example.com', 'address' => '12 Main St']);
        $this->rider->savedPlaces()->create(['name' => 'Home', 'address' => 'x', 'lat' => 1, 'lng' => 1]);
        $this->actingAsUser($this->rider);

        $this->api()->deleteJson('/api/v1/auth/account')->assertOk();

        $deleted = User::withTrashed()->find($this->rider->id);
        $this->assertTrue($deleted->trashed());
        $this->assertNull($deleted->email);
        $this->assertNull($deleted->address);
        $this->assertSame(0, $deleted->savedPlaces()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'account_deleted']);

        // Same phone can register again.
        $this->app['auth']->forgetGuards();
        $code = $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+1', 'phone' => '5551234567'])->json('data.debug_code');
        $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => 'rider'])
            ->assertOk()->assertJsonPath('data.is_new_user', true);
    }
}
