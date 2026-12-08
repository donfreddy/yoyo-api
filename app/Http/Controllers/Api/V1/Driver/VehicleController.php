<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Driver\VehicleRequest;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Services\Driver\VehicleService;
use Illuminate\Http\JsonResponse;

/** Driver vehicles: multiple per driver, exactly one active (multipart for the photo). */
class VehicleController extends ApiController
{
    /** VehicleService keeps exactly one vehicle active and sends edited approved vehicles back to review. */
    public function __construct(private readonly VehicleService $vehicles) {}

    /** The driver's vehicles, the active one first and then newest, each with its type and documents. */
    public function index(): JsonResponse
    {
        $vehicles = $this->currentDriver()->vehicles()
            ->with(['vehicleType', 'documents'])
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        return $this->success(VehicleResource::collection($vehicles));
    }

    /** Adds a vehicle (with an optional photo) awaiting review; the driver's first vehicle becomes the active one. */
    public function store(VehicleRequest $request): JsonResponse
    {
        $vehicle = $this->vehicles->create($this->currentDriver(), $request->safe()->except('image'), $request->file('image'));

        return $this->created(new VehicleResource($vehicle->load('vehicleType')), __('Vehicle added. Please upload its documents.'));
    }

    /** One of the driver's own vehicles with its type and documents; 404 for anyone else's. */
    public function show(Vehicle $vehicle): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($vehicle);

        return $this->success(new VehicleResource($vehicle->load(['vehicleType', 'documents'])));
    }

    /** Edits the driver's own vehicle; a new type, plate, make, model or year sends an approved one back to review. Refused mid-trip. */
    public function update(VehicleRequest $request, Vehicle $vehicle): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($vehicle);

        $vehicle = $this->vehicles->update($vehicle, $request->safe()->except('image'), $request->file('image'));

        return $this->success(new VehicleResource($vehicle->load('vehicleType')), __('Vehicle updated.'));
    }

    /** Removes the driver's own vehicle and its documents, promoting another if it was active; refused on a trip or while online in it. */
    public function destroy(Vehicle $vehicle): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($vehicle);

        $this->vehicles->delete($vehicle);

        return $this->success(message: __('Vehicle removed.'));
    }

    /** Makes this the driver's only active vehicle; once the driver is approved, only an approved vehicle can be chosen. Refused mid-trip. */
    public function makeDefault(Vehicle $vehicle): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($vehicle);

        $vehicle = $this->vehicles->makeDefault($vehicle);

        return $this->success(new VehicleResource($vehicle->load('vehicleType')), __('Active vehicle changed.'));
    }
}
