<?php

namespace App\Http\Requests\Admin;

use App\Enums\IncentivePeriod;
use App\Enums\IncentiveTarget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IncentiveRequest extends FormRequest
{
    /** Admin driver incentive form: title, description, optional zone and vehicle type, period, target, reward and date range. */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')],
            'vehicle_type_id' => ['nullable', 'integer', Rule::exists('vehicle_types', 'id')],
            'period' => ['required', Rule::enum(IncentivePeriod::class)],
            'target_type' => ['required', Rule::enum(IncentiveTarget::class)],
            'target_value' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'reward_amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['boolean'],
        ];
    }
}
