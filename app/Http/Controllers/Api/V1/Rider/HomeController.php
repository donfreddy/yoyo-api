<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\RideResource;
use App\Http\Resources\SavedPlaceResource;
use App\Models\Banner;
use App\Models\Driver;
use App\Models\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends ApiController
{
    /** Map positions are rounded (~11 m) so exact driver locations aren't exposed to every rider. */
    private const PUBLIC_COORDINATE_PRECISION = 4;

    private const NEARBY_DRIVERS_LIMIT = 20;

    /** The rider home screen in one call: the active ride, saved places, live banners and the zone at ?lat&lng. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']]);
        $user = $request->user();
        $zone = isset($data['lat'], $data['lng']) ? Zone::findByPoint($data['lat'], $data['lng']) : null;

        return $this->success([
            'active_ride' => $user->activeRide()?->load(['stops', 'vehicleType', 'driver.user', 'vehicle'])?->toResource(RideResource::class),
            'saved_places' => SavedPlaceResource::collection($user->savedPlaces()->latest()->get()),
            'banners' => Banner::live($zone?->id)->where('app', '!=', 'driver')->get(['id', 'title', 'image', 'action_type', 'action_value']),
            'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name, 'is_airport' => $zone->is_airport] : null,
        ]);
    }

    /** Available cars around a point for the home map. */
    public function nearbyDrivers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'vehicle_type_id' => ['nullable', 'integer'],
        ]);

        $drivers = Driver::available()
            ->withinBoundingBox($data['lat'], $data['lng'], (float) setting('dispatch.search_radius_km'))
            ->servingVehicleType($data['vehicle_type_id'] ?? null)
            ->with(['currentVehicle:id,vehicle_type_id', 'currentVehicle.vehicleType:id,capacity,map_icon'])
            ->limit(self::NEARBY_DRIVERS_LIMIT)
            ->get()
            ->map(fn (Driver $d) => [
                'lat' => round($d->current_lat, self::PUBLIC_COORDINATE_PRECISION),
                'lng' => round($d->current_lng, self::PUBLIC_COORDINATE_PRECISION),
                'heading' => $d->heading,
                'vehicle_type_id' => $d->currentVehicle?->vehicle_type_id,
                // The type's map marker; without one the apps draw one-seat types (e.g. Moto) as motorbikes, the rest as cars.
                'seats' => $d->currentVehicle?->vehicleType?->capacity,
                'map_icon_url' => $d->currentVehicle?->vehicleType?->map_icon_url,
            ]);

        return $this->success($drivers);
    }
}
