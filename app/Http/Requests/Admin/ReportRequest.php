<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\ReportExporter;
use App\Services\Admin\ReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReportRequest extends FormRequest
{
    /** Without dates, a report covers the last DEFAULT_DAYS days; one report spans at most MAX_DAYS. */
    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 366;

    /** An invalid range shows the default report with the error, instead of bouncing back to it. */
    protected $redirectRoute = 'admin.reports.index';

    /** Admin report filters, all optional: report type, from and to dates (to not before from) and the export format. */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(ReportService::TYPES)],
            'from' => ['nullable', 'date'],
            'to' => array_filter(['nullable', 'date', $this->filled('from') ? 'after_or_equal:from' : null]),
            'format' => ['nullable', Rule::in(array_keys(ReportExporter::FORMATS))],
        ];
    }

    /** Refuses a range longer than MAX_DAYS days, checked only once the other rules have passed. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->startDate()->diffInDays($this->endDate()) >= self::MAX_DAYS) {
                $validator->errors()->add('from', __('Pick a range of up to :days days.', ['days' => self::MAX_DAYS]));
            }
        }];
    }

    /** The chosen report type, or the first of ReportService::TYPES when none is given. */
    public function type(): string
    {
        return $this->validated('type') ?? ReportService::TYPES[0];
    }

    /** The chosen download format, or the first of ReportExporter::FORMATS when none is given. */
    public function exportFormat(): string
    {
        return $this->validated('format') ?? array_key_first(ReportExporter::FORMATS);
    }

    /** The from date at midnight, or by default the first day of a DEFAULT_DAYS-day range ending on the end date. */
    public function startDate(): Carbon
    {
        return ($this->date('from') ?? $this->endDate()->subDays(self::DEFAULT_DAYS - 1))->startOfDay();
    }

    /** The to date at midnight, or today when none is given. */
    public function endDate(): Carbon
    {
        return ($this->date('to') ?? today())->startOfDay();
    }
}
