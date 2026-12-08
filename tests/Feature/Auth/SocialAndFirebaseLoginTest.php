<?php

namespace Tests\Feature\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Auth\IdTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Controller-level flows with the token verifier mocked. The verifier's
 * cryptography itself is covered in tests/Unit/Auth/IdTokenVerifierTest.
 */
class SocialAndFirebaseLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.auth.social_google_enabled' => true, 'ridex.auth.social_apple_enabled' => true]);
    }

    public function test_a_provider_switched_off_is_refused(): void
    {
        config(['ridex.auth.social_apple_enabled' => false]);

        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'apple', 'id_token' => 't', 'user_type' => 'rider'])
            ->assertForbidden()->assertJsonPath('error_code', 'social_disabled');
    }

    public function test_firebase_login_creates_account_for_verified_phone(): void
    {
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyFirebase')->andReturn(['uid' => 'fb1', 'phone' => '+8801712345678']));

        $this->api()->postJson('/api/v1/auth/firebase', [
            'id_token' => 'token', 'country_code' => '+880', 'phone' => '01712345678', 'user_type' => 'rider',
        ])->assertOk()->assertJsonPath('data.is_new_user', true)->assertJsonPath('data.user.full_phone', '+8801712345678');

        $this->assertDatabaseHas('users', ['country_code' => '+880', 'phone' => '1712345678']);
    }

    public function test_firebase_login_rejects_mismatched_phone(): void
    {
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyFirebase')->andReturn(['uid' => 'fb1', 'phone' => '+15559999999']));

        $this->api()->postJson('/api/v1/auth/firebase', [
            'id_token' => 'token', 'country_code' => '+1', 'phone' => '5551234567', 'user_type' => 'rider',
        ])->assertStatus(422)->assertJsonPath('error_code', 'phone_mismatch');

        $this->assertSame(0, User::count());
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyGoogle')->andThrow(new ApiException('Invalid or expired sign-in token.', 401, 'invalid_token')));

        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'google', 'id_token' => 'bad', 'user_type' => 'rider'])
            ->assertUnauthorized()->assertJsonPath('error_code', 'invalid_token');
    }

    public function test_google_signup_needs_phone_to_complete_profile(): void
    {
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyGoogle')->andReturn([
            'id' => 'g-123', 'email' => 'ann@example.com', 'name' => 'Ann Lee', 'avatar' => 'https://lh3.googleusercontent.com/a.png',
        ]));

        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'google', 'id_token' => 't', 'user_type' => 'rider'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.name', 'Ann Lee')
            ->assertJsonPath('data.user.email_verified', true)
            ->assertJsonPath('data.user.phone', null)
            ->assertJsonPath('data.user.avatar_url', 'https://lh3.googleusercontent.com/a.png')
            ->assertJsonPath('data.user.is_profile_complete', false);

        // Second login finds the same account by provider id.
        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'google', 'id_token' => 't', 'user_type' => 'rider'])
            ->assertOk()->assertJsonPath('data.is_new_user', false);
        $this->assertSame(1, User::count());
    }

    public function test_a_social_signup_gets_the_default_phone_countrys_code_until_it_adds_a_phone(): void
    {
        config(['ridex.localization.default_country' => 'BD']);
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyGoogle')->andReturn([
            'id' => 'g-1', 'email' => 'ann@example.com', 'name' => 'Ann Lee', 'avatar' => null,
        ]));

        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'google', 'id_token' => 't', 'user_type' => 'rider'])->assertOk();

        $this->assertSame('+880', User::sole()->country_code);
    }

    public function test_social_login_links_existing_account_by_verified_email(): void
    {
        $existing = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551234567', 'email' => 'ann@example.com']);
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyApple')->andReturn([
            'id' => 'apple-1', 'email' => 'ann@example.com', 'name' => null, 'avatar' => null,
        ]));

        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'apple', 'id_token' => 't', 'user_type' => 'rider'])
            ->assertOk()->assertJsonPath('data.user.id', $existing->id)->assertJsonPath('data.is_new_user', false);

        $this->assertSame('apple', $existing->fresh()->social_provider);
    }

    public function test_apple_name_from_app_is_used_on_first_signup(): void
    {
        $this->mock(IdTokenVerifier::class, fn (MockInterface $m) => $m->shouldReceive('verifyApple')->andReturn([
            'id' => 'apple-2', 'email' => null, 'name' => null, 'avatar' => null,
        ]));

        $this->api()->postJson('/api/v1/auth/social', ['provider' => 'apple', 'id_token' => 't', 'user_type' => 'driver', 'name' => 'Sam Park'])
            ->assertOk()->assertJsonPath('data.user.name', 'Sam Park');
    }
}
