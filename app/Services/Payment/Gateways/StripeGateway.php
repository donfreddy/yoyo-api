<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Models\SavedCard;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\InvalidWebhookException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/**
 * Stripe Checkout. Riders can save cards on the hosted page (attached to their Stripe customer);
 * saved cards are charged off-session after card rides, and anything needing 3-D Secure falls back
 * to the hosted page.
 */
class StripeGateway extends HostedGateway
{
    private const API = 'https://api.stripe.com/v1';

    private const SIGNATURE_TOLERANCE_SECONDS = 300;

    // Stripe keeps a Checkout Session alive for 30 minutes at least.
    private const MIN_SESSION_MINUTES = 30;

    private const CARDS_PAGE_SIZE = 20;

    /** Key "stripe" used in routes, settings and payments.gateway; this gateway also powers the card method. */
    public function name(): string
    {
        return 'stripe';
    }

    /** Shown to riders as "Card" rather than the provider's name. */
    public function label(): string
    {
        return __('Card');
    }

    /** The secret key (required) and the webhook signing secret that Stripe-Signature is checked with. */
    public function settingsFields(): array
    {
        return [
            'secret_key' => ['label' => __('Secret key'), 'secret' => true, 'required' => true, 'hint' => 'sk_live_… / sk_test_…'],
            'webhook_secret' => ['label' => __('Webhook signing secret'), 'secret' => true, 'hint' => 'whsec_…'],
        ];
    }

    /** A Checkout Session on the payer's Stripe customer, tagged with our uuid and offering to save the card; open at least MIN_SESSION_MINUTES. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession
    {
        $session = $this->ensureOk($this->client()->post('/checkout/sessions', [
            'mode' => 'payment',
            'customer' => $this->customerId($payer),
            'client_reference_id' => $payment->uuid,
            'metadata' => ['payment_uuid' => $payment->uuid],
            'payment_intent_data' => ['metadata' => ['payment_uuid' => $payment->uuid]],
            'saved_payment_method_options' => ['payment_method_save' => 'enabled'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($payment->currency),
                    'unit_amount' => $this->minorUnits($payment->amount),
                    'product_data' => ['name' => $this->description($payment)],
                ],
            ]],
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
            'expires_at' => now()->addMinutes(max(self::MIN_SESSION_MINUTES, (int) setting('payment.checkout_ttl_minutes')))->timestamp,
        ]), 'checkout');

        return new CheckoutSession($session['url'], $session['id']);
    }

    /** Hosted page that only saves a card (no charge). */
    public function setupCheckout(User $user, string $returnUrl): CheckoutSession
    {
        $session = $this->ensureOk($this->client()->post('/checkout/sessions', [
            'mode' => 'setup',
            'customer' => $this->customerId($user),
            'payment_method_types' => ['card'],
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
        ]), 'card setup');

        return new CheckoutSession($session['url'], $session['id']);
    }

    /** Reads the Checkout Session: paid (with the PaymentIntent id), expired as failed, anything else pending. */
    public function status(Payment $payment): GatewayResult
    {
        $session = $this->ensureOk($this->client()->get('/checkout/sessions/'.$this->checkoutReference($payment)), 'status');

        return match (true) {
            in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true) => GatewayResult::paid($session['payment_intent'] ?? null, $session),
            ($session['status'] ?? null) === 'expired' => GatewayResult::failed(__('The payment page expired.'), $session),
            default => GatewayResult::pending($session),
        };
    }

    /**
     * Charges a saved card without the rider present; declines and 3-D Secure requests come back as failed. Keyed by ride
     * and amount, so a retried job gets Stripe's first answer instead of charging the card twice.
     */
    public function chargeSavedCard(Payment $payment, SavedCard $card): GatewayResult
    {
        $idempotencyKey = 'ride-charge-'.($payment->ride_id ?? $payment->uuid).'-'.$this->minorUnits($payment->amount);
        $response = $this->client()->withHeaders(['Idempotency-Key' => $idempotencyKey])->post('/payment_intents', [
            'amount' => $this->minorUnits($payment->amount),
            'currency' => strtolower($payment->currency),
            'customer' => $card->gateway_customer_id,
            'payment_method' => $card->gateway_payment_method_id,
            'off_session' => 'true',
            'confirm' => 'true',
            'metadata' => ['payment_uuid' => $payment->uuid],
        ]);

        $intent = $response->json('error.payment_intent') ?? $response->json() ?? [];

        return ($intent['status'] ?? null) === 'succeeded'
            ? GatewayResult::paid($intent['id'], $intent)
            : GatewayResult::failed($response->json('error.message') ?? __('The card could not be charged.'), $intent);
    }

    /** Verifies Stripe-Signature (throws InvalidWebhookException); returns our uuid for checkout.session.* events of payment sessions only. */
    public function webhookPaymentUuid(Request $request): ?string
    {
        $this->verifySignature($request->getContent(), (string) $request->header('Stripe-Signature'));

        $object = $request->json('data.object', []);

        return str_starts_with((string) $request->json('type'), 'checkout.session.') && ($object['mode'] ?? null) === 'payment'
            ? ($object['metadata']['payment_uuid'] ?? $object['client_reference_id'] ?? null)
            : null;
    }

    /** Refunds all or part of the PaymentIntent with an idempotency key; a succeeded or pending refund counts as done. */
    public function refund(Payment $payment, float $amount): GatewayResult
    {
        // Same payment + same amount already refunded = same key, so a retried request refunds only once.
        $idempotencyKey = "refund-{$payment->uuid}-{$payment->refunded_amount}";
        $refund = $this->ensureOk($this->client()->withHeaders(['Idempotency-Key' => $idempotencyKey])->post('/refunds', [
            'payment_intent' => $payment->gateway_transaction_id,
            'amount' => $this->minorUnits($amount),
        ]), 'refund');

        return in_array($refund['status'] ?? null, ['succeeded', 'pending'], true)
            ? GatewayResult::paid($refund['id'], $refund)
            : GatewayResult::failed($refund['failure_reason'] ?? __('The refund was declined.'), $refund);
    }

    /** @return array<int, array{payment_method_id: string, brand: ?string, last4: string, exp_month: ?int, exp_year: ?int}> */
    public function savedCards(User $user): array
    {
        if (! $user->stripe_customer_id) {
            return [];
        }

        $methods = $this->ensureOk($this->client()->get("/customers/{$user->stripe_customer_id}/payment_methods", [
            'type' => 'card',
            'limit' => self::CARDS_PAGE_SIZE,
        ]), 'list cards');

        return array_map(fn (array $method) => [
            'payment_method_id' => $method['id'],
            'brand' => $method['card']['brand'] ?? null,
            'last4' => (string) ($method['card']['last4'] ?? ''),
            'exp_month' => $method['card']['exp_month'] ?? null,
            'exp_year' => $method['card']['exp_year'] ?? null,
        ], $methods['data'] ?? []);
    }

    /** Detaches the card from the Stripe customer so it can no longer be charged; throws ApiException (502) if Stripe refuses. */
    public function detachCard(SavedCard $card): void
    {
        $this->ensureOk($this->client()->post("/payment_methods/{$card->gateway_payment_method_id}/detach"), 'detach card');
    }

    /** The rider's Stripe customer, created on first use. */
    public function customerId(User $user): string
    {
        if ($user->stripe_customer_id) {
            return $user->stripe_customer_id;
        }

        $customer = $this->ensureOk($this->client()->post('/customers', array_filter([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->full_phone,
            'metadata' => ['user_uuid' => $user->uuid],
        ])), 'create customer');

        $user->forceFill(['stripe_customer_id' => $customer['id']])->save();

        return $customer['id'];
    }

    /** Stripe-Signature: "t=<unix>,v1=<hmac sha256 of 't.payload'>" (several v1 while a secret rotates). */
    private function verifySignature(string $payload, string $header): void
    {
        parse_str(str_replace(',', '&', $header), $parts);
        preg_match_all('/v1=([a-f0-9]+)/', $header, $signatures);
        $timestamp = (int) ($parts['t'] ?? 0);
        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", (string) $this->config('webhook_secret'));

        $valid = filled($this->config('webhook_secret'))
            && abs(time() - $timestamp) <= self::SIGNATURE_TOLERANCE_SECONDS
            && collect($signatures[1])->contains(fn (string $signature) => hash_equals($expected, $signature));

        if (! $valid) {
            throw new InvalidWebhookException('Invalid Stripe signature');
        }
    }

    /** Form-encoded client for the Stripe v1 API with the secret key as a bearer token. */
    private function client(): PendingRequest
    {
        return $this->http()->baseUrl(self::API)->asForm()->withToken((string) $this->config('secret_key'));
    }
}
