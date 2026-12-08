<?php

namespace App\Services\Pricing;

use App\Enums\RideType;
use App\Enums\ServiceType;
use App\Exceptions\ApiException;
use App\Http\Resources\VehicleTypeResource;
use App\Models\Ride;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Zone;
use App\Services\Dispatch\DispatchService;
use App\Services\Maps\GeoPoint;
use App\Services\Maps\MapsService;
use App\Services\Maps\RouteResult;
use App\Services\Promo\PromoService;
use Carbon\CarbonImmutable;

/**
 * Builds the "choose a ride" options: one priced quote per vehicle type available at pickup,
 * stored server-side via FareQuoteService for booking.
 */
class FareEstimator
{
    /** Takes pricing, routing, promo checks, quote storage and dispatch (for the drivers-nearby count). */
    public function __construct(
        private readonly PricingService $pricing,
        private readonly MapsService $maps,
        private readonly PromoService $promos,
        private readonly FareQuoteService $quotes,
        private readonly DispatchService $dispatch,
    ) {}

    /**
     * @param  array{ride_type: string, pickup: array, drop?: ?array, stops?: array, scheduled_at?: ?string, rental_hours?: ?int,
     *               is_round_trip?: bool, outstation_days?: ?int, vehicle_type_id?: ?int, promo_code?: ?string}  $data
     */
    public function estimate(User $rider, array $data): array
    {
        $rideType = RideType::from($data['ride_type']);
        $service = self::serviceFor($rideType);
        $pickup = GeoPoint::from($data['pickup']);
        $drop = isset($data['drop']) ? GeoPoint::from($data['drop']) : null;
        $stops = array_map(fn ($s) => GeoPoint::from($s), $data['stops'] ?? []);
        $at = isset($data['scheduled_at']) ? CarbonImmutable::parse($data['scheduled_at']) : CarbonImmutable::now();
        // Who is around now only matters for rides dispatched now.
        $dispatchedNow = ! isset($data['scheduled_at']);

        $pickupZone = self::pickupZone($pickup);
        $pickupZone?->loadMissing('city.country');
        $dropZone = $drop ? Zone::findByPoint($drop->lat, $drop->lng) : null;

        // Rentals are priced by package – the route is informational only.
        $route = $drop ? $this->maps->route($pickup, $drop, $stops) : new RouteResult(0, 0, null, 'none');

        [$promo, $promoStatus] = $this->resolvePromo($data['promo_code'] ?? null, $rider, $pickupZone);

        $types = VehicleType::active()
            ->when($data['vehicle_type_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->get()
            ->filter(fn (VehicleType $type) => $type->supports($service));

        $options = [];
        foreach ($types as $type) {
            $applyPromo = $promo && $this->promos->appliesToVehicleType($promo, $type->id);

            try {
                $fare = $this->pricing->calculate(new FareInput(
                    vehicleType: $type,
                    service: $service,
                    distanceKm: $service === ServiceType::Rental ? 0 : $route->distanceKm,
                    durationMin: $service === ServiceType::Rental ? 0 : $route->durationMin,
                    at: $at,
                    pickupZone: $pickupZone,
                    dropZone: $dropZone,
                    rentalHours: $data['rental_hours'] ?? null,
                    roundTrip: (bool) ($data['is_round_trip'] ?? false),
                    outstationDays: (int) ($data['outstation_days'] ?? 1),
                    promo: $applyPromo ? $promo : null,
                ));
            } catch (ApiException $e) {
                if (in_array($e->errorCode, ['no_fare_plan', 'invalid_rental_package'], true)) {
                    continue; // vehicle type (or this rental package) not offered in this zone
                }
                throw $e;
            }

            $quote = $this->quotes->store($rider->id, [
                'vehicle_type_id' => $type->id,
                'ride_type' => $rideType->value,
                'pickup' => $data['pickup'],
                'drop' => $data['drop'] ?? null,
                'stops' => $data['stops'] ?? [],
                // In the app's timezone (UTC), whatever offset the app sent, so the stored pickup time is the real moment.
                'scheduled_at' => isset($data['scheduled_at']) ? $at->setTimezone(config('app.timezone'))->toIso8601String() : null,
                'rental_hours' => $data['rental_hours'] ?? null,
                'is_round_trip' => (bool) ($data['is_round_trip'] ?? false),
                'outstation_days' => (int) ($data['outstation_days'] ?? 1),
                'pickup_zone_id' => $pickupZone?->id,
                'drop_zone_id' => $dropZone?->id,
                'route' => $route->toArray(),
                'promo_code_id' => $applyPromo && $fare->discount > 0 ? $promo->id : null,
                'fare' => $fare->toArray(),
            ]);

            $options[] = [
                'vehicle_type' => new VehicleTypeResource($type),
                ...$quote,
                'fare' => $fare->toRiderArray(),
                'promo_applied' => $fare->discount > 0,
                'drivers_nearby' => $dispatchedNow ? $this->driversNearby($type, $pickup, $drop) : null,
            ];
        }

        if (! $options) {
            throw new ApiException(__('No vehicles are available for this trip type here.'), 422, 'no_vehicle_types');
        }

        return [
            'ride_type' => $rideType->value,
            'zone' => $pickupZone ? ['id' => $pickupZone->id, 'name' => $pickupZone->name, 'is_airport' => $pickupZone->is_airport] : null,
            'drop_zone' => $dropZone ? ['id' => $dropZone->id, 'name' => $dropZone->name, 'is_airport' => $dropZone->is_airport] : null,
            'route' => $route->toArray(),
            'surge' => $this->surgeSummary($options),
            'promo' => $promoStatus,
            'options' => $options,
        ];
    }

    /** Drivers dispatch would offer this trip to right now (same rules), within its widest search radius. */
    private function driversNearby(VehicleType $type, GeoPoint $pickup, ?GeoPoint $drop): int
    {
        $trip = (new Ride)->forceFill([
            'vehicle_type_id' => $type->id,
            'pickup_lat' => $pickup->lat,
            'pickup_lng' => $pickup->lng,
            'drop_lat' => $drop?->lat,
            'drop_lng' => $drop?->lng,
        ]);

        return $this->dispatch->candidates($trip, (float) setting('dispatch.max_search_radius_km'))->count();
    }

    /** The active zone at the pickup; outside every zone is refused while pricing.require_zone is on. */
    public static function pickupZone(GeoPoint $pickup): ?Zone
    {
        $zone = Zone::findByPoint($pickup->lat, $pickup->lng);
        if (! $zone && setting('pricing.require_zone')) {
            throw new ApiException(__('Sorry, we do not operate at this pickup location yet.'), 422, 'outside_service_area');
        }

        return $zone;
    }

    /** The fare plan service for a ride type: instant and scheduled rides use the city ride plans, rentals and outstation trips their own. */
    public static function serviceFor(RideType $type): ServiceType
    {
        return match ($type) {
            RideType::Instant, RideType::Scheduled => ServiceType::Ride,
            RideType::Rental => ServiceType::Rental,
            RideType::Outstation => ServiceType::Outstation,
        };
    }

    /** An invalid promo never blocks the estimate – it is reported and skipped. */
    private function resolvePromo(?string $code, User $rider, ?Zone $zone): array
    {
        if (blank($code)) {
            return [null, null];
        }

        try {
            $promo = $this->promos->validateFor($code, $rider, $zone);

            return [$promo, ['code' => $promo->code, 'valid' => true, 'title' => $promo->title]];
        } catch (ApiException $e) {
            return [null, ['code' => strtoupper($code), 'valid' => false, 'message' => $e->getMessage(), 'error_code' => $e->errorCode]];
        }
    }

    /** The highest surge multiplier among the options, and whether any option is surged (above 1.0). */
    private function surgeSummary(array $options): array
    {
        $max = collect($options)->max(fn ($o) => $o['fare']['surge_multiplier']) ?? 1.0;

        return ['active' => $max > 1.0, 'multiplier' => $max];
    }
}
