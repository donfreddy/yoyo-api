<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentGateways;
use App\Services\Payment\PaymentService;
use App\Services\Payment\SavedCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GatewayTest extends TestCase
{
    use RefreshDatabase;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ridex.auth.demo_mode' => false,
            'ridex.currency.code' => 'USD',
            'ridex.currency.decimals' => 2,
            'ridex.payment.stripe' => ['enabled' => true, 'secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'],
            'ridex.payment.razorpay' => ['enabled' => true, 'key_id' => 'rzp_test_1', 'key_secret' => 'rzp_secret', 'webhook_secret' => 'rzp_hook'],
            'ridex.payment.paypal' => ['enabled' => true, 'mode' => 'sandbox', 'client_id' => 'pp_id', 'client_secret' => 'pp_secret', 'webhook_id' => 'WH-1'],
            'ridex.payment.flutterwave' => ['enabled' => true, 'secret_key' => 'FLWSECK_TEST', 'webhook_hash' => 'flw_hash'],
        ]);
        $this->rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5551234567', 'name' => 'Rita']);
    }

    private function topUp(string $gateway, float $amount = 25): Payment
    {
        return app(PaymentService::class)->topUp($this->rider, $amount, $gateway);
    }

    public function test_stripe_checkout_session_is_created_in_cents_for_the_riders_customer(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_1']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response(['id' => 'cs_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1', 'status' => 'complete']),
        ]);

        $payment = $this->topUp('stripe', 25.5);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $r['line_items'][0]['price_data']['unit_amount'] === 2550
            && $r['customer'] === 'cus_1'
            && $r['metadata']['payment_uuid'] === $payment->uuid
            && $r->hasHeader('Authorization', 'Bearer sk_test_1'));
        $this->assertSame('https://checkout.stripe.com/c/cs_1', $payment->gateway_response['checkout_url']);
        $this->assertSame('cus_1', $this->rider->fresh()->stripe_customer_id);

        $paid = app(PaymentService::class)->confirm($payment);
        $this->assertSame('paid', $paid->status->value);
        $this->assertSame('pi_1', $paid->gateway_transaction_id); // the charge id, for refunds
        $this->assertSame(25.5, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_stripe_webhooks_need_a_valid_signature_and_are_rechecked_with_the_api(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_1']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response(['id' => 'cs_1', 'payment_status' => 'unpaid', 'status' => 'open']),
        ]);
        $payment = $this->topUp('stripe');
        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['mode' => 'payment', 'payment_status' => 'paid', 'metadata' => ['payment_uuid' => $payment->uuid]]]]);
        $timestamp = time();

        $this->call('POST', '/api/v1/webhooks/payments/stripe', server: ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=forged", 'CONTENT_TYPE' => 'application/json'], content: $body)
            ->assertStatus(400)->assertJsonPath('error_code', 'invalid_signature');

        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", 'whsec_1');
        $this->call('POST', '/api/v1/webhooks/payments/stripe', server: ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json'], content: $body)
            ->assertOk();

        // The payload claimed "paid", but Stripe's API says unpaid: nothing is credited.
        $this->assertSame('pending', $payment->fresh()->status->value);
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_razorpay_payment_link_and_signed_webhook(): void
    {
        Http::fake([
            'api.razorpay.com/v1/payment_links' => Http::response(['id' => 'plink_1', 'short_url' => 'https://rzp.io/i/abc']),
            'api.razorpay.com/v1/payment_links/plink_1' => Http::response(['id' => 'plink_1', 'status' => 'paid', 'payments' => [['payment_id' => 'pay_1']]]),
        ]);
        $payment = $this->topUp('razorpay', 10);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payment_links') && $r['amount'] === 1000 && $r['reference_id'] === $payment->uuid);

        $body = json_encode(['event' => 'payment_link.paid', 'payload' => ['payment_link' => ['entity' => ['reference_id' => $payment->uuid]]]]);
        $this->call('POST', '/api/v1/webhooks/payments/razorpay', server: ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'rzp_hook'), 'CONTENT_TYPE' => 'application/json'], content: $body)->assertOk();

        $this->assertSame('pay_1', $payment->fresh()->gateway_transaction_id);
        $this->assertSame(10.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_paypal_order_is_captured_when_the_rider_returns(): void
    {
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
            'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]]),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'APPROVED']),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1/capture' => Http::response(['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP1']]]]]]),
        ]);

        $payment = $this->topUp('paypal', 12);
        $this->assertStringContainsString('token=ORDER1', $payment->gateway_response['checkout_url']);

        $this->get(route('payments.return', $payment->uuid))->assertOk()->assertSee(__('Payment successful'));
        $this->assertSame('CAP1', $payment->fresh()->gateway_transaction_id);
        $this->assertSame(12.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_flutterwave_verifies_amount_and_currency_before_crediting(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/payments' => Http::response(['status' => 'success', 'data' => ['link' => 'https://checkout.flutterwave.com/v3/hosted/pay/x']]),
            'api.flutterwave.com/v3/transactions/verify_by_reference*' => Http::sequence()
                ->push(['data' => ['id' => 77, 'status' => 'successful', 'amount' => 1, 'currency' => 'USD']])   // underpaid
                ->push(['data' => ['id' => 77, 'status' => 'successful', 'amount' => 15, 'currency' => 'USD']]),
        ]);
        $payment = $this->topUp('flutterwave', 15);

        $this->call('POST', '/api/v1/webhooks/payments/flutterwave', server: ['HTTP_VERIF_HASH' => 'wrong', 'CONTENT_TYPE' => 'application/json'], content: json_encode(['data' => ['tx_ref' => $payment->uuid]]))->assertStatus(400);
        $this->call('POST', '/api/v1/webhooks/payments/flutterwave', server: ['HTTP_VERIF_HASH' => 'flw_hash', 'CONTENT_TYPE' => 'application/json'], content: json_encode(['data' => ['tx_ref' => $payment->uuid]]))->assertOk();
        $this->assertSame('pending', $payment->fresh()->status->value);

        app(PaymentService::class)->confirm($payment->fresh());
        $this->assertSame('paid', $payment->fresh()->status->value);
        $this->assertSame('77', $payment->fresh()->gateway_transaction_id);
    }

    public function test_refunds_go_back_through_the_gateway_and_top_ups_leave_the_wallet(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_1']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response(['id' => 'cs_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']),
            'api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded']),
        ]);
        $payment = app(PaymentService::class)->confirm($this->topUp('stripe', 30));
        $role = AdminRole::create(['slug' => 'finance', 'name' => 'Finance']);
        $admin = Admin::create(['admin_role_id' => $role->id, 'name' => 'F', 'email' => 'f@test.local', 'password' => 'secret-pass']);

        $refunded = app(PaymentService::class)->refund($payment, 10, $admin, 'Asked by rider');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refunds') && $r['payment_intent'] === 'pi_1' && $r['amount'] === 1000);
        $this->assertSame('partially_refunded', $refunded->status->value);
        $this->assertSame(20.0, (float) $this->rider->fresh()->wallet_balance);

        $this->expectException(ApiException::class);
        app(PaymentService::class)->refund($refunded, 25, $admin); // more than is left
    }

    public function test_saved_cards_mirror_stripe_and_card_rides_are_charged_off_session(): void
    {
        $this->rider->forceFill(['stripe_customer_id' => 'cus_1'])->save();
        Http::fake([
            'api.stripe.com/v1/customers/cus_1/payment_methods*' => Http::response(['data' => [
                ['id' => 'pm_1', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030]],
            ]]),
            'api.stripe.com/v1/payment_intents' => Http::sequence()
                ->push(['error' => ['message' => 'Your card was declined.', 'payment_intent' => ['id' => 'pi_x', 'status' => 'requires_payment_method']]], 402)
                ->push(['id' => 'pi_2', 'status' => 'succeeded']),
        ]);

        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/rider/saved-cards')->assertOk()
            ->assertJsonPath('data.0.last4', '4242')->assertJsonPath('data.0.is_default', true);

        $card = $this->rider->savedCards()->first();
        $payment = Payment::create(['user_id' => $this->rider->id, 'purpose' => PaymentPurpose::WalletTopup, 'method' => PaymentMethod::Card, 'gateway' => 'stripe', 'amount' => 9, 'currency' => 'USD', 'status' => 'pending']);
        $stripe = app(PaymentGateways::class)->card();

        $declined = $stripe->chargeSavedCard($payment, $card);
        $this->assertFalse($declined->isPaid());
        $this->assertSame('Your card was declined.', $declined->failureReason);
        $this->assertTrue($stripe->chargeSavedCard($payment, $card)->isPaid());
        // A retried charge reaches Stripe with the same key, so Stripe answers it instead of charging again.
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/payment_intents') && $request->header('Idempotency-Key') === ["ride-charge-{$payment->uuid}-900"]);

        Http::fake(['api.stripe.com/v1/payment_methods/pm_1/detach' => Http::response(['id' => 'pm_1'])]);
        app(SavedCardService::class)->remove($this->rider, $card);
        $this->assertSoftDeleted($card);
    }
}
