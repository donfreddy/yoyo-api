<?php

namespace App\Http\Requests\Admin;

use App\Services\Payment\PaymentGateways;
use App\Support\PaymentSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PaymentConfigRequest extends FormRequest
{
    /** Super Admin payment form: method and tips switches, wallet limits, and each gateway's switch, keys and remove-key ticks. */
    public function rules(): array
    {
        $rules = ['tips_enabled' => ['boolean']];

        foreach (PaymentSettings::METHODS as $method) {
            $rules["methods.{$method}"] = ['boolean'];
        }
        foreach (PaymentSettings::limits() as $field => $limit) {
            $rules["limits.{$field}"] = $limit['rules'];
        }
        foreach (app(PaymentGateways::class)->configurable() as $name => $gateway) {
            $rules["gateways.{$name}.enabled"] = ['boolean'];
            foreach ($gateway->settingsFields() as $field => $definition) {
                $rules["gateways.{$name}.{$field}"] = isset($definition['options'])
                    ? ['nullable', 'in:'.implode(',', array_keys($definition['options']))]
                    : ['nullable', 'string', 'max:500'];
                $rules["gateways.{$name}.clear.{$field}"] = ['boolean'];
            }
        }

        return $rules;
    }

    /** An enabled gateway needs every required key: typed now, or already saved and not being removed. */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (app(PaymentGateways::class)->configurable() as $name => $gateway) {
                if (! $this->boolean("gateways.{$name}.enabled")) {
                    continue;
                }

                foreach ($gateway->settingsFields() as $field => $definition) {
                    $stored = filled(setting("payment.{$name}.{$field}")) && ! $this->boolean("gateways.{$name}.clear.{$field}");
                    if (($definition['required'] ?? false) && ! filled($this->input("gateways.{$name}.{$field}")) && ! $stored) {
                        $validator->errors()->add("gateways.{$name}.{$field}", __(':field is required to enable :gateway.', ['field' => $definition['label'], 'gateway' => $gateway->label()]));
                    }
                }
            }
        }];
    }
}
