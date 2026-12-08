<?php

namespace Tests\Feature\Payment;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentGateways;
use App\Services\Payment\PaymentService;
use Database\Seeders\AdminRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BkashGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private const TOP_UP = 500;

    private User $rider;

    /** What bKash's status call answers now; a test moves it along as the rider acts on bKash's page. */
    private string $bkashStatus = 'Initiated';

    /** Whether bKash accepts the execute call (only once the rider approved). */
    private bool $approved = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ridex.auth.demo_mode' => false,
            'ridex.currency.code' => 'BDT',
            'ridex.currency.decimals' => 2,
            'ridex.payment.bkash' => ['enabled' => true, 'mode' => 'sandbox', 'app_key' => 'app-key', 'app_secret' => 'app-secret', 'username' => 'merchant', 'password' => 'merchant-pass'],
        ]);
        $this->rider = User::create(['user_type' => 'rider', 'country_code' => '+880', 'phone' => '1712345678', 'name' => 'Rahim']);
        $this->fakeBkash();
    }

    /** A bKash sandbox stand-in: token grant, create, status, execute and refund. */
    private function fakeBkash(): void
    {
        Http::fake([
            self::API.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'id-token-1', 'expires_in' => 3600]),
            self::API.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR0011abc', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=TR0011abc', 'transactionStatus' => 'Initiated']),
            self::API.'/payment/status' => fn () => Http::response(['statusCode' => '0000', 'paymentID' => 'TR0011abc', 'transactionStatus' => $this->bkashStatus,
                'amount' => '500.00', 'currency' => 'BDT', 'trxID' => $this->bkashStatus === 'Completed' ? 'TRX9001' : null]),
            self::API.'/execute' => function () {
                if (! $this->approved || $this->bkashStatus === 'Completed') {
                    return Http::response(['statusCode' => '2056', 'statusMessage' => 'Invalid Payment State']);
                }
                $this->bkashStatus = 'Completed';

                return Http::response(['statusCode' => '0000', 'paymentID' => 'TR0011abc', 'trxID' => 'TRX9001', 'transactionStatus' => 'Completed', 'amount' => '500.00', 'currency' => 'BDT']);
            },
            self::API.'/payment/refund' => Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RFD7001', 'amount' => '200.00', 'currency' => 'BDT']),
        ]);
    }

    private function topUp(): Payment
    {
        return app(PaymentService::class)->topUp($this->rider, self::TOP_UP, 'bkash');
    }

    public function test_checkout_creates_a_bkash_payment_in_taka_with_one_token(): void
    {
        $payment = $this->topUp();
        $this->topUp();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::API.'/token/grant'
            && $r->hasHeader('username', 'merchant') && $r->hasHeader('password', 'merchant-pass')
            && $r['app_key'] === 'app-key' && $r['app_secret'] === 'app-secret');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::API.'/create'
            && $r->hasHeader('Authorization', 'id-token-1') && $r->hasHeader('X-App-Key', 'app-key')
            && $r['amount'] === '500.00' && $r['currency'] === 'BDT' && $r['intent'] === 'sale' && $r['mode'] === '0011'
            && $r['merchantInvoiceNumber'] === $payment->uuid && $r['callbackURL'] === route('payments.return', $payment->uuid));
        // The token is cached: two checkouts, one grant.
        Http::assertSentCount(3);
        $this->assertSame('https://sandbox.payment.bkash.com/?paymentId=TR0011abc', $payment->gateway_response['checkout_url']);
    }

    public function test_bkash_is_offered_only_with_taka_as_the_store_currency(): void
    {
        $this->assertArrayHasKey('bkash', app(PaymentGateways::class)->available());
        $this->assertSame('bKash', app(PaymentGateways::class)->available()['bkash']->label());

        config(['ridex.currency.code' => 'USD']);
        $this->assertArrayNotHasKey('bkash', app(PaymentGateways::class)->available());
    }

    public function test_an_approved_payment_is_executed_once_when_the_app_confirms(): void
    {
        $payment = $this->topUp();
        $this->approved = true;

        // The app's web view stops at the return URL and sends what bKash added to it.
        $this->actingAsUser($this->rider)->api()->postJson("/api/v1/payments/{$payment->uuid}/confirm", [
            'return_query' => ['paymentID' => 'TR0011abc', 'status' => 'success', 'signature' => str_repeat('s', 300)],
        ])->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame('TRX9001', $payment->fresh()->gateway_transaction_id);
        $this->assertSame((float) self::TOP_UP, (float) $this->rider->fresh()->wallet_balance);
        // A second confirm (or the return page) doesn't execute or credit again.
        $this->api()->postJson("/api/v1/payments/{$payment->uuid}/confirm")->assertOk();
        $this->get(route('payments.return', $payment->uuid).'?paymentID=TR0011abc&status=success')->assertOk();
        Http::assertSentCount(4); // grant, create, status, execute
        $this->assertSame((float) self::TOP_UP, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_a_cancel_on_bkash_page_fails_the_payment_without_executing(): void
    {
        $payment = $this->topUp();

        $this->get(route('payments.return', $payment->uuid).'?paymentID=TR0011abc&status=cancel')->assertOk();

        $this->assertSame('failed', $payment->fresh()->status->value);
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === self::API.'/execute');
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_a_payment_not_yet_approved_stays_pending(): void
    {
        $payment = $this->topUp();

        // bKash refuses to execute it, so nothing is paid until the rider approves.
        $this->assertSame('pending', app(PaymentService::class)->confirm($payment)->status->value);

        $this->approved = true;
        $this->assertSame('paid', app(PaymentService::class)->confirm($payment->fresh())->status->value);
    }

    public function test_a_refund_goes_back_through_bkash_by_transaction_id(): void
    {
        $this->seed(AdminRolePermissionSeeder::class);
        $admin = Admin::create(['admin_role_id' => AdminRole::where('slug', AdminRole::SUPER_ADMIN)->value('id'), 'name' => 'Boss',
            'email' => 'boss@test.local', 'password' => 'secret-pass-1', 'is_active' => true]);
        $payment = $this->topUp();
        $this->approved = true;
        $payment = app(PaymentService::class)->confirm($payment);

        $refunded = app(PaymentService::class)->refund($payment, 200, $admin, 'Asked by the rider');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::API.'/payment/refund'
            && $r['paymentID'] === 'TR0011abc' && $r['trxID'] === 'TRX9001' && $r['amount'] === '200.00');
        $this->assertSame('partially_refunded', $refunded->status->value);
        $this->assertSame(300.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_bkash_has_no_webhook(): void
    {
        // The webhook route only accepts gateways that send webhooks.
        $this->api()->postJson('/api/v1/webhooks/payments/bkash', ['paymentID' => 'TR0011abc'])->assertNotFound();
        $this->assertFalse(app(PaymentGateways::class)->all()['bkash']->receivesWebhooks());
    }
}
