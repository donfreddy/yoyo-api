<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ZoneFareRequest;
use App\Models\ActivityLog;
use App\Models\VehicleType;
use App\Models\Zone;
use App\Models\ZoneFare;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Fixed prices between two zones (e.g. airport to downtown), used instead of the distance and time charge. */
class ZoneFareController extends Controller
{
    /** Every fixed fare with its zones and vehicle type, active ones first. */
    public function index(): View
    {
        $fares = ZoneFare::with(['pickupZone.city', 'dropZone.city', 'vehicleType'])->orderByDesc('is_active')->latest()->get();

        return view('admin.zone-fares.index', ['fares' => $fares]);
    }

    /** Empty form: both ways, no surge, switched on. */
    public function create(): View
    {
        return $this->form(new ZoneFare(['both_ways' => true, 'apply_surge' => false, 'is_active' => true]));
    }

    /** Creates the fare and logs it. */
    public function store(ZoneFareRequest $request): RedirectResponse
    {
        $fare = ZoneFare::create($request->fareData());
        ActivityLog::record('created', "Created fixed zone fare #{$fare->id}", $fare);

        return redirect()->route('admin.zone-fares.index')->with('success', __('Fixed fare created.'));
    }

    /** The same form, filled in. */
    public function edit(ZoneFare $zoneFare): View
    {
        return $this->form($zoneFare);
    }

    /** Saves the fare and logs it; rides already booked keep the price they were quoted. */
    public function update(ZoneFareRequest $request, ZoneFare $zoneFare): RedirectResponse
    {
        $zoneFare->update($request->fareData());
        ActivityLog::record('updated', "Updated fixed zone fare #{$zoneFare->id}", $zoneFare);

        return redirect()->route('admin.zone-fares.index')->with('success', __('Fixed fare saved.'));
    }

    /** Deletes the fare and logs it; booked rides keep their price. */
    public function destroy(ZoneFare $zoneFare): RedirectResponse
    {
        ActivityLog::record('deleted', "Deleted fixed zone fare #{$zoneFare->id}", $zoneFare);
        $zoneFare->delete();

        return redirect()->route('admin.zone-fares.index')->with('success', __('Fixed fare deleted.'));
    }

    /** The fare form with the zones and vehicle types to pick from. */
    private function form(ZoneFare $fare): View
    {
        return view('admin.zone-fares.form', [
            'fare' => $fare,
            'zones' => Zone::selectOptions(),
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id'),
        ]);
    }
}
