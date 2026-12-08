<?php

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\OtpVerification;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    private function sendCode(string $phone = '5551234567', string $cc = '+1'): string
    {
        $response = $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => $cc, 'phone' => $phone])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['expires_in', 'debug_code']]);

        return $response->json('data.debug_code');
    }

    public function test_new_rider_signs_up_with_otp(): void
    {
        $code = $this->sendCode();

        $this->api()->postJson('/api/v1/auth/otp/verify', [
            'country_code' => '+1', 'phone' => '5551234567', 'code' => $code,
            'user_type' => 'rider', 'fcm_token' => 'fcm-abc', 'device_type' => 'android',
        ])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.user_type', 'rider')
            ->assertJsonPath('data.user.phone_verified', true)
            ->assertJsonPath('data.user.is_profile_complete', false); // no name yet

        $user = User::firstWhere('phone', '5551234567');
        $this->assertSame('fcm-abc', $user->fcm_token);
        $this->assertNotNull($user->referral_code);
        $this->assertNotNull(OtpVerification::first()->verified_at);
    }

    public function test_code_is_stored_hashed_and_logged_for_development(): void
    {
        Log::spy();
        $code = $this->sendCode();

        $this->assertNotSame($code, OtpVerification::first()->getRawOriginal('code'));
        Log::shouldHaveReceived('info')->withArgs(fn ($msg) => str_contains($msg, $code))->once();
    }

    public function test_the_app_config_tells_the_apps_how_many_digits_a_code_has(): void
    {
        config(['ridex.auth.otp_length' => 4]);

        $this->assertSame(4, $this->getJson('/api/v1/config')->assertOk()->json('data.settings.auth.otp_length'));
        $this->assertSame(4, strlen($this->sendCode()));
    }

    public function test_phone_input_is_normalised(): void
    {
        $code = $this->sendCode('(555) 123-4567');

        $this->api()->postJson('/api/v1/auth/otp/verify', [
            'country_code' => '1', 'phone' => '555 123 4567', 'code' => $code, 'user_type' => 'rider',
        ])->assertOk();

        $this->assertDatabaseHas('users', ['country_code' => '+1', 'phone' => '5551234567']);
    }

    public function test_existing_user_logs_in_without_creating_duplicate(): void
    {
        $existing = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551234567', 'name' => 'Ann', 'phone_verified_at' => now()]);
        $code = $this->sendCode();

        $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => 'rider'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $existing->id)
            ->assertJsonPath('data.user.is_profile_complete', true);

        $this->assertSame(1, User::count());
    }

    public function test_same_phone_can_hold_rider_and_driver_accounts(): void
    {
        foreach (['rider', 'driver'] as $type) {
            $code = $this->sendCode();
            $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => $type])
                ->assertOk()->assertJsonPath('data.is_new_user', true);
        }

        $this->assertSame(2, User::count());
        $this->assertNotNull(User::drivers()->first()->driver, 'driver profile is created on sign-up');
        $this->assertSame('pending', User::drivers()->first()->driver->approval_status->value);
    }

    public function test_wrong_code_counts_attempts_then_locks(): void
    {
        $this->sendCode();
        config(['ridex.auth.otp_max_attempts' => 2]);
        $payload = ['country_code' => '+1', 'phone' => '5551234567', 'code' => '000000', 'user_type' => 'rider'];

        // A random code could collide with 000000; force a known-wrong hash.
        OtpVerification::first()->forceFill(['code' => '999999'])->save();

        $this->api()->postJson('/api/v1/auth/otp/verify', $payload)->assertStatus(422)->assertJsonPath('error_code', 'otp_invalid');
        $this->api()->postJson('/api/v1/auth/otp/verify', $payload)->assertStatus(422)->assertJsonPath('error_code', 'otp_invalid');
        $this->api()->postJson('/api/v1/auth/otp/verify', $payload + ['code' => '999999'])->assertStatus(429)->assertJsonPath('error_code', 'otp_attempts_exceeded');

        $this->assertSame(0, User::count());
    }

    public function test_expired_code_is_rejected(): void
    {
        $code = $this->sendCode();
        $this->travel(config('ridex.auth.otp_expiry_minutes') + 1)->minutes();

        $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => 'rider'])
            ->assertStatus(422)->assertJsonPath('error_code', 'otp_expired');
    }

    public function test_code_cannot_be_reused(): void
    {
        $code = $this->sendCode();
        $payload = ['country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => 'rider'];

        $this->api()->postJson('/api/v1/auth/otp/verify', $payload)->assertOk();
        $this->api()->postJson('/api/v1/auth/otp/verify', $payload)->assertStatus(422)->assertJsonPath('error_code', 'otp_not_found');
    }

    public function test_requesting_new_code_invalidates_old_one(): void
    {
        $first = $this->sendCode();
        $second = $this->sendCode();
        $payload = ['country_code' => '+1', 'phone' => '5551234567', 'user_type' => 'rider'];

        if ($first !== $second) {
            $this->api()->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $first])->assertStatus(422);
        }
        $this->api()->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $second])->assertOk();
    }

    public function test_demo_number_uses_fixed_code_without_sms(): void
    {
        config(['ridex.auth.demo_mode' => true, 'ridex.auth.demo_otp' => '123456', 'ridex.auth.demo_phones' => ['+15550000001'], 'ridex.auth.otp_provider' => 'firebase']);

        $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+1', 'phone' => '5550000001'])->assertOk();
        $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5550000001', 'code' => '123456', 'user_type' => 'rider'])
            ->assertOk();
    }

    public function test_firebase_mode_rejects_server_otp(): void
    {
        config(['ridex.auth.otp_provider' => 'firebase']);

        $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+1', 'phone' => '5551234567'])
            ->assertStatus(422)->assertJsonPath('error_code', 'otp_via_firebase');
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551234567', 'status' => UserStatus::Suspended]);
        $code = $this->sendCode();

        $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => 'rider'])
            ->assertForbidden()->assertJsonPath('error_code', 'account_suspended');
    }

    public function test_referral_code_is_attached_on_signup(): void
    {
        $referrer = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550009999']);
        $code = $this->sendCode();

        $this->api()->postJson('/api/v1/auth/otp/verify', [
            'country_code' => '+1', 'phone' => '5551234567', 'code' => $code, 'user_type' => 'rider',
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $new = User::firstWhere('phone', '5551234567');
        $this->assertSame($referrer->id, $new->referred_by);
        $this->assertDatabaseHas('referrals', ['referrer_id' => $referrer->id, 'referred_id' => $new->id, 'status' => 'pending']);
    }

    public function test_referral_code_from_other_app_is_rejected(): void
    {
        $driver = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550009999']);
        $this->sendCode();

        $this->api()->postJson('/api/v1/auth/otp/verify', [
            'country_code' => '+1', 'phone' => '5551234567', 'code' => '123456', 'user_type' => 'rider',
            'referral_code' => $driver->referral_code,
        ])->assertStatus(422)->assertJsonValidationErrors(['referral_code' => 'This referral code is not valid. Check it or leave it empty.']);

        $this->assertSame(0, Referral::count());
    }

    public function test_validation_errors_use_api_envelope(): void
    {
        $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => 'abc'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'validation_error')
            ->assertJsonValidationErrors(['country_code', 'phone']);
    }

    public function test_send_is_rate_limited_per_phone(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->sendCode();
        }

        $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+1', 'phone' => '5551234567'])
            ->assertStatus(429)->assertJsonPath('error_code', 'too_many_requests');
    }
}
