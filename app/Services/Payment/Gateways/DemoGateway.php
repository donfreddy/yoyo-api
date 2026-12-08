<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Test-only gateway, offered while RIDEX_DEMO_MODE is on: a local page with "Pay" and "Decline"
 * buttons, so top-ups, ride payments and tips can be tried end to end without provider keys.
 */
class DemoGateway implements PaymentGateway
{
    /** gateway_response key the demo page writes its outcome to. */
    public const RESULT_KEY = 'demo_result';

    /** Key "demo", stored on payments made through the test page. */
    public function name(): string
    {
        return 'demo';
    }

    /** Picker label that marks the option as a test payment. */
    public function label(): string
    {
        return __('Demo payment (test mode)');
    }

    /** Offered only while demo mode (the auth.demo_mode setting) is on; it needs no keys. */
    public function isConfigured(): bool
    {
        return (bool) setting('auth.demo_mode');
    }

    /** None, so the demo gateway is left out of Admin → Payment Configuration. */
    public function settingsFields(): array
    {
        return [];
    }

    /** A signed link to the local demo page, valid for the payment.checkout_ttl_minutes setting. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession
    {
        $url = URL::temporarySignedRoute('payments.demo', now()->addMinutes((int) setting('payment.checkout_ttl_minutes')), ['payment' => $payment->uuid]);

        return new CheckoutSession($url, 'demo_'.$payment->uuid);
    }

    /** Paid or declined as chosen on the demo page, pending until then; always failed once demo mode is switched off. */
    public function status(Payment $payment): GatewayResult
    {
        // A link opened while demo mode was on must not credit anything once it is switched off.
        if (! $this->isConfigured()) {
            return GatewayResult::failed(__('Demo payments are switched off.'));
        }

        return match ($payment->gateway_response[self::RESULT_KEY] ?? null) {
            'paid' => GatewayResult::paid('demo_'.$payment->uuid),
            'declined' => GatewayResult::failed(__('The demo payment was declined.')),
            default => GatewayResult::pending(),
        };
    }

    /** No: the demo page records its result directly. */
    public function receivesWebhooks(): bool
    {
        return false;
    }

    /** Always null: the demo page records its result directly, so there are no webhooks. */
    public function webhookPaymentUuid(Request $request): ?string
    {
        return null;
    }

    /** Always succeeds with a made-up refund id; no money moves. */
    public function refund(Payment $payment, float $amount): GatewayResult
    {
        return GatewayResult::paid('demo_refund_'.Str::lower(Str::random(8)));
    }
}
