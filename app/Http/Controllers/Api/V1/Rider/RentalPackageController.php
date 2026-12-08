<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Enums\ServiceType;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\FarePlan;
use App\Models\VehicleType;
use App\Services\Maps\GeoPoint;
use App\Services\Pricing\FareEstimator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /rider/rental-packages?lat=&lng=: the package hours offered at a pickup, for the rental booking screen. */
class RentalPackageController extends ApiController
{
    /** The rental package hours any active vehicle type offers at the pickup, from each type's fare plan, unique and sorted. */
    public function __invoke(Request $request): JsonResponse
    {
        $pickup = GeoPoint::from($request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]));
        $zoneId = FareEstimator::pickupZone($pickup)?->id;

        $hours = VehicleType::active()->get()
            ->filter(fn (VehicleType $type) => $type->supports(ServiceType::Rental))
            ->map(fn (VehicleType $type) => FarePlan::resolve($type->id, $zoneId, ServiceType::Rental))
            ->filter()
            ->flatMap(fn (FarePlan $plan) => array_column($plan->rental_packages ?? [], 'hours'))
            ->map(fn ($hours) => (int) $hours)
            ->unique()
            ->sort()
            ->values();

        return $this->success(['hours' => $hours]);
    }
}
