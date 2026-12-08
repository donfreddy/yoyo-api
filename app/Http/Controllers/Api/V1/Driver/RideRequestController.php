<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\RideRequestResource;
use App\Http\Resources\RideResource;
use App\Models\RideRequest;
use App\Services\Dispatch\DispatchService;
use App\Services\Safety\DeviceIntegrityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Incoming offers. Until push arrives, the driver app polls `current` while online. */
class RideRequestController extends ApiController
{
    /** Dispatch decides which accept wins; the device integrity check can keep untrusted phones from accepting. */
    public function __construct(private readonly DispatchService $dispatch, private readonly DeviceIntegrityService $integrity) {}

    /** The driver's newest offer still inside its countdown, with the ride and rider, or null when there is none. */
    public function current(): JsonResponse
    {
        $offer = $this->currentDriver()->rideRequests()->pending()
            ->where('expires_at', '>', now())
            ->with('ride.rider')
            ->latest('id')
            ->first();

        return $this->success($offer ? new RideRequestResource($offer) : null);
    }

    /** Accepts the driver's own offer and returns the ride; refused on an untrusted phone, after expiry, once taken or while on a trip. */
    public function accept(Request $request, RideRequest $rideRequest): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($rideRequest);
        $this->integrity->ensureTrusted($request->user());

        $ride = $this->dispatch->accept($rideRequest, $this->currentDriver());

        return $this->success(new RideResource($ride->load(['stops', 'vehicleType', 'rider'])), __('Ride accepted. Head to the pickup point.'));
    }

    /** Declines the driver's own offer (optional reason) and offers the ride to the next driver; an already answered offer is left alone. */
    public function reject(Request $request, RideRequest $rideRequest): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($rideRequest);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;

        $this->dispatch->reject($rideRequest, $reason);

        return $this->success(message: __('Ride request declined.'));
    }
}
