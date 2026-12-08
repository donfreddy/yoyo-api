<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\InvalidWebhookException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Razorpay Payment Links (UPI, cards, netbanking, wallets). */
class RazorpayGateway extends HostedGateway
{
    private const API = 'https://api.razorpay.com/v1';

    // Razorpay rejects links that expire in less than 15 minutes.
    private const MIN_LINK_MINUTES = 16;

    /** Key "razorpay" used in routes, settings and payments.gateway. */
    public function name(): string
    {
        return 'razorpay';
    }

    /** Key ID and key secret (both required) and the webhook secret that X-Razorpay-Signature is checked with. */
    public function settingsFields(): array
    {
        return [
            'key_id' => ['label' => __('Key ID'), 'required' => true, 'hint' => 'rzp_live_… / rzp_test_…'],
            'key_secret' => ['label' => __('Key secret'), 'secret' => true, 'required' => true],
            'webhook_secret' => ['label' => __('Webhook secret'), 'secret' => true],
        ];
    }

    /** Creates a Payment Link (Razorpay sends no SMS or email) that expires after the checkout TTL, at least MIN_LINK_MINUTES. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession
    {
        $link = $this->ensureOk($this->client()->post('/payment_links', [
            'amount' => $this->minorUnits($payment->amount),
            'currency' => $payment->currency,
            'description' => $this->description($payment),
            'reference_id' => $payment->uuid,
            'customer' => array_filter(['name' => $payer->name, 'contact' => $payer->full_phone, 'email' => $payer->email]),
            'notify' => ['sms' => false, 'email' => false],
            'reminder_enable' => false,
            'expire_by' => now()->addMinutes(max(self::MIN_LINK_MINUTES, (int) setting('payment.checkout_ttl_minutes')))->timestamp,
            'callback_url' => $returnUrl,
            'callback_method' => 'get',
        ]), 'checkout');

        return new CheckoutSession($link['short_url'], $link['id']);
    }

    /** Reads the payment link: paid (with the first payment's id), cancelled or expired as failed, anything else pending. */
    public function status(Payment $payment): GatewayResult
    {
        $link = $this->ensureOk($this->client()->get('/payment_links/'.$this->checkoutReference($payment)), 'status');

        return match ($link['status'] ?? null) {
            'paid' => GatewayResult::paid($link['payments'][0]['payment_id'] ?? null, $link),
            'cancelled', 'expired' => GatewayResult::failed(__('The payment link expired.'), $link),
            default => GatewayResult::pending($link),
        };
    }

    /** Checks the HMAC-SHA256 X-Razorpay-Signature (throws InvalidWebhookException); returns our uuid for payment_link.* events only. */
    public function webhookPaymentUuid(Request $request): ?string
    {
        $secret = (string) $this->config('webhook_secret');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if ($secret === '' || ! hash_equals($expected, (string) $request->header('X-Razorpay-Signature'))) {
            throw new InvalidWebhookException('Invalid Razorpay signature');
        }

        return str_starts_with((string) $request->json('event'), 'payment_link.')
            ? $request->json('payload.payment_link.entity.reference_id')
            : null;
    }

    /** Refunds all or part of the payment in minor units; only a "failed" refund status counts as declined. */
    public function refund(Payment $payment, float $amount): GatewayResult
    {
        $refund = $this->ensureOk($this->client()->post("/payments/{$payment->gateway_transaction_id}/refund", [
            'amount' => $this->minorUnits($amount),
        ]), 'refund');

        return ($refund['status'] ?? null) === 'failed'
            ? GatewayResult::failed(__('The refund was declined.'), $refund)
            : GatewayResult::paid($refund['id'] ?? null, $refund);
    }

    /** JSON client for the Razorpay v1 API with the key ID and secret as basic auth. */
    private function client(): PendingRequest
    {
        return $this->http()->baseUrl(self::API)->asJson()->withBasicAuth((string) $this->config('key_id'), (string) $this->config('key_secret'));
    }
}
