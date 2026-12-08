<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Ride;
use Illuminate\Http\JsonResponse;

/** Public live view for trusted contacts; only works while the ride is in progress. */
class TripShareController extends ApiController
{
    /** No sign-in, secret token: status, pickup, drop, first names, the driver's live position and the car; 410 once the ride has ended. */
    public function show(string $token): JsonResponse
    {
        $ride = Ride::where('share_token', $token)->with(['driver.user', 'vehicle', 'rider'])->firstOrFail();

        if ($ride->status->isFinal()) {
            return $this->error(__('This trip has ended.'), 410, 'share_expired');
        }

        $driver = $ride->driver;

        return $this->success([
            'status' => $ride->status->value,
            'rider_first_name' => strtok((string) $ride->rider?->name, ' ') ?: null,
            'pickup' => ['address' => $ride->pickup_address, 'lat' => $ride->pickup_lat, 'lng' => $ride->pickup_lng],
            'drop' => $ride->drop_lat !== null ? ['address' => $ride->drop_address, 'lat' => $ride->drop_lat, 'lng' => $ride->drop_lng] : null,
            'driver' => $driver ? [
                'first_name' => strtok((string) $driver->user?->name, ' ') ?: null,
                'lat' => $driver->current_lat,
                'lng' => $driver->current_lng,
                'heading' => $driver->heading,
                'updated_at' => $driver->location_updated_at?->toIso8601String(),
            ] : null,
            'vehicle' => $ride->vehicle ? ['display_name' => $ride->vehicle->display_name, 'plate_number' => $ride->vehicle->plate_number] : null,
            'refresh_seconds' => (int) setting('tracking.location_interval_seconds'),
        ]);
    }
}
