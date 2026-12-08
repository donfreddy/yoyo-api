<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ServiceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VehicleTypeRequest;
use App\Models\ActivityLog;
use App\Models\VehicleType;
use App\Services\Media\FileUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VehicleTypeController extends Controller
{
    /** Uploaded files, stored apart from the other fields. */
    private const IMAGES = ['icon', 'map_icon', 'image'];

    /** Stores each type's icon, map icon and image on the public disk. */
    public function __construct(private readonly FileUploadService $files) {}

    /** Every vehicle type in display order, with how many vehicles and fare plans use it. */
    public function index(): View
    {
        return view('admin.vehicle-types.index', [
            'types' => VehicleType::withCount(['vehicles', 'farePlans'])->orderBy('sort_order')->get(),
        ]);
    }

    /** Empty form with defaults: four seats, the ride service, switched on. */
    public function create(): View
    {
        return view('admin.vehicle-types.form', ['type' => new VehicleType(['is_active' => true, 'capacity' => 4, 'service_types' => ['ride']]), 'services' => ServiceType::options()]);
    }

    /** Creates the type with its images and logs it, then goes straight to adding its fare plan. */
    public function store(VehicleTypeRequest $request): RedirectResponse
    {
        $type = new VehicleType($request->safe()->except(self::IMAGES));
        $this->storeImages($request, $type);
        $type->save();

        ActivityLog::record('created', "Created vehicle type {$type->name}", $type);

        return redirect()->route('admin.fare-plans.create', ['vehicle_type_id' => $type->id])
            ->with('success', __('Vehicle type created. Now add its fare plan.'));
    }

    /** The same form, filled with the type's current values. */
    public function edit(VehicleType $vehicleType): View
    {
        return view('admin.vehicle-types.form', ['type' => $vehicleType, 'services' => ServiceType::options()]);
    }

    /** Saves the type and logs it; images left empty keep the current ones. */
    public function update(VehicleTypeRequest $request, VehicleType $vehicleType): RedirectResponse
    {
        $vehicleType->fill($request->safe()->except(self::IMAGES));
        $this->storeImages($request, $vehicleType);
        $vehicleType->save();

        ActivityLog::record('updated', "Updated vehicle type {$vehicleType->name}", $vehicleType);

        return redirect()->route('admin.vehicle-types.index')->with('success', __('Vehicle type updated.'));
    }

    /** Types in use are kept for history – deactivate them instead. */
    public function destroy(Request $request, VehicleType $vehicleType): RedirectResponse
    {
        if ($vehicleType->vehicles()->exists() || $vehicleType->rides()->exists()) {
            return back()->with('error', __(':name has vehicles or rides. Deactivate it instead of deleting.', ['name' => $vehicleType->name]));
        }

        $vehicleType->farePlans()->delete();
        $vehicleType->delete();
        ActivityLog::record('deleted', "Deleted vehicle type {$vehicleType->name}", $vehicleType);

        return redirect()->route('admin.vehicle-types.index')->with('success', __('Vehicle type deleted.'));
    }

    /** Stores each newly uploaded icon or image and deletes the file it replaces. */
    private function storeImages(VehicleTypeRequest $request, VehicleType $type): void
    {
        foreach (self::IMAGES as $field) {
            if ($request->hasFile($field)) {
                $type->{$field} = $this->files->storePublic($request->file($field), 'vehicle-types', $type->getOriginal($field));
            }
        }
    }
}
