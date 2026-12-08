<?php

namespace App\Services\Ride;

use App\Enums\CancelledBy;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RideStatus;
use App\Events\RideStatusChanged;
use App\Exceptions\ApiException;
use App\Models\PromoCode;
use App\Models\Ride;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Zone;
use App\Services\Dispatch\DispatchService;
use App\Services\Maps\AddressResolver;
use App\Services\Payment\PaymentMethods;
use App\Services\Pricing\FareQuoteService;
use App\Services\Promo\PromoService;
use App\Services\Wallet\RideSettlementService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Rider-side ride lifecycle: book against a fare quote (upfront price) and cancel with fee rules. */
class RideService
{
    /** Quotes and promos price the booking; addresses, payment-method checks, dispatch and fee settlement do the rest. */
    public function __construct(
        private readonly FareQuoteService $quotes,
        private readonly PromoService $promos,
        private readonly DispatchService $dispatch,
        private readonly RideSettlementService $settlement,
        private readonly PaymentMethods $paymentMethods,
        private readonly AddressResolver $addressResolver,
    ) {}

    /**
     * @param  array{quote_id: string, payment_method: string, pickup_address: string, drop_address?: ?string,
     *               stop_addresses?: array<int, ?string>, pickup_note?: ?string, passenger_name?: ?string, passenger_phone?: ?string,
     *               passenger_count?: ?int, luggage_count?: ?int, idempotency_key?: ?string}  $data
     */
    public function book(User $rider, array $data, bool $autoDispatch = true): Ride
    {
        $key = $data['idempotency_key'] ?? null;
        if ($booked = $this->bookedWithKey($rider, $key)) {
            return $booked;
        }

        $quote = $this->validQuote($rider, $data['quote_id']);

        // A ride with a pickup time (a scheduled ride, or an outstation trip leaving later) waits until it is due.
        $scheduled = $quote['scheduled_at'] !== null;
        $scheduledAt = $scheduled ? Carbon::parse($quote['scheduled_at'])->setTimezone(config('app.timezone')) : null;
        if ($scheduledAt) {
            $this->assertSchedulable($rider, $scheduledAt);
        }

        $this->assertNoActiveRide($rider, $scheduled);

        $method = PaymentMethod::from($data['payment_method']);
        if (! $this->paymentMethods->isAvailable($method)) {
            throw new ApiException(__('This payment method is not available.'), 422, 'payment_method_unavailable');
        }
        $this->assertCanPay($rider, $method, (float) $quote['fare']['total']);

        $pickupZone = Zone::find($quote['pickup_zone_id']);
        $dropZone = Zone::find($quote['drop_zone_id']);

        // The quote was priced with the promo; re-check it so usage limits can't be raced.
        $promo = $quote['promo_code_id'] ? PromoCode::find($quote['promo_code_id']) : null;
        if ($promo) {
            $this->promos->validateFor($promo->code, $rider, $pickupZone);
        }

        $fare = $quote['fare'];
        $this->assertSeats($quote['vehicle_type_id'], $data['passenger_count'] ?? null);
        // Looked up before the transaction: a reverse geocode is an HTTP call.
        $addresses = $this->addresses($data, $quote);

        $ride = DB::transaction(function () use ($rider, $data, $key, $quote, $method, $pickupZone, $dropZone, $promo, $scheduled, $scheduledAt, $fare, $addresses) {
            // One booking at a time per rider: a double tap waits here, then finds its ride or the quote already used.
            User::whereKey($rider->id)->lockForUpdate()->first();
            if ($booked = $this->bookedWithKey($rider, $key)) {
                return $booked;
            }
            $this->validQuote($rider, $data['quote_id']);
            $this->assertNoActiveRide($rider, $scheduled);

            $ride = Ride::create([
                'rider_id' => $rider->id,
                'idempotency_key' => $key,
                'vehicle_type_id' => $quote['vehicle_type_id'],
                'zone_id' => $pickupZone?->id,
                'city_id' => $pickupZone?->city_id,
                'ride_type' => $quote['ride_type'],
                'status' => $scheduled ? RideStatus::Scheduled : RideStatus::Searching,
                'is_round_trip' => $quote['is_round_trip'],
                'is_airport_ride' => (bool) ($pickupZone?->is_airport || $dropZone?->is_airport),
                'scheduled_at' => $scheduledAt,
                'rental_hours' => $quote['rental_hours'],
                'rental_package' => $fare['meta']['rental_package'] ?? null,
                'is_for_other' => filled($data['passenger_name'] ?? null),
                'passenger_name' => $data['passenger_name'] ?? null,
                'passenger_phone' => $data['passenger_phone'] ?? null,
                'pickup_address' => $addresses['pickup'] ?? '',
                'pickup_lat' => $quote['pickup']['lat'],
                'pickup_lng' => $quote['pickup']['lng'],
                'pickup_note' => $data['pickup_note'] ?? null,
                'passenger_count' => $data['passenger_count'] ?? null,
                'luggage_count' => $data['luggage_count'] ?? null,
                'drop_address' => $addresses['drop'],
                'drop_lat' => $quote['drop']['lat'] ?? null,
                'drop_lng' => $quote['drop']['lng'] ?? null,
                'route_polyline' => $quote['route']['polyline'],
                'estimated_distance_km' => $quote['route']['distance_km'],
                'estimated_duration_min' => $quote['route']['duration_min'],
                'currency' => $fare['currency'],
                'estimated_fare' => $fare['total'],
                'surge_multiplier' => $fare['surge_multiplier'],
                'promo_code_id' => $promo?->id,
                'discount_amount' => $fare['discount'],
                'fare_breakdown' => $fare,
                'payment_method' => $method,
                'payment_status' => PaymentStatus::Pending,
            ]);

            foreach ($quote['stops'] as $i => $stop) {
                $ride->stops()->create([
                    'sort_order' => $i + 1,
                    'address' => $addresses['stops'][$i] ?? '',
                    'lat' => $stop['lat'],
                    'lng' => $stop['lng'],
                ]);
            }

            $ride->statusLogs()->create(['to_status' => $ride->status->value, 'actor_type' => $rider->getMorphClass(), 'actor_id' => $rider->id, 'note' => 'Booked']);
            $this->quotes->forget($data['quote_id']);

            return $ride;
        });

        if (! $ride->wasRecentlyCreated) {
            return $ride;
        }
        RideStatusChanged::dispatch($ride);

        if (! $scheduled && $autoDispatch) {
            $this->dispatch->start($ride);
        } elseif (! $scheduled) {
            // Manual dispatch (admin phone bookings): the clock starts, the admin picks the driver.
            $ride->forceFill(['dispatch_round' => 1, 'dispatch_started_at' => now(), 'manual_dispatch' => true])->save();
        }

        return $ride->refresh();
    }

    /** The ride this rider already booked with this Idempotency-Key (a retried request), or null. */
    private function bookedWithKey(User $rider, ?string $key): ?Ride
    {
        return $key === null ? null : $rider->rides()->where('idempotency_key', $key)->first();
    }

    /** The rider's own unexpired quote; 422 once it expired or was used for a booking. */
    private function validQuote(User $rider, string $quoteId): array
    {
        return $this->quotes->get($quoteId, $rider->id)
            ?? throw new ApiException(__('This price has expired. Please refresh the fare estimate.'), 422, 'quote_expired');
    }

    /** 409 when the rider already has a ride in progress; rides booked for later don't count. */
    private function assertNoActiveRide(User $rider, bool $scheduled): void
    {
        if (! $scheduled && $rider->activeRide()) {
            throw new ApiException(__('You already have a ride in progress.'), 409, 'active_ride');
        }
    }

    /** A booking for later must still be in the future, and a rider may hold only so many (ride.max_scheduled_per_rider, 0 = no limit). */
    private function assertSchedulable(User $rider, CarbonInterface $at): void
    {
        if ($at->isPast()) {
            throw new ApiException(__('This pickup time has passed. Please choose a new time.'), 422, 'schedule_time_passed');
        }

        $limit = (int) setting('ride.max_scheduled_per_rider');
        if ($limit > 0 && $rider->rides()->where('status', RideStatus::Scheduled)->count() >= $limit) {
            throw new ApiException(__('You can have up to :count rides booked for later.', ['count' => $limit]), 422, 'too_many_scheduled');
        }
    }

    /** The vehicle type must seat everyone booked (a missing count means the rider didn't say). */
    private function assertSeats(int $vehicleTypeId, ?int $passengers): void
    {
        $capacity = (int) VehicleType::whereKey($vehicleTypeId)->value('capacity');
        if ($passengers !== null && $capacity > 0 && $passengers > $capacity) {
            throw new ApiException(__('This vehicle seats up to :count passengers.', ['count' => $capacity]), 422, 'too_many_passengers');
        }
    }

    /**
     * Pickup, drop and stop addresses: the app's text, or the server's lookup of the quote's coordinates; null when unknown.
     *
     * @return array{pickup: ?string, drop: ?string, stops: array<int, ?string>}
     */
    private function addresses(array $data, array $quote): array
    {
        return [
            'pickup' => $this->addressResolver->resolve($data['pickup_address'] ?? null, $quote['pickup']['lat'], $quote['pickup']['lng']),
            // A drop-off nobody can name is '' (null means the ride has none, like a rental).
            'drop' => isset($quote['drop']['lat']) ? $this->addressResolver->resolve($data['drop_address'] ?? null, $quote['drop']['lat'], $quote['drop']['lng']) ?? '' : null,
            'stops' => array_map(fn ($stop, $i) => $this->addressResolver->resolve($data['stop_addresses'][$i] ?? null, $stop['lat'], $stop['lng']),
                $quote['stops'], array_keys($quote['stops'])),
        ];
    }

    /** Unpaid fees (a negative wallet) must be settled first; wallet rides need the upfront price available. */
    private function assertCanPay(User $rider, PaymentMethod $method, float $total): void
    {
        $unpaid = $rider->rides()
            ->where('status', RideStatus::Completed)
            ->whereIn('payment_method', [PaymentMethod::Card, PaymentMethod::Online])
            ->where('payment_status', PaymentStatus::Pending)
            ->latest('id')
            ->first(['id', 'uuid', 'booking_number', 'total_fare']);

        if ($unpaid) {
            throw new ApiException(__('Please pay for your last ride (:number) before booking.', ['number' => $unpaid->booking_number]), 422, 'unpaid_ride', data: ['ride_uuid' => $unpaid->uuid, 'amount' => (float) $unpaid->total_fare]);
        }

        $balance = (float) $rider->wallet_balance;

        if ($balance < 0) {
            throw new ApiException(__('Please pay your outstanding balance of :amount before booking.', ['amount' => money(-$balance)]), 422, 'outstanding_dues', data: ['dues' => -$balance]);
        }

        if ($method === PaymentMethod::Wallet && $balance < $total) {
            throw new ApiException(__('Your wallet balance is too low for this ride. Top up or choose another payment method.'), 422, 'insufficient_balance', data: ['balance' => $balance, 'required' => $total]);
        }
    }

    /** Starts dispatch for a scheduled ride whose pickup time is near. */
    public function releaseScheduled(Ride $ride): void
    {
        // Locked and re-read: a rider cancelling at the same moment must not be overwritten by the release.
        $released = DB::transaction(function () use ($ride) {
            $locked = Ride::whereKey($ride->id)->lockForUpdate()->first();
            if ($locked?->status !== RideStatus::Scheduled) {
                return false;
            }
            $locked->transitionTo(RideStatus::Searching, note: 'Scheduled pickup approaching');
            $ride->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($released) {
            $this->dispatch->start($ride);
        }
    }

    /** Cancels a scheduled ride that was never released, long after its pickup time, without a fee (the rider is told). */
    public function expireScheduled(Ride $ride): Ride
    {
        return $this->cancel($ride, CancelledBy::System, null, 'Scheduled pickup time passed', 0.0);
    }

    /** Cancels for the rider with the fee riderCancellationFee() works out; 409 when the ride can no longer be cancelled. */
    public function cancelByRider(Ride $ride, User $rider, ?string $reason): Ride
    {
        return $this->cancel($ride, CancelledBy::Rider, $rider, $reason, $this->riderCancellationFee($ride));
    }

    /** Cancels from the admin panel without a fee; the admin and the reason go into the status log. */
    public function cancelByAdmin(Ride $ride, Model $admin, string $reason): Ride
    {
        return $this->cancel($ride, CancelledBy::Admin, $admin, $reason, 0.0);
    }

    /** Free before a driver is assigned and within the grace period after; always charged once the driver has arrived. */
    public function riderCancellationFee(Ride $ride): float
    {
        $terms = $ride->riderCancellationTerms();

        return $terms && $terms['free_seconds_left'] === 0 ? $terms['fee'] : 0.0;
    }

    /** Locks the ride, withdraws open offers, frees the driver, cancels and charges any fee; throws 409 when it can't be cancelled. */
    public function cancel(Ride $ride, CancelledBy $by, ?Model $actor, ?string $reason, float $fee): Ride
    {
        return DB::transaction(function () use ($ride, $by, $actor, $reason, $fee) {
            $ride = Ride::whereKey($ride->id)->lockForUpdate()->first();

            if (! $ride->status->canTransitionTo(RideStatus::Cancelled)) {
                throw new ApiException(__('This ride can no longer be cancelled.'), 409, 'not_cancellable');
            }

            $this->dispatch->closePendingOffers($ride);
            $ride->driver?->update(['is_on_trip' => false]);

            $ride->forceFill([
                'cancelled_by' => $by,
                'cancel_reason' => $reason,
                'cancellation_fee' => $fee,
                'payment_status' => $fee > 0 ? PaymentStatus::Pending : PaymentStatus::Cancelled,
            ]);
            $ride->transitionTo(RideStatus::Cancelled, $actor, $reason);
            $this->settlement->settleCancellationFee($ride);

            return $ride;
        });
    }
}
