<?php

namespace App\Services\Payment\Gateways;

use App\Enums\PaymentPurpose;
use App\Exceptions\ApiException;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Shared plumbing: settings lookup, currency units and provider error handling. */
abstract class HostedGateway implements PaymentGateway
{
    protected const HTTP_TIMEOUT_SECONDS = 15;

    /** The gateway key with a capital first letter ("Razorpay"); gateways spelled differently override it. */
    public function label(): string
    {
        return ucfirst($this->name());
    }

    /** Switched on in the admin settings, with every required field of settingsFields() filled in. */
    public function isConfigured(): bool
    {
        if (! $this->config('enabled')) {
            return false;
        }

        foreach ($this->settingsFields() as $key => $field) {
            if (($field['required'] ?? false) && blank($this->config($key))) {
                return false;
            }
        }

        return true;
    }

    /** Hosted gateways send webhooks unless they say otherwise. */
    public function receivesWebhooks(): bool
    {
        return true;
    }

    /** payment.{gateway}.{key}: admin settings override .env. */
    protected function config(string $key): mixed
    {
        return setting("payment.{$this->name()}.{$key}");
    }

    /** An HTTP client that expects JSON and gives up after HTTP_TIMEOUT_SECONDS. */
    protected function http(): PendingRequest
    {
        return Http::timeout(self::HTTP_TIMEOUT_SECONDS)->acceptJson();
    }

    /** Smallest currency unit (cents); zero-decimal currencies stay whole. */
    protected function minorUnits(float|string $amount): int
    {
        return (int) round((float) $amount * 10 ** $this->decimals());
    }

    /** The amount as a plain decimal string in the main currency unit ("12.50"), for providers that do not take minor units. */
    protected function majorAmount(float|string $amount): string
    {
        return number_format((float) $amount, $this->decimals(), '.', '');
    }

    /** Decimal places of the store currency (the currency.decimals setting), e.g. 2 for USD and 0 for JPY. */
    protected function decimals(): int
    {
        return (int) setting('currency.decimals');
    }

    /** Provider id of the hosted page (kept after the charge id replaces gateway_transaction_id). */
    protected function checkoutReference(Payment $payment): ?string
    {
        return $payment->gateway_response['checkout_reference'] ?? null;
    }

    /** User-safe error when the provider rejects a call; the details go to the log. */
    protected function ensureOk(Response $response, string $action): array
    {
        if ($response->failed()) {
            Log::warning("Payment gateway {$this->name()}: {$action} failed", ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            throw new ApiException(__('The payment provider could not process this request. Please try again.'), 502, 'gateway_error');
        }

        return $response->json() ?? [];
    }

    /** The line shown on the provider's page and receipt: "Wallet top-up", "Tip for ride <number>" or "Ride <number>". */
    protected function description(Payment $payment): string
    {
        return match ($payment->purpose) {
            PaymentPurpose::WalletTopup => __('Wallet top-up'),
            PaymentPurpose::Tip => __('Tip for ride :number', ['number' => $payment->ride?->booking_number]),
            PaymentPurpose::Ride => __('Ride :number', ['number' => $payment->ride?->booking_number]),
        };
    }
}
