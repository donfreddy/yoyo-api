<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\RideStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Driver\UpdateLocationRequest;
use App\Http\Resources\RideRequestResource;
use App\Http\Resources\RideResource;
use App\Http\Resources\VehicleResource;
use App\Models\Ride;
use App\Models\Zone;
use App\Services\Driver\DestinationService;
use App\Services\Incentive\IncentiveService;
use App\Services\Maps\GeoPoint;
use App\Services\Pricing\SurgeService;
use App\Services\Safety\DeviceIntegrityService;
use App\Services\Tracking\DriverStatusService;
use App\Services\Tracking\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatusController extends ApiController
{
    /** DriverStatusService switches the driver online or offline and counts today's online time. */
    public function __construct(private readonly DriverStatusService $status) {}

    /** Everything the driver home screen needs: online state, today's totals, rating, wallet, vehicle, active ride, open offer and destination. */
    public function home(DestinationService $destinations): JsonResponse
    {
        $driver = $this->currentDriver()->load(['user', 'currentVehicle.vehicleType']);
        $today = $driver->rides()->where('status', RideStatus::Completed)->where('completed_at', '>=', $driver->localStartOfDay());

        return $this->success([
            'is_online' => $driver->is_online,
            'is_on_trip' => $driver->is_on_trip,
            'online_minutes_today' => $this->status->onlineMinutesToday($driver),
            'today' => [
                'trips' => (clone $today)->count(),
                'earnings' => (float) (clone $today)->sum('driver_earning'),
                'tips' => (float) (clone $today)->sum('tip_amount'),
            ],
            'rating' => (float) $driver->user->rating,
            'acceptance_rate' => $driver->acceptance_rate,
            // Below min_balance (unpaid commission on cash rides) the driver gets no trips.
            'wallet' => ['balance' => (float) $driver->user->wallet_balance, 'min_balance' => (float) setting('wallet.driver_min_balance')],
            'currency' => setting('currency.code'),
            'current_vehicle' => $driver->currentVehicle ? new VehicleResource($driver->currentVehicle) : null,
            'active_ride' => $driver->activeRide()?->load(['stops', 'vehicleType', 'rider'])?->toResource(RideResource::class),
            'pending_offer' => $driver->rideRequests()->pending()->where('expires_at', '>', now())->with('ride.rider')->latest('id')->first()?->toResource(RideRequestResource::class),
            'location_interval_seconds' => (int) setting('tracking.location_interval_seconds'),
            // Null while destination mode is off in the admin panel.
            'destination_mode' => $destinations->state($driver),
        ]);
    }

    /** Going online checks the phone, the documents and unpaid dues; going offline is refused during a trip and hands open offers on. */
    public function toggle(Request $request, IncentiveService $incentives, DeviceIntegrityService $integrity): JsonResponse
    {
        $online = $request->validate(['online' => ['required', 'boolean']])['online'];
        if ($online) {
            $integrity->ensureTrusted($request->user());
        }
        $driver = $online ? $this->status->goOnline($this->currentDriver()) : $this->status->goOffline($this->currentDriver());
        if (! $online) {
            $incentives->evaluate($driver); // an online-hours target may have just been reached
        }

        return $this->success(['is_online' => $driver->is_online], $online ? __('You are online.') : __('You are offline.'));
    }

    /** Takes one GPS fix or a buffered batch and returns how many points were kept; jumps are dropped, mock GPS refused when blocking is on. */
    public function updateLocation(UpdateLocationRequest $request, LocationService $locations): JsonResponse
    {
        $accepted = $locations->record($this->currentDriver(), $request->points(), $request->boolean('is_mock'));

        return $this->success(['accepted' => $accepted]);
    }

    /** Recent ride requests binned into grid cells around the driver, plus zones currently surging. */
    public function heatmap(SurgeService $surge): JsonResponse
    {
        $driver = $this->currentDriver()->load('currentVehicle');
        $precision = (int) setting('tracking.heatmap_cell_precision');
        $radiusKm = (float) setting('dispatch.max_search_radius_km');
        $vehicleTypeId = $driver->currentVehicle?->vehicle_type_id;

        [$minLat, $maxLat, $minLng, $maxLng] = $driver->current_lat === null ? [0, 0, 0, 0]
            : (new GeoPoint($driver->current_lat, $driver->current_lng))->boundingBox($radiusKm);

        $cells = $driver->current_lat === null ? collect() : Ride::query()
            ->where('created_at', '>=', now()->subMinutes((int) setting('tracking.heatmap_window_minutes')))
            ->whereBetween('pickup_lat', [$minLat, $maxLat])
            ->whereBetween('pickup_lng', [$minLng, $maxLng])
            ->get(['pickup_lat', 'pickup_lng'])
            ->groupBy(fn (Ride $r) => round($r->pickup_lat, $precision).','.round($r->pickup_lng, $precision))
            ->map(fn ($rides, $key) => ['lat' => (float) explode(',', $key)[0], 'lng' => (float) explode(',', $key)[1], 'requests' => $rides->count()])
            ->values();

        $surgingZones = Zone::active()->with('city')->where('city_id', $driver->city_id)->get()
            ->map(fn (Zone $zone) => ['zone' => $zone, 'surge' => $vehicleTypeId ? $surge->multiplierFor($zone, $vehicleTypeId, now()) : null])
            ->filter(fn ($z) => $z['surge']?->isActive())
            ->map(fn ($z) => ['id' => $z['zone']->id, 'name' => $z['zone']->name, 'multiplier' => $z['surge']->multiplier, 'coordinates' => $z['zone']->coordinates])
            ->values();

        return $this->success(['cells' => $cells, 'surge_zones' => $surgingZones]);
    }
}
