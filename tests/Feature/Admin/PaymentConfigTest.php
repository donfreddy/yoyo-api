<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class PaymentConfigTest extends AdminTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'methods' => ['cash' => 1, 'wallet' => 1, 'card' => 0, 'online' => 1],
            'limits' => [
                'wallet_min_topup' => 5, 'wallet_max_balance' => 500, 'wallet_min_withdrawal' => 20,
                'wallet_driver_min_balance' => -50, 'payment_max_tip' => 50, 'payment_checkout_ttl_minutes' => 30,
            ],
            'tips_enabled' => 1,
            'gateways' => [
                'stripe' => ['enabled' => 0],
                'razorpay' => ['enabled' => 0],
                'paypal' => ['enabled' => 0, 'mode' => 'sandbox'],
                'flutterwave' => ['enabled' => 0],
                'bkash' => ['enabled' => 0, 'mode' => 'sandbox'],
            ],
        ], $overrides);
    }

    public function test_only_super_admins_manage_payment_configuration(): void
    {
        $this->actingAsAdmin('finance');
        $this->get('/admin/payment-config')->assertForbidden();

        $this->actingAsAdmin();
        $this->get('/admin/payment-config')->assertOk()
            ->assertSee(__('Payment methods'))
            ->assertSee('Razorpay')->assertSee('PayPal')->assertSee('Flutterwave')
            ->assertSee(route('api.v1.webhooks.payments', 'stripe'));
        $this->get('/admin')->assertSee(route('admin.payment-config.edit'));
    }

    public function test_enabling_a_gateway_needs_its_keys_and_secrets_are_stored_encrypted(): void
    {
        $this->actingAsAdmin();

        $this->put('/admin/payment-config', $this->payload(['gateways' => ['razorpay' => ['enabled' => 1]]]))
            ->assertSessionHasErrors(['gateways.razorpay.key_id', 'gateways.razorpay.key_secret']);

        $this->put('/admin/payment-config', $this->payload(['gateways' => ['razorpay' => [
            'enabled' => 1, 'key_id' => 'rzp_test_123', 'key_secret' => 'super-secret-9876',
        ]]]))->assertRedirect('/admin/payment-config')->assertSessionHasNoErrors();

        $row = Setting::where('key', 'payment.razorpay.key_secret')->first();
        $this->assertTrue($row->is_encrypted);
        $this->assertStringNotContainsString('super-secret', $row->getRawOriginal('value'));
        $this->assertSame('super-secret-9876', setting('payment.razorpay.key_secret'));
        $cached = serialize(Cache::get(Setting::CACHE_KEY));
        $this->assertStringContainsString($row->getRawOriginal('value'), $cached);
        $this->assertStringNotContainsString('super-secret', $cached);

        // The page shows only the last characters; a blank field keeps the saved secret.
        $this->get('/admin/payment-config')->assertSee('9876')->assertDontSee('super-secret-9876');
        $this->put('/admin/payment-config', $this->payload(['gateways' => ['razorpay' => ['enabled' => 1, 'key_id' => 'rzp_test_123']]]))->assertSessionHasNoErrors();
        $this->assertSame('super-secret-9876', setting('payment.razorpay.key_secret'));

        // Removing a required secret of an enabled gateway is refused; disabling first allows it.
        $this->put('/admin/payment-config', $this->payload(['gateways' => ['razorpay' => ['enabled' => 1, 'key_id' => 'rzp_test_123', 'clear' => ['key_secret' => 1]]]]))
            ->assertSessionHasErrors('gateways.razorpay.key_secret');
        $this->put('/admin/payment-config', $this->payload(['gateways' => ['razorpay' => ['enabled' => 0, 'clear' => ['key_secret' => 1]]]]))->assertSessionHasNoErrors();
        $this->assertTrue(blank(setting('payment.razorpay.key_secret'))); // falls back to .env (empty here)
    }

    public function test_the_apps_offer_exactly_what_is_switched_on(): void
    {
        config(['ridex.auth.demo_mode' => false]);
        $rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551230000']);
        $this->actingAsAdmin();

        $this->put('/admin/payment-config', $this->payload([
            'methods' => ['cash' => 0],
            'limits' => ['wallet_min_topup' => 10],
            'gateways' => ['razorpay' => ['enabled' => 1, 'key_id' => 'rzp_test_1', 'key_secret' => 'secret']],
        ]))->assertSessionHasNoErrors();

        $this->actingAsUser($rider);
        $methods = $this->api()->getJson('/api/v1/payments/methods')->assertOk()->json('data');

        $this->assertSame(['wallet', 'online'], array_column($methods['methods'], 'method'));
        $this->assertSame(['razorpay'], array_column($methods['methods'][1]['gateways'], 'name'));
        $this->assertEquals(10, $methods['min_topup']);
        $this->assertEquals(50, $methods['max_tip']);
    }

    public function test_limits_are_validated(): void
    {
        $this->actingAsAdmin();

        $this->put('/admin/payment-config', $this->payload(['limits' => ['wallet_max_balance' => 1, 'wallet_driver_min_balance' => 10]]))
            ->assertSessionHasErrors(['limits.wallet_max_balance', 'limits.wallet_driver_min_balance']);
    }

    public function test_bkash_is_set_up_with_its_four_credentials_and_needs_no_webhook(): void
    {
        $this->actingAsAdmin();
        $this->get('/admin/payment-config')->assertOk()->assertSee('bKash')
            ->assertSee(__('No webhook needed: payments are confirmed when the rider returns from the payment page.'))
            ->assertDontSee(route('api.v1.webhooks.payments', 'bkash'));

        $this->put('/admin/payment-config', $this->payload(['gateways' => ['bkash' => ['enabled' => 1, 'mode' => 'sandbox']]]))
            ->assertSessionHasErrors(['gateways.bkash.app_key', 'gateways.bkash.app_secret', 'gateways.bkash.username', 'gateways.bkash.password']);

        $this->put('/admin/payment-config', $this->payload(['gateways' => ['bkash' => [
            'enabled' => 1, 'mode' => 'sandbox', 'app_key' => 'app-key', 'app_secret' => 'secret-app-1', 'username' => 'merchant', 'password' => 'secret-pass-2',
        ]]]))->assertRedirect('/admin/payment-config')->assertSessionHasNoErrors();
        $this->assertTrue(Setting::where('key', 'payment.bkash.password')->value('is_encrypted'));
        $this->assertSame('secret-pass-2', setting('payment.bkash.password'));
    }
}
