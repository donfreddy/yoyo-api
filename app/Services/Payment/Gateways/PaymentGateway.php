<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\InvalidWebhookException;
use Illuminate\Http\Request;

/**
 * A payment provider behind a hosted checkout page. Every gateway echoes our payment uuid back
 * (metadata / reference / tx_ref); status() is the single source of truth for the outcome.
 */
interface PaymentGateway
{
    /** Stable key used in routes, settings and payments.gateway (e.g. "stripe"). */
    public function name(): string;

    /** Display name for the payment method picker. */
    public function label(): string;

    /** Enabled in settings and has the keys it needs. */
    public function isConfigured(): bool;

    /** Whether the provider calls our webhook URL (shown in Admin → Payment Configuration only then). */
    public function receivesWebhooks(): bool;

    /**
     * Settings the admin fills in (payment.{name}.{field}); drives Admin → Payment Configuration.
     *
     * @return array<string, array{label: string, secret?: bool, required?: bool, options?: array<string, string>, hint?: string}>
     */
    public function settingsFields(): array;

    /** Creates the hosted page; the app opens its URL and returns via $returnUrl. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession;

    /** Asks the provider for the current state (on return, on confirm, or after a missed webhook). */
    public function status(Payment $payment): GatewayResult;

    /**
     * Verifies the signature and returns the uuid of the payment to re-check with status(),
     * or null for events we do not act on.
     *
     * @throws InvalidWebhookException
     */
    public function webhookPaymentUuid(Request $request): ?string;

    /**
     * Returns $amount (all or part) of a paid payment through the provider: paid() with the refund id, or failed() with the reason.
     * Hosted gateways throw ApiException (502) when the provider rejects the call.
     */
    public function refund(Payment $payment, float $amount): GatewayResult;
}
