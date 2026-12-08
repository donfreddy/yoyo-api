<?php

namespace App\Support;

/**
 * The non-gateway part of Admin → Payment Configuration. Gateway fields come from each
 * PaymentGateway::settingsFields(), so the page grows with the gateways automatically.
 */
final class PaymentSettings
{
    /** Method switches, in the order the apps show them. */
    public const METHODS = ['cash', 'wallet', 'card', 'online'];

    /**
     * Limits: form field => setting key, value type and validation.
     *
     * @return array<string, array{key: string, type: string, label: string, hint?: string, rules: array<int, string>}>
     */
    public static function limits(): array
    {
        return [
            'wallet_min_topup' => ['key' => 'wallet.min_topup', 'type' => 'float', 'label' => __('Minimum top-up'), 'rules' => ['required', 'numeric', 'min:0']],
            'wallet_max_balance' => ['key' => 'wallet.max_balance', 'type' => 'float', 'label' => __('Maximum wallet balance'), 'rules' => ['required', 'numeric', 'gt:limits.wallet_min_topup']],
            'wallet_min_withdrawal' => ['key' => 'wallet.min_withdrawal', 'type' => 'float', 'label' => __('Minimum driver withdrawal'), 'rules' => ['required', 'numeric', 'min:0']],
            'wallet_driver_min_balance' => ['key' => 'wallet.driver_min_balance', 'type' => 'float', 'label' => __('Driver dues limit'),
                'hint' => __('Drivers whose wallet falls below this (cash-ride commission) cannot go online. Use 0 or a negative amount.'), 'rules' => ['required', 'numeric', 'max:0']],
            'payment_max_tip' => ['key' => 'payment.max_tip', 'type' => 'float', 'label' => __('Maximum tip'), 'rules' => ['required', 'numeric', 'min:0']],
            'payment_checkout_ttl_minutes' => ['key' => 'payment.checkout_ttl_minutes', 'type' => 'integer', 'label' => __('Checkout page lifetime (minutes)'), 'rules' => ['required', 'integer', 'min:5', 'max:1440']],
        ];
    }
}
