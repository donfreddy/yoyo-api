<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\InvalidWebhookException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/** Flutterwave Standard (cards, mobile money, bank transfer). tx_ref is our payment uuid. */
class FlutterwaveGateway extends HostedGateway
{
    private const API = 'https://api.flutterwave.com/v3';

    /** Key "flutterwave" used in routes, settings and payments.gateway. */
    public function name(): string
    {
        return 'flutterwave';
    }

    /** The secret key (required) and the webhook secret hash that Flutterwave sends back in the verif-hash header. */
    public function settingsFields(): array
    {
        return [
            'secret_key' => ['label' => __('Secret key'), 'secret' => true, 'required' => true, 'hint' => 'FLWSECK-…'],
            'webhook_hash' => ['label' => __('Webhook secret hash'), 'secret' => true],
        ];
    }

    /** Creates a Flutterwave Standard payment link with our uuid as tx_ref; throws ApiException (502) when Flutterwave refuses it. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession
    {
        $response = $this->ensureOk($this->client()->post('/payments', [
            'tx_ref' => $payment->uuid,
            'amount' => $this->majorAmount($payment->amount),
            'currency' => $payment->currency,
            'redirect_url' => $returnUrl,
            'customer' => array_filter([
                // Flutterwave requires an email; phone-only riders get a stable placeholder.
                'email' => $payer->email ?: "{$payer->uuid}@".parse_url((string) config('app.url'), PHP_URL_HOST),
                'phonenumber' => $payer->full_phone,
                'name' => $payer->name,
            ]),
            'customizations' => ['title' => (string) setting('branding.app_name'), 'description' => $this->description($payment)],
        ]), 'checkout');

        return new CheckoutSession($response['data']['link'], $payment->uuid);
    }

    /** Verifies the transaction and that it paid the full amount in our currency. */
    public function status(Payment $payment): GatewayResult
    {
        $response = $this->client()->get('/transactions/verify_by_reference', ['tx_ref' => $payment->uuid]);
        $transaction = $response->json('data') ?? [];

        if ($response->notFound() || ! $transaction) {
            return GatewayResult::pending($response->json() ?? []);
        }

        $fullyPaid = ($transaction['status'] ?? null) === 'successful'
            && ($transaction['currency'] ?? null) === $payment->currency
            && (float) ($transaction['amount'] ?? 0) >= (float) $payment->amount;

        return match (true) {
            $fullyPaid => GatewayResult::paid((string) $transaction['id'], $transaction),
            ($transaction['status'] ?? null) === 'failed' => GatewayResult::failed(__('The payment failed.'), $transaction),
            default => GatewayResult::pending($transaction),
        };
    }

    /** Checks the verif-hash header against the saved secret hash (throws InvalidWebhookException) and returns data.tx_ref. */
    public function webhookPaymentUuid(Request $request): ?string
    {
        $hash = (string) $this->config('webhook_hash');

        if ($hash === '' || ! hash_equals($hash, (string) $request->header('verif-hash'))) {
            throw new InvalidWebhookException('Invalid Flutterwave hash');
        }

        return $request->json('data.tx_ref');
    }

    /** Refunds all or part of the transaction; failed() with Flutterwave's message unless it answers "success". */
    public function refund(Payment $payment, float $amount): GatewayResult
    {
        $refund = $this->ensureOk($this->client()->post("/transactions/{$payment->gateway_transaction_id}/refund", [
            'amount' => $this->majorAmount($amount),
        ]), 'refund');

        return ($refund['status'] ?? null) === 'success'
            ? GatewayResult::paid((string) ($refund['data']['id'] ?? ''), $refund)
            : GatewayResult::failed($refund['message'] ?? __('The refund was declined.'), $refund);
    }

    /** JSON client for the Flutterwave v3 API with the secret key as a bearer token. */
    private function client(): PendingRequest
    {
        return $this->http()->baseUrl(self::API)->asJson()->withToken((string) $this->config('secret_key'));
    }
}
