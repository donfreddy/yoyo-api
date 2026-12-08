<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SurgeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SurgeSettingRequest;
use App\Models\ActivityLog;
use App\Models\SurgeSetting;
use App\Models\VehicleType;
use App\Models\Zone;
use App\Services\Pricing\SurgeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SurgeSettingController extends Controller
{
    /** All surge rules, active ones first, marking those applying right now, with the global surge switch and multiplier cap. */
    public function index(SurgeService $surge): View
    {
        $rules = SurgeSetting::with(['zone.city', 'vehicleType'])->orderByDesc('is_active')->orderBy('type')->get();

        // "Live now" badge: time rules checked in their zone's local time, demand rules against live demand.
        $liveIds = $rules->filter(function (SurgeSetting $rule) use ($surge) {
            if (! $rule->is_active) {
                return false;
            }
            if ($rule->type === SurgeType::Demand) {
                return $rule->zone && $surge->demandRatio($rule->zone) >= $rule->demand_ratio;
            }

            return $rule->isActiveAt(now()->setTimezone($rule->zone?->city?->effective_timezone ?? config('app.timezone')));
        })->pluck('id');

        return view('admin.surge.index', [
            'rules' => $rules,
            'liveIds' => $liveIds,
            'days' => SurgeSetting::dayOptions(),
            'enabled' => (bool) setting('surge.enabled'),
            'cap' => (float) setting('surge.max_multiplier'),
        ]);
    }

    /** Empty form with defaults: a weekday peak-hour rule at 1.5×, switched on. */
    public function create(): View
    {
        return $this->form(new SurgeSetting(['type' => SurgeType::PeakHour, 'multiplier' => 1.5, 'is_active' => true, 'days_of_week' => [1, 2, 3, 4, 5]]));
    }

    /** Creates the rule with only the fields its type uses and logs it; the multiplier may not exceed the global cap. */
    public function store(SurgeSettingRequest $request): RedirectResponse
    {
        $rule = SurgeSetting::create($request->ruleData());
        ActivityLog::record('created', "Created surge rule \"{$rule->name}\"", $rule);

        return redirect()->route('admin.surge.index')->with('success', __('Surge rule created.'));
    }

    /** The same form, filled with the rule's current values. */
    public function edit(SurgeSetting $surgeSetting): View
    {
        return $this->form($surgeSetting);
    }

    /** Saves the rule, clearing fields its type does not use, and logs it; the multiplier may not exceed the global cap. */
    public function update(SurgeSettingRequest $request, SurgeSetting $surgeSetting): RedirectResponse
    {
        $surgeSetting->update($request->ruleData());
        ActivityLog::record('updated', "Updated surge rule \"{$surgeSetting->name}\"", $surgeSetting);

        return redirect()->route('admin.surge.index')->with('success', __('Surge rule saved.'));
    }

    /** Deletes the rule for good and logs it; rides already priced keep their own multiplier. */
    public function destroy(SurgeSetting $surgeSetting): RedirectResponse
    {
        ActivityLog::record('deleted', "Deleted surge rule \"{$surgeSetting->name}\"", $surgeSetting);
        $surgeSetting->delete();

        return redirect()->route('admin.surge.index')->with('success', __('Surge rule deleted.'));
    }

    /** The rule form with the rule types, zones, weekdays and vehicle types to pick from. */
    private function form(SurgeSetting $rule): View
    {
        return view('admin.surge.form', [
            'rule' => $rule,
            'types' => SurgeType::options(),
            'zones' => Zone::selectOptions(),
            'days' => SurgeSetting::dayOptions(),
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id'),
        ]);
    }
}
