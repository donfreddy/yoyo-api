<?php

namespace App\Http\Requests\Admin\Cms;

use App\Enums\AppTarget;
use App\Models\Banner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BannerRequest extends FormRequest
{
    private const NULLABLE = ['action_type', 'action_value', 'zone_id', 'starts_at', 'ends_at'];

    /** Turns blank optional fields into null, drops the action value when there is no action and upper-cases promo codes. */
    protected function prepareForValidation(): void
    {
        // Missing or blank means "none", so an update also clears what the form left empty.
        $data = array_map(fn (string $field) => ($value = trim((string) $this->input($field))) === '' ? null : $value, array_combine(self::NULLABLE, self::NULLABLE));
        if ($data['action_type'] === null) {
            $data['action_value'] = null;
        } elseif ($data['action_type'] === 'promo' && $data['action_value'] !== null) {
            $data['action_value'] = strtoupper($data['action_value']);
        }

        $this->merge($data + ['sort_order' => $this->input('sort_order') ?: 0, 'is_active' => $this->boolean('is_active')]);
    }

    /**
     * Admin banner form: title, image (required on create), target app, zone, dates, order and an optional tap action.
     * The action value must fit its type: a web URL, an existing promo code (rider app only) or a screen the app has.
     */
    public function rules(): array
    {
        $action = $this->input('action_type');
        $app = AppTarget::tryFrom((string) $this->input('app')) ?? AppTarget::Both;

        return [
            'title' => ['required', 'string', 'max:100'],
            'image' => [$this->route('banner') ? 'nullable' : 'required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.config('ridex.uploads.max_size_kb')],
            'action_type' => ['nullable', Rule::in(array_keys(Banner::actionLabels()))],
            'action_value' => array_values(array_filter([
                $action ? 'required' : 'nullable', 'string', 'max:255',
                $action === 'url' ? 'url:http,https' : null,
                $action === 'promo' ? Rule::exists('promo_codes', 'code')->whereNull('deleted_at') : null,
                $action === 'screen' ? Rule::in(array_keys(Banner::screensFor($app))) : null,
            ])),
            // Promo codes are for riders, so a promo banner is shown in the rider app only.
            'app' => array_values(array_filter(['required', Rule::enum(AppTarget::class), $action === 'promo' ? Rule::in([AppTarget::Rider->value]) : null])),
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => array_values(array_filter(['nullable', 'date', $this->filled('starts_at') ? 'after:starts_at' : null])),
            'sort_order' => ['integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ];
    }

    /** Clearer messages for an unknown promo code, a screen the chosen app lacks and a promo banner not set to the rider app. */
    public function messages(): array
    {
        return [
            'action_value.exists' => __('No promo code with this code exists.'),
            'action_value.in' => __('Pick a screen the chosen app has.'),
            'app.in' => __('Promo codes are only used in the rider app, so show this banner there.'),
        ];
    }
}
