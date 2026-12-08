<?php

namespace App\Services\Payment\Gateways;

use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\InvalidWebhookException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * bKash Tokenized Checkout (Bangladesh, BDT only). The rider approves on bKash's page; bKash then returns to our return
 * URL with status=success|failure|cancel, and the payment is executed (captured) server-side in status().
 */
class BkashGateway extends HostedGateway
{
    private const LIVE_API = 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout';

    private const SANDBOX_API = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    /** bKash charges in Bangladeshi taka only. */
    public const CURRENCY = 'BDT';

    /** statusCode bKash answers every successful call with (errors also come back as HTTP 200). */
    private const OK = '0000';

    /** Checkout mode for a one-off payment without a saved bKash agreement. */
    private const MODE_CHECKOUT = '0011';

    // bKash tokens live an hour; refresh this long before.
    private const TOKEN_LIFETIME_SECONDS = 3600;

    private const TOKEN_MARGIN_SECONDS = 300;

    /** Key "bkash" used in routes, settings and payments.gateway. */
    public function name(): string
    {
        return 'bkash';
    }

    /** The brand's own spelling for the payment picker. */
    public function label(): string
    {
        return 'bKash';
    }

    /** Also needs the store currency to be BDT: bKash refuses any other. */
    public function isConfigured(): bool
    {
        return parent::isConfigured() && setting('currency.code') === self::CURRENCY;
    }

    /** bKash's IPN needs a separate AWS SNS set-up, so payments are confirmed on return instead of by webhook. */
    public function receivesWebhooks(): bool
    {
        return false;
    }

    /** Sandbox or live mode, and the four credentials bKash issues to a merchant (all required). */
    public function settingsFields(): array
    {
        return [
            'mode' => ['label' => __('Mode'), 'required' => true, 'options' => ['sandbox' => __('Sandbox (testing)'), 'live' => __('Live')]],
            'app_key' => ['label' => __('App key'), 'required' => true],
            'app_secret' => ['label' => __('App secret'), 'secret' => true, 'required' => true],
            'username' => ['label' => __('Username'), 'required' => true],
            'password' => ['label' => __('Password'), 'secret' => true, 'required' => true],
        ];
    }

    /** Creates a bKash payment with our uuid as the invoice number; returns bKash's page and its paymentID. */
    public function checkout(Payment $payment, string $returnUrl, User $payer): CheckoutSession
    {
        $created = $this->call('checkout', '/create', [
            'mode' => self::MODE_CHECKOUT,
            'payerReference' => $payer->phone ?: $payer->uuid,
            'callbackURL' => $returnUrl,
            'amount' => $this->majorAmount($payment->amount),
            'currency' => self::CURRENCY,
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->uuid,
        ]);
        if (! $this->succeeded($created) || empty($created['bkashURL'])) {
            $this->logRefusal('checkout', $created);

            throw new ApiException(__('The payment provider could not process this request. Please try again.'), 502, 'gateway_error');
        }

        return new CheckoutSession($created['bkashURL'], $created['paymentID']);
    }

    /**
     * The payment's state at bKash. A payment still "Initiated" is executed here (bKash pays nothing until then) unless the
     * rider cancelled or it failed on bKash's page; bKash refuses to execute one the rider hasn't approved, which leaves it
     * pending. Paid only for the full amount in BDT.
     */
    public function status(Payment $payment): GatewayResult
    {
        $paymentId = $this->checkoutReference($payment);
        $state = $this->call('status', '/payment/status', ['paymentID' => $paymentId]);
        $returned = $payment->gateway_response['return_query']['status'] ?? null;

        $declined = in_array($returned, ['failure', 'cancel'], true);
        if (($state['transactionStatus'] ?? null) === 'Initiated' && ! $declined) {
            $executed = $this->call('execute', '/execute', ['paymentID' => $paymentId]);
            // A second execute (a concurrent confirm) is refused; the status check then shows it completed.
            $state = $this->succeeded($executed) ? $executed : $this->call('status', '/payment/status', ['paymentID' => $paymentId]);
        }

        $fullyPaid = ($state['transactionStatus'] ?? null) === 'Completed'
            && ($state['currency'] ?? self::CURRENCY) === self::CURRENCY
            && (float) ($state['amount'] ?? 0) >= (float) $payment->amount;

        return match (true) {
            $fullyPaid => GatewayResult::paid((string) ($state['trxID'] ?? $paymentId), $state),
            $declined => GatewayResult::failed(
                $returned === 'cancel' ? __('The payment was cancelled.') : __('The payment failed.'), $state),
            default => GatewayResult::pending($state),
        };
    }

    /** bKash webhooks are not used (see receivesWebhooks()), so every call is refused. */
    public function webhookPaymentUuid(Request $request): ?string
    {
        throw new InvalidWebhookException('bKash webhooks are not used');
    }

    /** Refunds all or part of the payment by its bKash transaction id; failed() with bKash's message unless it completes. */
    public function refund(Payment $payment, float $amount): GatewayResult
    {
        $refund = $this->call('refund', '/payment/refund', [
            'paymentID' => $this->checkoutReference($payment),
            'trxID' => $payment->gateway_transaction_id,
            'amount' => $this->majorAmount($amount),
            'sku' => $payment->purpose->value,
            'reason' => $this->description($payment),
        ]);

        return ($refund['transactionStatus'] ?? null) === 'Completed'
            ? GatewayResult::paid((string) ($refund['refundTrxID'] ?? ''), $refund)
            : GatewayResult::failed($refund['statusMessage'] ?? __('The refund was declined.'), $refund);
    }

    /** POSTs $body to the checkout API with a fresh token; bKash's JSON answer (errors included), or 502 when unreachable. */
    private function call(string $action, string $path, array $body): array
    {
        $response = $this->http()->asJson()
            ->withHeaders(['Authorization' => $this->token(), 'X-App-Key' => (string) $this->config('app_key')])
            ->post($this->baseUrl().$path, $body);

        return $this->ensureOk($response, $action);
    }

    /** The id_token from bKash's grant call, cached for its lifetime minus TOKEN_MARGIN_SECONDS. */
    private function token(): string
    {
        $appKey = (string) $this->config('app_key');

        return Cache::remember('ridex.bkash.token.'.sha1($appKey.$this->baseUrl()), self::TOKEN_LIFETIME_SECONDS - self::TOKEN_MARGIN_SECONDS, function () use ($appKey) {
            $grant = $this->ensureOk($this->http()->asJson()
                ->withHeaders(['username' => (string) $this->config('username'), 'password' => (string) $this->config('password')])
                ->post($this->baseUrl().'/token/grant', ['app_key' => $appKey, 'app_secret' => (string) $this->config('app_secret')]), 'authenticate');

            if (empty($grant['id_token'])) {
                $this->logRefusal('authenticate', $grant);

                throw new ApiException(__('The payment provider could not process this request. Please try again.'), 502, 'gateway_error');
            }

            return $grant['id_token'];
        });
    }

    /** Whether bKash accepted the call (statusCode 0000). */
    private function succeeded(array $answer): bool
    {
        return ($answer['statusCode'] ?? null) === self::OK;
    }

    /** Logs bKash's refusal (code and message only, never credentials). */
    private function logRefusal(string $action, array $answer): void
    {
        Log::warning("Payment gateway bkash: {$action} refused", ['statusCode' => $answer['statusCode'] ?? null, 'statusMessage' => $answer['statusMessage'] ?? null]);
    }

    /** The live API in live mode, otherwise the sandbox. */
    private function baseUrl(): string
    {
        return $this->config('mode') === 'live' ? self::LIVE_API : self::SANDBOX_API;
    }
}
