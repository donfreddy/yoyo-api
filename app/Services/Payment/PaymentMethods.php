<?php

namespace App\Services\Payment;

use App\Enums\PaymentMethod;
use App\Models\User;
use App\Services\Payment\Gateways\PaymentGateway;

/**
 * Which payment methods riders can choose, decided at runtime from Admin → Payment Configuration:
 * a method must be switched on, and card / online also need a working gateway.
 */
class PaymentMethods
{
    /** Takes the gateway registry, which decides whether card and online payments can be offered. */
    public function __construct(private readonly PaymentGateways $gateways) {}

    /** Whether riders may pick the method: it must be switched on, and card also needs Stripe set up, online any configured gateway. */
    public function isAvailable(PaymentMethod $method): bool
    {
        if (! setting("payment.{$method->value}.enabled")) {
            return false;
        }

        return match ($method) {
            PaymentMethod::Cash, PaymentMethod::Wallet => true,
            PaymentMethod::Card => $this->gateways->card() !== null,
            PaymentMethod::Online => $this->gateways->available() !== [],
        };
    }

    /** Riders top up when the wallet method is on; drivers (settling commission) and anyone owing money always can. */
    public function canTopUp(User $user): bool
    {
        return setting('payment.wallet.enabled') || $user->isDriver() || (float) $user->wallet_balance < 0;
    }

    /** The payment picker: methods in order, with what each needs to be shown. */
    public function forUser(User $user): array
    {
        $gateways = array_values(array_map(fn (PaymentGateway $gateway) => [
            'name' => $gateway->name(),
            'label' => $gateway->label(),
        ], $this->gateways->available()));

        $methods = [];
        foreach (PaymentMethod::cases() as $method) {
            if (! $this->isAvailable($method)) {
                continue;
            }

            $methods[] = ['method' => $method->value, 'label' => __($method->label())] + match ($method) {
                PaymentMethod::Wallet => ['balance' => (float) $user->wallet_balance],
                PaymentMethod::Card => ['gateway' => 'stripe', 'saved_cards' => $user->savedCards()->where('gateway', 'stripe')->orderByDesc('is_default')->get(['id', 'brand', 'last4', 'exp_month', 'exp_year', 'is_default'])->toArray()],
                PaymentMethod::Online => ['gateways' => $gateways],
                default => [],
            };
        }

        return [
            'methods' => $methods,
            'top_up_gateways' => $this->canTopUp($user) ? $gateways : [],
            'currency' => setting('currency.code'),
            'wallet_balance' => (float) $user->wallet_balance,
            'min_topup' => (float) setting('wallet.min_topup'),
            'max_balance' => (float) setting('wallet.max_balance'),
            'tips_enabled' => (bool) setting('features.tips'),
            'max_tip' => (float) setting('payment.max_tip'),
        ];
    }
}
