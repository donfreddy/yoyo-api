<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Enums\PaymentMethod;
use App\Enums\RideStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Rider\BookRideRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\RideReceiptResource;
use App\Http\Resources\RideResource;
use App\Models\Ride;
use App\Services\Payment\PaymentService;
use App\Services\Ride\NoShowService;
use App\Services\Ride\RideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RideController extends ApiController
{
    private const RELATIONS = ['stops', 'vehicleType', 'driver.user', 'vehicle', 'riderRating', 'noShowReports'];

    /** RideService books against a fare quote and works out cancellation fees. */
    public function __construct(private readonly RideService $rides) {}

    /** The rider's rides, newest first and paginated; ?status takes a comma-separated list of statuses. */
    public function index(Request $request): JsonResponse
    {
        $rides = $request->user()->rides()
            ->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', explode(',', $request->string('status'))))
            ->latest()
            ->paginate((int) setting('ride.history_per_page'));

        return $this->success(RideResource::collection($rides));
    }

    /**
     * Books at the quoted price and starts dispatch (scheduled rides wait); refused for an expired or used quote, a ride in progress
     * or unpaid dues. With an optional Idempotency-Key header, a retry answers 200 with the ride already booked.
     */
    public function store(BookRideRequest $request): JsonResponse
    {
        $ride = $this->rides->book($request->user(), $request->validated());

        // A retried booking (same Idempotency-Key) answers 200 with the ride it already booked.
        return $this->success(new RideResource($ride->load(self::RELATIONS)), __('Ride booked.'), $ride->wasRecentlyCreated ? 201 : 200);
    }

    /** The rider's ride in progress with its driver, vehicle, stops and unread chat count, or null when there is none. */
    public function active(Request $request): JsonResponse
    {
        $ride = $request->user()->activeRide()?->load(self::RELATIONS)->loadCount(Ride::unreadMessagesCount($request->user()));

        return $this->success($ride?->toResource(RideResource::class));
    }

    /** One of the rider's own rides with its driver, vehicle, stops and unread chat count; 404 for anyone else's. */
    public function show(Request $request, Ride $ride): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);

        return $this->success(new RideResource($ride->load(self::RELATIONS)->loadCount(Ride::unreadMessagesCount($request->user()))));
    }

    /** Cancels the rider's own ride; free before a driver is assigned and for a grace period after, then a fee applies. Refused once started. */
    public function cancel(Request $request, Ride $ride): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        $ride = $this->rides->cancelByRider($ride, $request->user(), $reason);

        return $this->success(new RideResource($ride->load(self::RELATIONS)), $ride->cancellation_fee > 0
            ? __('Ride cancelled. A cancellation fee of :fee applies.', ['fee' => money($ride->cancellation_fee)])
            : __('Ride cancelled.'));
    }

    /** The rider reports that the accepted driver never arrived: the ride goes to another driver (see NoShowService). */
    public function reportDriverNoShow(Request $request, Ride $ride, NoShowService $noShows): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $ride = $noShows->reportDriver($ride, $request->user());

        return $this->success(new RideResource($ride->load(self::RELATIONS)), __('Sorry about that. We are finding you another driver.'));
    }

    /** The rider contests the no-show fee charged on their ride; the support team reviews it. */
    public function disputeNoShow(Request $request, Ride $ride, NoShowService $noShows): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $noShows->dispute($ride, $reason);

        return $this->success(new RideResource($ride->load(self::RELATIONS)), __('Thanks. Our team will review the no-show fee.'));
    }

    /** Link for trusted contacts to follow the trip live; stops working when the ride ends. */
    public function share(Request $request, Ride $ride): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);

        if ($ride->status->isFinal()) {
            return $this->error(__('This ride has ended.'), 409, 'ride_ended');
        }

        return $this->success(['url' => route('trip-share', $ride->ensureShareToken())]);
    }

    /** Wallet tips are sent at once; card / online tips return a checkout page to open. */
    public function tip(Request $request, Ride $ride, PaymentService $payments): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->only([PaymentMethod::Wallet, PaymentMethod::Card, PaymentMethod::Online])],
            'gateway' => ['required_unless:method,wallet', 'nullable', 'string', 'max:30'],
        ]);

        $payment = $payments->tip($ride, $request->user(), (float) $data['amount'], PaymentMethod::from($data['method']), $data['gateway'] ?? null);

        return $this->created(new PaymentResource($payment), $payment->method === PaymentMethod::Wallet ? __('Thanks! Your tip was sent.') : null);
    }

    /** Switches the payment method before the ride ends; once an unpaid card or online ride has ended, only the wallet can settle it. */
    public function changePaymentMethod(Request $request, Ride $ride, PaymentService $payments): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        $method = $request->validate(['payment_method' => ['required', Rule::enum(PaymentMethod::class)]])['payment_method'];

        $ride = $payments->changeRideMethod($ride, PaymentMethod::from($method));

        return $this->success(new RideResource($ride->load(self::RELATIONS)), __('Payment method updated.'));
    }

    /** The receipt of the rider's own completed ride, or of a cancelled one charged a fee, with its payments; 404 otherwise. */
    public function receipt(Request $request, Ride $ride): JsonResponse
    {
        $this->abortUnlessOwner($ride, 'rider_id', $request->user()->id);
        abort_unless($ride->status === RideStatus::Completed || (float) $ride->cancellation_fee > 0, 404);

        return $this->success(new RideReceiptResource($ride->load([...self::RELATIONS, 'payments'])));
    }
}
