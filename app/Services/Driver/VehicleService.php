<?php

namespace App\Services\Driver;

use App\Enums\VehicleStatus;
use App\Exceptions\ApiException;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Services\Media\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Exactly one active vehicle (drivers.current_vehicle_id, flagged is_default) decides the ride types a driver gets;
 * the first one added is active, and making another active makes the rest inactive.
 * Editing identity fields of an approved vehicle sends it back to review; nothing changes during a trip.
 */
class VehicleService
{
    /** Fields whose change requires the admin to re-verify the vehicle. */
    private const REVIEW_FIELDS = ['vehicle_type_id', 'plate_number', 'make', 'model', 'year'];

    /** Takes the upload service that stores vehicle photos on the public disk. */
    public function __construct(private readonly FileUploadService $files) {}

    /** Adds a vehicle awaiting review, with its optional photo; the driver's first vehicle becomes the active one. */
    public function create(Driver $driver, array $data, ?UploadedFile $image = null): Vehicle
    {
        return DB::transaction(function () use ($driver, $data, $image) {
            $isFirst = ! $driver->vehicles()->exists();

            $vehicle = $driver->vehicles()->create($data + [
                'status' => VehicleStatus::Pending,
                'is_default' => $isFirst,
                'image' => $image ? $this->files->storePublic($image, "vehicles/{$driver->id}") : null,
            ]);

            if ($isFirst) {
                $driver->update(['current_vehicle_id' => $vehicle->id]);
            }

            return $vehicle;
        });
    }

    /**
     * Saves the edits and any new photo (replacing the old file); changing a REVIEW_FIELDS field of an approved vehicle sends it back to review.
     * Throws ApiException (409) while the vehicle is on a trip.
     */
    public function update(Vehicle $vehicle, array $data, ?UploadedFile $image = null): Vehicle
    {
        $this->assertNotOnTrip($vehicle->driver, $vehicle);

        $vehicle->fill($data);
        if ($image) {
            $vehicle->image = $this->files->storePublic($image, "vehicles/{$vehicle->driver_id}", $vehicle->image);
        }

        if ($vehicle->isApproved() && $vehicle->isDirty(self::REVIEW_FIELDS)) {
            $vehicle->status = VehicleStatus::Pending;
            $vehicle->rejection_reason = null;
        }

        $vehicle->save();

        return $vehicle;
    }

    /**
     * Soft-deletes the vehicle and its documents; if it was the active one, another takes its place (approved first, then newest).
     * Throws ApiException (409) while the vehicle is on a trip, or while the driver is online in it.
     */
    public function delete(Vehicle $vehicle): void
    {
        $driver = $vehicle->driver;
        $this->assertNotOnTrip($driver, $vehicle);

        if ($driver->is_online && $driver->current_vehicle_id === $vehicle->id) {
            throw new ApiException(__('Go offline before removing the vehicle you are driving.'), 409, 'vehicle_in_use');
        }

        DB::transaction(function () use ($driver, $vehicle) {
            $wasDefault = $vehicle->is_default;
            $vehicle->documents()->delete();
            $vehicle->delete();

            if ($wasDefault) {
                // Promote another vehicle (approved first) so the driver is never left without one.
                $next = $driver->vehicles()
                    ->orderByRaw('status = ? desc', [VehicleStatus::Approved->value])
                    ->latest('id')
                    ->first();

                $next?->update(['is_default' => true]);
                $driver->update(['current_vehicle_id' => $next?->id]);
            }
        });
    }

    /**
     * Makes this the driver's only active vehicle and returns it refreshed; a row lock serialises concurrent switches.
     * Throws ApiException (409) for an unapproved vehicle once the driver is approved, or while the driver is on a trip.
     */
    public function makeDefault(Vehicle $vehicle): Vehicle
    {
        $driver = $vehicle->driver;

        // Once approved, a driver may only drive approved vehicles.
        if ($driver->isApproved() && ! $vehicle->isApproved()) {
            throw new ApiException(__('This vehicle is still awaiting approval.'), 409, 'vehicle_not_approved');
        }

        DB::transaction(function () use ($driver, $vehicle) {
            // Serialises switches, so two at once (e.g. a double tap) can't leave two active vehicles.
            // Ride accepts lock this row too, so a trip accepted meanwhile is caught here.
            if (Driver::whereKey($driver->id)->lockForUpdate()->first()->is_on_trip) {
                throw new ApiException(__('You cannot change your active vehicle during a trip.'), 409, 'on_trip');
            }

            $driver->vehicles()->whereKeyNot($vehicle->id)->update(['is_default' => false]);
            $vehicle->update(['is_default' => true]);
            $driver->update(['current_vehicle_id' => $vehicle->id]);
        });

        return $vehicle->refresh();
    }

    /** Throws ApiException (409) when the driver is on a trip and this vehicle is their current one. */
    private function assertNotOnTrip(Driver $driver, Vehicle $vehicle): void
    {
        if ($driver->is_on_trip && $driver->current_vehicle_id === $vehicle->id) {
            throw new ApiException(__('You cannot change this vehicle during a trip.'), 409, 'on_trip');
        }
    }
}
