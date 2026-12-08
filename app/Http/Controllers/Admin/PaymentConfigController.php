<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentConfigRequest;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Payment\Gateways\DemoGateway;
use App\Services\Payment\Gateways\PaymentGateway;
use App\Services\Payment\PaymentGateways;
use App\Services\Payment\PaymentMethods;
use App\Support\PaymentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Super Admin only: which payment methods riders see and the gateway keys behind them.
 * Secrets are stored encrypted and never shown again (only their last characters).
 */
class PaymentConfigController extends Controller
{
    /** The gateway registry: every gateway with settings fields gets its own section on the page. */
    public function __construct(private readonly PaymentGateways $gateways) {}

    /** Method switches (and whether each one really works), wallet and tip limits, the tips switch and every gateway's keys. */
    public function edit(PaymentMethods $methods): View
    {
        return view('admin.payments.config', [
            'methods' => collect(PaymentSettings::METHODS)->mapWithKeys(fn (string $method) => [$method => [
                'enabled' => (bool) setting("payment.{$method}.enabled"),
                'available' => $methods->isAvailable(PaymentMethod::from($method)),
            ]])->all(),
            'limits' => collect(PaymentSettings::limits())->map(fn (array $limit) => $limit + ['value' => setting($limit['key'])])->all(),
            'tipsEnabled' => (bool) setting('features.tips'),
            'gateways' => array_map(fn (PaymentGateway $gateway) => $this->gatewayView($gateway), $this->gateways->configurable()),
            'demoActive' => app(DemoGateway::class)->isConfigured(),
        ]);
    }

    /**
     * Saves the method switches, limits, tips switch and gateway keys in one transaction; the apps use them right away.
     * The activity log names the enabled gateways only, never key values.
     */
    public function update(PaymentConfigRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            foreach (PaymentSettings::METHODS as $method) {
                Setting::setValue("payment.{$method}.enabled", $request->boolean("methods.{$method}"), 'payment', 'boolean', isPublic: true);
            }
            foreach (PaymentSettings::limits() as $field => $limit) {
                Setting::setValue($limit['key'], $request->input("limits.{$field}"), strtok($limit['key'], '.'), $limit['type']);
            }
            Setting::setValue('features.tips', $request->boolean('tips_enabled'), 'features', 'boolean', isPublic: true);

            foreach ($this->gateways->configurable() as $name => $gateway) {
                Setting::setValue("payment.{$name}.enabled", $request->boolean("gateways.{$name}.enabled"), 'payment', 'boolean', isPublic: true);
                $this->saveFields($request, $name, $gateway);
            }
        });

        // Never log key values; the fields that changed are enough for the audit trail.
        ActivityLog::record('updated', 'Updated the payment configuration', null, [
            'gateways' => array_keys(array_filter($request->input('gateways', []), fn ($gateway) => (bool) ($gateway['enabled'] ?? false))),
        ]);

        return redirect()->route('admin.payment-config.edit')->with('success', __('Payment configuration saved. The apps use it right away.'));
    }

    /** Secrets: blank keeps the saved value, "remove" clears it. Other fields are saved as typed. */
    private function saveFields(PaymentConfigRequest $request, string $name, PaymentGateway $gateway): void
    {
        foreach ($gateway->settingsFields() as $field => $definition) {
            $key = "payment.{$name}.{$field}";
            $value = trim((string) $request->input("gateways.{$name}.{$field}"));

            if (! ($definition['secret'] ?? false)) {
                Setting::setValue($key, $value === '' ? null : $value, 'payment');
            } elseif ($request->boolean("gateways.{$name}.clear.{$field}")) {
                Setting::setValue($key, null, 'payment', encrypted: true);
            } elseif ($value !== '') {
                Setting::setValue($key, $value, 'payment', encrypted: true);
            }
        }
    }

    /** One gateway's section: switch, configured state, the webhook URL for its dashboard (null without webhooks), and fields with secrets masked. */
    private function gatewayView(PaymentGateway $gateway): array
    {
        $name = $gateway->name();

        return [
            'label' => $gateway->label(),
            'enabled' => (bool) setting("payment.{$name}.enabled"),
            'configured' => $gateway->isConfigured(),
            'webhook_url' => $gateway->receivesWebhooks() ? route('api.v1.webhooks.payments', $name) : null,
            'fields' => collect($gateway->settingsFields())->map(function (array $definition, string $field) use ($name) {
                $value = (string) setting("payment.{$name}.{$field}");
                $secret = $definition['secret'] ?? false;

                return $definition + [
                    'value' => $secret ? null : $value,
                    'saved_hint' => $secret ? secret_hint($value) : null,
                ];
            })->all(),
        ];
    }
}
