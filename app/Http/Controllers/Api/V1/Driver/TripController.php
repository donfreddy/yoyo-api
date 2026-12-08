<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Driver\CompleteTripRequest;
use App\Http\Resources\RideResource;
use App\Http\Resources\RideStopResource;
use App\Models\Ride;
use App\Models\RideStop;
use App\Services\Ride\TripService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TripController extends ApiController
{
    private const RELATIONS = ['stops', 'vehicleType', 'rider', 'driverRating'];

    /** TripService runs each step of the trip and refuses any step taken out of order. */
    public function __construct(private readonly TripService $trips) {}

    /** The driver's trips, newest first and paginated; ?status takes a comma-separated list of statuses. */
    public function index(Request $request): JsonResponse
    {
        $rides = $this->currentDriver()->rides()
            ->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', explode(',', $request->string('status'))))
            ->latest()
            ->paginate((int) setting('ride.history_per_page'));

        return $this->success(RideResource::collection($rides));
    }

    /** The driver's ride in progress with its stops, rider and unread chat count, or null when there is none. */
    public function active(Request $request): JsonResponse
    {
        $ride = $this->currentDriver()->activeRide()?->load(self::RELATIONS)->loadCount(Ride::unreadMessagesCount($request->user()));

        return $this->success($ride?->toResource(RideResource::class));
    }

    /** One of the driver's own trips with its stops, rider and the rating the driver gave; 404 for anyone else's. */
    public function show(Ride $ride): JsonResponse
    {
        return $this->respond($this->owned($ride));
    }

    /** Marks the driver at the pickup and tells the rider; refused unless accepted, or when a fresh GPS fix is too far from the pickup. */
    public function arrived(Ride $ride): JsonResponse
    {
        return $this->respond($this->trips->arrived($this->owned($ride), $this->currentDriver()), __('Rider notified that you have arrived.'));
    }

    /** Starts the trip after arrival once the rider's PIN matches (when PINs are on) and records the waiting time. */
    public function start(Request $request, Ride $ride): JsonResponse
    {
        $otp = $request->validate(['otp' => [setting('ride.otp_enabled') ? 'required' : 'nullable', 'string', 'max:10']])['otp'] ?? null;

        return $this->respond($this->trips->start($this->owned($ride), $this->currentDriver(), $otp), __('Trip started.'));
    }

    /** Marks a stop on the driver's own started trip as reached (the first time only); 404 for a stop on another ride. */
    public function stopArrived(Ride $ride, RideStop $stop): JsonResponse
    {
        return $this->success(new RideStopResource($this->trips->stopArrived($this->owned($ride), $stop)));
    }

    /** Ends the trip: final fare from the GPS trail or the app's distance plus tolls, then settlement and rewards; card rides are charged. */
    public function complete(CompleteTripRequest $request, Ride $ride): JsonResponse
    {
        $ride = $this->trips->complete($this->owned($ride), $this->currentDriver(), (float) $request->validated('distance_km'), (float) ($request->validated('tolls') ?? 0));

        $amount = ['amount' => money($ride->total_fare)];

        return $this->respond($ride, $ride->payment_method === PaymentMethod::Cash
            ? __('Trip completed. Collect :amount.', $amount)
            : __('Trip completed. The rider pays :amount in the app.', $amount));
    }

    /** Cancels before the trip starts: a rider no-show (after the free wait) charges the rider's fee, any other reason re-dispatches the ride. */
    public function cancel(Request $request, Ride $ride): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'rider_no_show' => ['nullable', 'boolean']]);

        $ride = $this->trips->cancelByDriver($this->owned($ride), $this->currentDriver(), $data['reason'], (bool) ($data['rider_no_show'] ?? false));

        return $this->success(['ride_status' => $ride->status->value], __('Trip cancelled.'));
    }

    /** Records the rider's cash as paid on the driver's own completed cash trip; refused when there is no cash left to collect. */
    public function collectCash(Ride $ride): JsonResponse
    {
        return $this->respond($this->trips->collectCash($this->owned($ride)), __('Cash payment recorded.'));
    }

    /** The ride, once checked to be the signed-in driver's own (404 otherwise). */
    private function owned(Ride $ride): Ride
    {
        $this->abortUnlessOwnedByCurrentDriver($ride);

        return $ride;
    }

    /** The ride as the driver app shows it (stops, rider, rating and unread chat count), with an optional message. */
    private function respond(Ride $ride, ?string $message = null): JsonResponse
    {
        return $this->success(new RideResource($ride->load(self::RELATIONS)->loadCount(Ride::unreadMessagesCount(request()->user()))), $message);
    }
}
