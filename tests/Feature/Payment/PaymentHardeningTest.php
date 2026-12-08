<?php

namespace Tests\Feature\Payment;

use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Payment;
use App\Services\Payment\Gateways\DemoGateway;
use App\Services\Payment\PaymentService;
use Tests\Feature\Ride\RideTestCase;

class PaymentHardeningTest extends RideTestCase
{
    private const TOP_UP = 20.0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ridex.auth.demo_mode' => true, 'ridex.wallet.min_topup' => 5, 'ridex.wallet.max_balance' => 500]);
    }

    /** A demo top-up the rider has "paid" on the demo page (not yet confirmed). */
    private function paidOnDemoPage(): Payment
    {
        $payment = app(PaymentService::class)->topUp($this->rider, self::TOP_UP, 'demo');
        $payment->update(['gateway_response' => [DemoGateway::RESULT_KEY => 'paid']]);

        return $payment;
    }

    private function admin(): Admin
    {
        $role = AdminRole::create(['slug' => 'finance', 'name' => 'Finance']);

        return Admin::create(['admin_role_id' => $role->id, 'name' => 'F', 'email' => 'f@test.local', 'password' => 'secret-pass']);
    }

    public function test_a_demo_link_stops_working_once_demo_mode_is_off(): void
    {
        $this->actingAsUser($this->rider);
        $checkoutUrl = $this->api()->postJson('/api/v1/payments/wallet/top-up', ['amount' => self::TOP_UP, 'gateway' => 'demo'])->assertCreated()->json('data.checkout_url');
        $payment = Payment::sole();
        $payment->update(['gateway_response' => [DemoGateway::RESULT_KEY => 'paid']]);

        config(['ridex.auth.demo_mode' => false]);

        $this->get($checkoutUrl)->assertNotFound();
        $this->post($checkoutUrl, ['result' => 'paid'])->assertNotFound();
        $this->assertNotSame('paid', app(PaymentService::class)->confirm($payment)->status->value);
        $this->assertSame(0.0, (float) $this->rider->fresh()->wallet_balance);
    }

    public function test_a_refund_from_a_stale_copy_cannot_pay_out_twice(): void
    {
        $payment = app(PaymentService::class)->confirm($this->paidOnDemoPage());
        [$first, $second] = [$payment->fresh(), $payment->fresh()]; // two admins opened the same page
        $admin = $this->admin();

        app(PaymentService::class)->refund($first, self::TOP_UP, $admin);

        $this->expectException(ApiException::class);
        app(PaymentService::class)->refund($second, self::TOP_UP, $admin);
    }

    public function test_a_replayed_confirmation_after_a_refund_changes_nothing(): void
    {
        $payment = app(PaymentService::class)->confirm($this->paidOnDemoPage());
        app(PaymentService::class)->refund($payment, self::TOP_UP, $this->admin());
        $balance = (float) $this->rider->fresh()->wallet_balance;

        $replayed = app(PaymentService::class)->confirm($payment->fresh());

        $this->assertSame('refunded', $replayed->status->value);
        $this->assertSame($balance, (float) $this->rider->fresh()->wallet_balance);
    }
}
