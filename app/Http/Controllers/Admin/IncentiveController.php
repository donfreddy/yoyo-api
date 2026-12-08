<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IncentivePeriod;
use App\Enums\IncentiveTarget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IncentiveRequest;
use App\Models\ActivityLog;
use App\Models\DriverIncentive;
use App\Models\VehicleType;
use App\Models\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Driver targets (trips, earnings or online hours per day / week / month) and their rewards. */
class IncentiveController extends Controller
{
    /** Incentives newest first with their zone, vehicle type and how many times drivers reached the target. */
    public function index(): View
    {
        return view('admin.incentives.index', [
            'incentives' => DriverIncentive::query()
                ->with(['zone:id,name', 'vehicleType:id,name'])
                ->withCount(['progress as achieved_count' => fn ($q) => $q->whereNotNull('achieved_at')])
                ->latest('id')
                ->paginate((int) setting('admin.per_page')),
        ]);
    }

    /** Blank form for a new incentive: a daily trips target starting today, active. */
    public function create(): View
    {
        return view('admin.incentives.form', $this->formData(new DriverIncentive(['period' => IncentivePeriod::Daily, 'target_type' => IncentiveTarget::Trips, 'starts_on' => today(), 'is_active' => true])));
    }

    /** Creates the incentive, optionally limited to one zone and vehicle type, and logs it. */
    public function store(IncentiveRequest $request): RedirectResponse
    {
        $incentive = DriverIncentive::create($request->validated());
        ActivityLog::record('created', "Created incentive “{$incentive->title}”", $incentive);

        return redirect()->route('admin.incentives.index')->with('success', __('Incentive created.'));
    }

    /** Edit form for the incentive's target, reward, period and dates. */
    public function edit(DriverIncentive $incentive): View
    {
        return view('admin.incentives.form', $this->formData($incentive));
    }

    /** Saves the incentive and logs it; progress is measured against the new target from then on, and periods already rewarded stay paid. */
    public function update(IncentiveRequest $request, DriverIncentive $incentive): RedirectResponse
    {
        $incentive->update($request->validated());
        ActivityLog::record('updated', "Updated incentive “{$incentive->title}”", $incentive);

        return redirect()->route('admin.incentives.index')->with('success', __('Incentive updated.'));
    }

    /** Soft delete: rewards already paid stay on the drivers' ledgers. */
    public function destroy(DriverIncentive $incentive): RedirectResponse
    {
        $incentive->delete();
        ActivityLog::record('deleted', "Deleted incentive “{$incentive->title}”", $incentive);

        return redirect()->route('admin.incentives.index')->with('success', __('Incentive deleted.'));
    }

    /** View data for the create / edit form: periods, target types, zones labelled "City · Zone", and vehicle types. */
    private function formData(DriverIncentive $incentive): array
    {
        return [
            'incentive' => $incentive,
            'periods' => IncentivePeriod::options(),
            'targets' => IncentiveTarget::options(),
            'zones' => Zone::with('city:id,name')->orderBy('name')->get()->mapWithKeys(fn (Zone $zone) => [$zone->id => "{$zone->city?->name} · {$zone->name}"])->all(),
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id')->all(),
        ];
    }
}
