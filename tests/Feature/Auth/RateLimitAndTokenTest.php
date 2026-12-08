<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RateLimitAndTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_differently_written_numbers_share_one_otp_limit(): void
    {
        config(['ridex.rate_limits.otp_per_phone' => 3]);
        $spellings = ['5550001234', '0555 000 1234', '555-000-1234', '(555) 0001234'];

        foreach (array_slice($spellings, 0, 3) as $phone) {
            $this->postJson('/api/v1/auth/otp/send', ['country_code' => '+1', 'phone' => $phone])->assertOk();
        }
        $this->postJson('/api/v1/auth/otp/send', ['country_code' => '001', 'phone' => $spellings[3]])->assertTooManyRequests();
    }

    public function test_sign_in_and_payment_callback_routes_are_throttled(): void
    {
        $middleware = fn (string $route) => Route::getRoutes()->getByName($route)->gatherMiddleware();

        $this->assertContains('throttle:sign-in', $middleware('api.v1.auth.firebase'));
        $this->assertContains('throttle:sign-in', $middleware('api.v1.auth.social'));
        $this->assertContains('throttle:gateway-callbacks', $middleware('api.v1.webhooks.payments'));
        $this->assertContains('throttle:gateway-callbacks', $middleware('payments.return'));
    }

    public function test_app_tokens_expire_after_the_configured_days(): void
    {
        $this->assertSame(90 * 24 * 60, config('sanctum.expiration'));
        $user = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550000009', 'name' => 'Rider']);
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(91)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
