<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ServiceType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FarePlanRequest;
use App\Models\ActivityLog;
use App\Models\FarePlan;
use App\Models\VehicleType;
use App\Models\Zone;
use App\Services\Pricing\FareInput;
use App\Services\Pricing\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Fare plans = tariffs. A plan with no zone is the DEFAULT for that vehicle
 * type and service; a zone plan overrides it inside that zone.
 */
class FarePlanController extends Controller
{
    /** All plans by vehicle type, service and zone (default first); filters by vehicle type, service, and the default plans or one zone. */
    public function index(Request $request): View
    {
        $plans = FarePlan::with(['vehicleType', 'zone.city'])
            ->when($request->filled('vehicle_type'), fn ($q) => $q->where('vehicle_type_id', $request->integer('vehicle_type')))
            ->when($request->filled('service'), fn ($q) => $q->where('service_type', $request->string('service')))
            ->when($request->input('zone') === 'default', fn ($q) => $q->whereNull('zone_id'))
            ->when(is_numeric($request->input('zone')), fn ($q) => $q->where('zone_id', $request->integer('zone')))
            ->get()
            ->sortBy(fn (FarePlan $p) => [$p->vehicleType?->sort_order, array_search($p->service_type, ServiceType::cases(), true), $p->zone_id ?? 0]);

        return view('admin.fare-plans.index', [
            'plans' => $plans,
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id'),
            'zones' => Zone::selectOptions(),
            'services' => ServiceType::options(),
        ]);
    }

    /** New-plan form with starter values (20% commission, 3 free waiting minutes); vehicle type and service can be preset by the link. */
    public function create(Request $request): View
    {
        $plan = new FarePlan([
            'vehicle_type_id' => $request->integer('vehicle_type_id') ?: null,
            'service_type' => ServiceType::tryFrom((string) $request->input('service_type')) ?? ServiceType::Ride,
            'base_distance_km' => 1, 'tax_percent' => 0, 'free_waiting_minutes' => 3, 'free_cancellation_minutes' => 2,
            'commission_type' => 'percentage', 'commission_value' => 20, 'is_active' => true,
        ]);

        return $this->form($plan);
    }

    /** Creates the plan (one per vehicle type, zone and service), logs its values, and opens it with the simulator. */
    public function store(FarePlanRequest $request): RedirectResponse
    {
        $plan = FarePlan::create($request->planData());
        ActivityLog::record('created', "Created fare plan #{$plan->id}", $plan, ['data' => $request->planData()]);

        return redirect()->route('admin.fare-plans.edit', $plan)->with('success', __('Fare plan created. Try it with the simulator.'));
    }

    /** The plan with its live fare simulator; read-only for admins without pricing.edit. */
    public function edit(FarePlan $farePlan): View
    {
        return $this->form($farePlan);
    }

    /** Saves the plan and logs the old and new values; new bookings use the new prices at once. */
    public function update(FarePlanRequest $request, FarePlan $farePlan): RedirectResponse
    {
        $old = $farePlan->only(array_keys($request->planData()));
        $farePlan->update($request->planData());

        // Tariff changes are audited with before/after values.
        ActivityLog::record('updated', "Updated fare plan #{$farePlan->id}", $farePlan, ['old' => $old, 'new' => $request->planData()]);

        return back()->with('success', __('Fare plan saved. New bookings use the new prices immediately.'));
    }

    /** Deletes the plan for good, keeping its values in the log; trips then use the default plan, or the vehicle type is not offered if none. */
    public function destroy(FarePlan $farePlan): RedirectResponse
    {
        ActivityLog::record('deleted', "Deleted fare plan #{$farePlan->id}", $farePlan, ['plan' => $farePlan->toArray()]);
        $farePlan->delete();

        return redirect()->route('admin.fare-plans.index')->with('success', __('Fare plan deleted.'));
    }

    /**
     * Live calculator on the edit page: prices a hypothetical trip with the
     * SAVED plan through the real PricingService (surge excluded unless given).
     */
    public function simulate(Request $request, FarePlan $farePlan, PricingService $pricing): JsonResponse
    {
        $input = $request->validate([
            'distance_km' => ['required', 'numeric', 'min:0', 'max:5000'],
            'duration_min' => ['required', 'integer', 'min:0', 'max:10000'],
            'waiting_min' => ['nullable', 'integer', 'min:0', 'max:600'],
            'surge' => ['nullable', 'numeric', 'min:1', 'max:10'],
            'tolls' => ['nullable', 'numeric', 'min:0'],
            'rental_hours' => ['nullable', 'integer'],
            'round_trip' => ['nullable', 'boolean'],
            'days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        try {
            $fare = $pricing->calculateWithPlan($farePlan, new FareInput(
                vehicleType: $farePlan->vehicleType,
                service: $farePlan->service_type,
                distanceKm: (float) $input['distance_km'],
                durationMin: (int) $input['duration_min'],
                at: now(),
                pickupZone: $farePlan->zone,
                waitingMin: (int) ($input['waiting_min'] ?? 0),
                tolls: (float) ($input['tolls'] ?? 0),
                rentalHours: $input['rental_hours'] ?? collect($farePlan->rental_packages)->min('hours'),
                roundTrip: (bool) ($input['round_trip'] ?? false),
                outstationDays: (int) ($input['days'] ?? 1),
                lockedSurgeMultiplier: (float) ($input['surge'] ?? 1),
            ));
        } catch (ApiException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'rider' => $fare->toRiderArray(),
            'commission' => $fare->commission,
            'driver_earning' => $fare->driverEarning,
            'formatted' => [
                'total' => money($fare->total),
                'commission' => money($fare->commission),
                'driver_earning' => money($fare->driverEarning),
            ],
        ]);
    }

    /** Shared create / edit form with the vehicle types, zones and services to choose from. */
    private function form(FarePlan $plan): View
    {
        return view('admin.fare-plans.form', [
            'plan' => $plan,
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id'),
            'zones' => Zone::selectOptions(),
            'services' => ServiceType::options(),
        ]);
    }
}
