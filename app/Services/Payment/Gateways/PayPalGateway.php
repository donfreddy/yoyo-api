<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\InvalidWebhookException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** PayPal Orders v2: the buyer approves on PayPal, then the order is captured server-side in status(). */
class PayPalGateway extends HostedGateway
{
    private const LIVE_API = 'https://api-m.paypal.com';

    private const SANDBOX_API = 'https://api-m.sandbox.paypal.com';

    // Refresh the OAuth token this long before PayPal expires it.
    private const TOKEN_MARGIN_SECONDS = 300;

    /** Key "paypal" used in routes, settings and payments.gateway. */
    public function name(): string
    {
        return 'paypal';
    }

    /** The brand's own spelling for the payment picker. */
    public function label(): string
    {
        return 'PayPal';
    }

    /** Sandbox or live mode, client ID and client secret (all required) and the webhook ID that webhook calls are verified with. */
    public function settingsFields(): array
    {
        return [
            'mode' => ['label' => __('Mode'), 'required' => true, 'options' => ['sandbox' => __('Sandbox (testing)'), 'live' => __('Live')]],
            'client_id' => ['label' => __('Client ID'), 'required' => true],
            'client_secret' => ['label' => __('Client secret'), 'secret' => true, 'required' => true],
            'webhook_id' => ['label' => __('Webhook ID'), 'hint' => __('From your PayPal app’s webhook settings; used to verify webhook calls.')],
        ];
    }

    /** Creates a PayPal order to capture, tagged with our uuid; returns the payer-action (approval) link and the order id. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession
    {
        $order = $this->ensureOk($this->client()->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $payment->uuid,
                'custom_id' => $payment->uuid,
                'description' => $this->description($payment),
                'amount' => ['currency_code' => $payment->currency, 'value' => $this->majorAmount($payment->amount)],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => (string) setting('branding.app_name'),
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $returnUrl,
                'cancel_url' => $returnUrl,
            ]]],
        ]), 'checkout');

        $approveUrl = collect($order['links'] ?? [])->firstWhere('rel', 'payer-action')['href'] ?? null;

        return new CheckoutSession((string) $approveUrl, $order['id']);
    }

    /** Captures an approved order on the spot; COMPLETED is paid (with the capture id), VOIDED is failed, anything else pending. */
    public function status(Payment $payment): GatewayResult
    {
        $orderId = $this->checkoutReference($payment);
        $order = $this->ensureOk($this->client()->get("/v2/checkout/orders/{$orderId}"), 'status');

        if (($order['status'] ?? null) === 'APPROVED') {
            $order = $this->ensureOk($this->client()->withBody('{}')->post("/v2/checkout/orders/{$orderId}/capture"), 'capture');
        }

        return match ($order['status'] ?? null) {
            'COMPLETED' => GatewayResult::paid($order['purchase_units'][0]['payments']['captures'][0]['id'] ?? null, $order),
            'VOIDED' => GatewayResult::failed(__('The PayPal order was cancelled.'), $order),
            default => GatewayResult::pending($order),
        };
    }

    /** Asks PayPal to verify the webhook signature and returns our uuid; throws InvalidWebhookException without a webhook ID or on failure. */
    public function webhookPaymentUuid(Request $request): ?string
    {
        $verification = $this->client()->post('/v1/notifications/verify-webhook-signature', [
            'auth_algo' => $request->header('PAYPAL-AUTH-ALGO'),
            'cert_url' => $request->header('PAYPAL-CERT-URL'),
            'transmission_id' => $request->header('PAYPAL-TRANSMISSION-ID'),
            'transmission_sig' => $request->header('PAYPAL-TRANSMISSION-SIG'),
            'transmission_time' => $request->header('PAYPAL-TRANSMISSION-TIME'),
            'webhook_id' => $this->config('webhook_id'),
            'webhook_event' => $request->json()->all(),
        ]);

        if (blank($this->config('webhook_id')) || $verification->json('verification_status') !== 'SUCCESS') {
            throw new InvalidWebhookException('Invalid PayPal signature');
        }

        return $request->json('resource.purchase_units.0.custom_id') ?? $request->json('resource.custom_id');
    }

    /** Refunds all or part of the capture; failed() when PayPal reports the refund cancelled or failed. */
    public function refund(Payment $payment, float $amount): GatewayResult
    {
        $refund = $this->ensureOk($this->client()->post("/v2/payments/captures/{$payment->gateway_transaction_id}/refund", [
            'amount' => ['currency_code' => $payment->currency, 'value' => $this->majorAmount($amount)],
        ]), 'refund');

        return ($refund['status'] ?? null) === 'CANCELLED' || ($refund['status'] ?? null) === 'FAILED'
            ? GatewayResult::failed(__('The refund was declined.'), $refund)
            : GatewayResult::paid($refund['id'] ?? null, $refund);
    }

    /** JSON client for the sandbox or live API, authenticated with the cached OAuth access token. */
    private function client(): PendingRequest
    {
        return $this->http()->baseUrl($this->baseUrl())->asJson()->withToken($this->accessToken());
    }

    /** OAuth client-credentials token, cached per client ID and environment for tokenTtl() seconds; throws ApiException (502) if refused. */
    private function accessToken(): string
    {
        $clientId = (string) $this->config('client_id');

        return Cache::remember('ridex.paypal.token.'.sha1($clientId.$this->baseUrl()), $this->tokenTtl(), function () use ($clientId) {
            $token = $this->ensureOk(
                $this->http()->baseUrl($this->baseUrl())->asForm()->withBasicAuth($clientId, (string) $this->config('client_secret'))
                    ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']),
                'authenticate'
            );

            return $token['access_token'];
        });
    }

    /** How long the access token is cached: an hour minus TOKEN_MARGIN_SECONDS. */
    private function tokenTtl(): int
    {
        // PayPal tokens live ~9 hours; an hour keeps the cache safely inside that.
        return 3600 - self::TOKEN_MARGIN_SECONDS;
    }

    /** The live API in live mode, otherwise the sandbox. */
    private function baseUrl(): string
    {
        return $this->config('mode') === 'live' ? self::LIVE_API : self::SANDBOX_API;
    }
}
