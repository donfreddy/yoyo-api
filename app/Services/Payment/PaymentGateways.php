<?php

namespace App\Services\Payment;

use App\Exceptions\ApiException;
use App\Services\Payment\Gateways\BkashGateway;
use App\Services\Payment\Gateways\DemoGateway;
use App\Services\Payment\Gateways\FlutterwaveGateway;
use App\Services\Payment\Gateways\PaymentGateway;
use App\Services\Payment\Gateways\PayPalGateway;
use App\Services\Payment\Gateways\RazorpayGateway;
use App\Services\Payment\Gateways\StripeGateway;
use Illuminate\Contracts\Container\Container;

/** Registry of supported gateways. To add one, implement PaymentGateway and list it here. */
class PaymentGateways
{
    /** Also the order shown in the admin panel and the apps' payment pickers. */
    private const GATEWAYS = [StripeGateway::class, RazorpayGateway::class, PayPalGateway::class, FlutterwaveGateway::class, BkashGateway::class, DemoGateway::class];

    /** Takes the service container, which builds each gateway with its own dependencies. */
    public function __construct(private readonly Container $container) {}

    /** @return array<string, PaymentGateway> every supported gateway, configured or not */
    public function all(): array
    {
        return collect(self::GATEWAYS)
            ->map(fn (string $class) => $this->container->make($class))
            ->keyBy(fn (PaymentGateway $gateway) => $gateway->name())
            ->all();
    }

    /** @return array<string, PaymentGateway> gateways with keys to fill in (Admin → Payment Configuration) */
    public function configurable(): array
    {
        return array_filter($this->all(), fn (PaymentGateway $gateway) => $gateway->settingsFields() !== []);
    }

    /** @return array<string, PaymentGateway> enabled gateways with their keys filled in */
    public function available(): array
    {
        return array_filter($this->all(), fn (PaymentGateway $gateway) => $gateway->isConfigured());
    }

    /** The named gateway if it is enabled and configured; throws ApiException (422) otherwise. */
    public function get(string $name): PaymentGateway
    {
        return $this->available()[$name]
            ?? throw new ApiException(__('This payment option is not available.'), 422, 'gateway_unavailable');
    }

    /** Stripe powers the "card" method (saved cards, automatic charge after the ride). */
    public function card(): ?StripeGateway
    {
        $stripe = $this->available()['stripe'] ?? null;

        return $stripe instanceof StripeGateway ? $stripe : null;
    }
}
