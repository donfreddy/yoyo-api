<?php

namespace App\Services\Dispatch;

use App\Enums\RideRequestStatus;
use App\Enums\RideStatus;
use App\Enums\UserStatus;
use App\Events\RideRequestOffered;
use App\Exceptions\ApiException;
use App\Jobs\ContinueDispatch;
use App\Jobs\ExpireRideRequest;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\RideRequest;
use App\Services\Driver\DestinationService;
use App\Services\Maps\GeoPoint;
use App\Services\Maps\MapsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Finds a driver for a searching ride: rounds widen the radius, nearest (then longest-idle) or best-scored driver first,
 * sequential (one offer) or broadcast (batch, first accept wins). Row locks keep concurrent events safe.
 */
class DispatchService
{
    /** Drivers within this distance of each other are treated as equally close (fairness tie-break). */
    private const DISTANCE_BUCKET_KM = 0.5;

    /** Maps gives each offer's straight-line ETA; DestinationService skips drivers whose trip would not end nearer their destination. */
    public function __construct(
        private readonly MapsService $maps,
        private readonly DestinationService $destinations,
        private readonly DriverScorer $scorer,
    ) {}

    /** Begins the search at round one (the smallest radius), starts the time-limit clock and makes the first offers. */
    public function start(Ride $ride): void
    {
        $ride->forceFill(['dispatch_round' => 1, 'dispatch_started_at' => now()])->save();

        $this->dispatchNext($ride);
    }

    /** Offer the ride to the next driver(s), widen the search, or give up. Safe to call repeatedly. */
    public function dispatchNext(Ride $ride): void
    {
        $retryLater = false;

        $offers = DB::transaction(function () use ($ride, &$retryLater) {
            $ride = Ride::whereKey($ride->id)->lockForUpdate()->first();

            // Wait while offers are still open (sequential: one, broadcast: a batch); an admin sends manual-dispatch rides.
            if ($ride->status !== RideStatus::Searching || $ride->manual_dispatch || $ride->requests()->pending()->exists()) {
                return [];
            }

            if ($ride->dispatch_started_at?->diffInSeconds(now()) >= (int) setting('dispatch.max_total_seconds')) {
                $this->markNoDriverFound($ride);

                return [];
            }

            $candidates = $this->candidates($ride, $this->radiusForRound($ride->dispatch_round));

            while ($candidates->isEmpty()) {
                if ($ride->dispatch_round >= (int) setting('dispatch.max_rounds')) {
                    $this->markNoDriverFound($ride);

                    return [];
                }

                $radius = $this->radiusForRound($ride->dispatch_round);
                $ride->increment('dispatch_round');

                // Radius can't grow any more: give new drivers time to come online before retrying.
                if ($this->radiusForRound($ride->dispatch_round) <= $radius) {
                    $retryLater = true;

                    return [];
                }

                $candidates = $this->candidates($ride, $this->radiusForRound($ride->dispatch_round));
            }

            $batch = setting('dispatch.mode') === 'broadcast' ? (int) setting('dispatch.broadcast_batch_size') : 1;
            $chosen = $candidates->take(max(1, $batch));
            $this->logDecision($ride, 'offer', $candidates, $chosen);

            return $chosen->map(fn (array $candidate) => $this->offer($ride, $candidate['driver'], $candidate['distance_km'], score: $candidate['score']))->all();
        });

        foreach ($offers as $offer) {
            ExpireRideRequest::dispatch($offer->id)->delay($offer->expires_at->addSecond())->afterCommit();
        }

        if ($retryLater) {
            ContinueDispatch::dispatch($ride->id)->delay(now()->addSeconds((int) setting('dispatch.request_timeout_seconds')))->afterCommit();
        }
    }

    /**
     * Eligible drivers within $radiusKm of the pickup, sorted for offering: nearest first, or by score when scored matching is on.
     *
     * @return Collection<int, array{driver: Driver, distance_km: float, score: ?array{score: float, factors: array<string, float>}}>
     */
    public function candidates(Ride $ride, float $radiusKm): Collection
    {
        $pickup = new GeoPoint($ride->pickup_lat, $ride->pickup_lng);
        $scored = setting('dispatch.ranking') === 'scored';

        return Driver::available()
            ->withinBoundingBox($pickup->lat, $pickup->lng, $radiusKm)
            ->servingVehicleType($ride->vehicle_type_id)
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active)->where('wallet_balance', '>=', (float) setting('wallet.driver_min_balance')))
            ->whereDoesntHave('rideRequests', fn ($q) => $q->where('ride_id', $ride->id))
            ->whereDoesntHave('rideRequests', fn ($q) => $q->pending()->where('expires_at', '>', now()))
            ->with(['activeDestination', 'user'])
            ->get()
            ->map(function (Driver $driver) use ($pickup, $radiusKm, $scored) {
                $distanceKm = round($pickup->distanceTo(new GeoPoint($driver->current_lat, $driver->current_lng)), 2);

                return ['driver' => $driver, 'distance_km' => $distanceKm, 'score' => $scored ? $this->scorer->score($driver, $distanceKm, $radiusKm) : null];
            })
            ->filter(fn (array $c) => $c['distance_km'] <= $radiusKm && $this->destinations->allows($c['driver'], $ride))
            ->sortBy($scored ? [
                fn (array $a, array $b) => $b['score']['score'] <=> $a['score']['score'],
                fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km'],
            ] : [
                fn (array $a, array $b) => floor($a['distance_km'] / self::DISTANCE_BUCKET_KM) <=> floor($b['distance_km'] / self::DISTANCE_BUCKET_KM),
                fn (array $a, array $b) => ($a['driver']->last_trip_ended_at?->timestamp ?? 0) <=> ($b['driver']->last_trip_ended_at?->timestamp ?? 0),
                fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km'],
            ])
            ->values();
    }

    /** Search radius in km: the base radius plus one step per extra round, capped at the maximum radius setting. */
    public function radiusForRound(int $round): float
    {
        $radius = (float) setting('dispatch.search_radius_km') + (max(1, $round) - 1) * (float) setting('dispatch.radius_step_km');

        return min($radius, (float) setting('dispatch.max_search_radius_km'));
    }

    /** Driver accepts an offer. Exactly one accept can win, even when several arrive at once. */
    public function accept(RideRequest $request, Driver $driver): Ride
    {
        return DB::transaction(function () use ($request, $driver) {
            $ride = Ride::whereKey($request->ride_id)->lockForUpdate()->first();
            $request = RideRequest::whereKey($request->id)->lockForUpdate()->first();
            $driver = Driver::whereKey($driver->id)->lockForUpdate()->first();

            if ($request->driver_id !== $driver->id) {
                throw new ApiException(__('This ride was not offered to you.'), 404, 'offer_not_found');
            }
            if ($request->status !== RideRequestStatus::Pending || $request->expires_at->isPast()) {
                throw new ApiException(__('This ride request has expired.'), 409, 'offer_expired');
            }
            if ($ride->status !== RideStatus::Searching) {
                throw new ApiException(__('This ride is no longer available.'), 409, 'ride_unavailable');
            }
            if ($driver->is_on_trip) {
                throw new ApiException(__('Finish your current trip first.'), 409, 'on_trip');
            }

            $request->update(['status' => RideRequestStatus::Accepted, 'responded_at' => now()]);
            $this->closePendingOffers($ride);

            $ride->forceFill(['driver_id' => $driver->id, 'vehicle_id' => $driver->current_vehicle_id]);
            $ride->transitionTo(RideStatus::Accepted, $driver->user);

            $driver->forceFill(['is_on_trip' => true, 'accepted_requests' => $driver->accepted_requests + 1])->save();

            return $ride;
        });
    }

    /** Records the driver's refusal and offers the ride onward; an offer that is no longer pending is left alone. */
    public function reject(RideRequest $request, ?string $reason = null): void
    {
        $updated = RideRequest::whereKey($request->id)->pending()
            ->update(['status' => RideRequestStatus::Rejected, 'responded_at' => now(), 'reject_reason' => $reason]);

        if ($updated) {
            $this->dispatchNext($request->ride);
        }
    }

    /** Times out a pending offer whose countdown has ended and offers the ride onward; an answered offer is left alone. */
    public function expire(RideRequest $request): void
    {
        $updated = RideRequest::whereKey($request->id)->pending()->where('expires_at', '<=', now())
            ->update(['status' => RideRequestStatus::Timeout, 'responded_at' => now()]);

        if ($updated) {
            $this->dispatchNext($request->ride);
        }
    }

    /**
     * The assigned driver dropped out before the trip started: free them and search again.
     * Drivers already offered this ride are never offered it again.
     */
    public function redispatch(Ride $ride, Driver $driver, string $reason): void
    {
        DB::transaction(function () use ($ride, $driver, $reason) {
            // Locked and re-read, so a cancellation or another hand-over in the meantime is never overwritten.
            $locked = Ride::whereKey($ride->id)->lockForUpdate()->first();
            $driver = Driver::whereKey($driver->id)->lockForUpdate()->first();
            if ($locked->driver_id !== $driver->id || ! in_array($locked->status, [RideStatus::Accepted, RideStatus::Arrived], true)) {
                throw new ApiException(__('This trip can no longer be cancelled.'), 409, 'not_cancellable');
            }
            $locked->forceFill(['driver_id' => null, 'vehicle_id' => null, 'accepted_at' => null, 'arrived_at' => null]);
            $locked->transitionTo(RideStatus::Searching, $driver->user, $reason);
            $ride->setRawAttributes($locked->getAttributes(), true);

            $driver->forceFill(['is_on_trip' => false, 'cancelled_trips' => $driver->cancelled_trips + 1])->save();
        });

        $this->start($ride);
    }

    /**
     * Manual dispatch: an admin offers the ride to one chosen driver, even beyond the search radius. A scheduled ride is
     * released first; the driver still accepts or declines as usual, and other open offers stay open.
     */
    public function offerManually(Ride $ride, Driver $driver, Admin $admin): RideRequest
    {
        $offer = DB::transaction(function () use ($ride, $driver, $admin) {
            $ride = Ride::whereKey($ride->id)->lockForUpdate()->first();
            if ($ride->status === RideStatus::Scheduled) {
                $ride->forceFill(['dispatch_round' => 1, 'dispatch_started_at' => now()]);
                $ride->transitionTo(RideStatus::Searching, $admin, 'Sent to a driver by an admin');
            }
            if ($ride->status !== RideStatus::Searching) {
                throw new ApiException(__('This action is not possible while the ride is :status.', ['status' => __($ride->status->label())]), 409, 'invalid_ride_status');
            }

            $driver = $this->manualQuery($ride)->whereKey($driver->id)->lockForUpdate()->first()
                ?? throw new ApiException(__('This driver is not available for this ride right now.'), 422, 'driver_unavailable');
            $distance = round((new GeoPoint($ride->pickup_lat, $ride->pickup_lng))->distanceTo(new GeoPoint($driver->current_lat, $driver->current_lng)), 2);

            return $this->offer($ride, $driver, $distance, $ride->requests()->where('driver_id', $driver->id)->first());
        });

        ExpireRideRequest::dispatch($offer->id)->delay($offer->expires_at->addSecond())->afterCommit();
        ActivityLog::record('ride.manual_offer', "Offered ride {$ride->booking_number} to driver #{$driver->id}", $ride, ['driver_id' => $driver->id], $admin);

        return $offer;
    }

    /**
     * Drivers an admin can send the ride to by hand, nearest first: online, free, serving the vehicle type and without an
     * open offer, within $radiusKm of the pickup (drivers who declined or missed it before included).
     *
     * @return Collection<int, array{driver: Driver, distance_km: float}>
     */
    public function manualCandidates(Ride $ride, float $radiusKm, int $limit): Collection
    {
        $pickup = new GeoPoint($ride->pickup_lat, $ride->pickup_lng);

        return $this->manualQuery($ride)
            ->withinBoundingBox($pickup->lat, $pickup->lng, $radiusKm)
            ->with('user:id,name,phone,country_code,rating')
            ->get()
            ->map(fn (Driver $driver) => ['driver' => $driver, 'distance_km' => round($pickup->distanceTo(new GeoPoint($driver->current_lat, $driver->current_lng)), 2)])
            ->filter(fn (array $c) => $c['distance_km'] <= $radiusKm)
            ->sortBy('distance_km')
            ->take($limit)
            ->values();
    }

    /** Close every open offer for a ride (accepted by someone else, or the ride ended). */
    public function closePendingOffers(Ride $ride): void
    {
        foreach ($ride->requests()->pending()->get(['id', 'driver_id']) as $offer) {
            $closed = RideRequest::whereKey($offer->id)->pending()->update(['status' => RideRequestStatus::Cancelled, 'responded_at' => now()]);
            // A withdrawn offer was never the driver's to answer, so it leaves their acceptance rate.
            if ($closed) {
                Driver::whereKey($offer->driver_id)->where('total_requests', '>', 0)->decrement('total_requests');
            }
        }
    }

    /**
     * Creates a pending offer (distance, straight-line ETA, countdown, score when scored), or re-opens the driver's earlier one on this ride ($reuse:
     * one offer per driver and ride), counts it in the driver's acceptance rate and fires RideRequestOffered.
     */
    private function offer(Ride $ride, Driver $driver, float $distanceKm, ?RideRequest $reuse = null, ?array $score = null): RideRequest
    {
        $eta = $this->maps->straightLine(new GeoPoint($driver->current_lat, $driver->current_lng), new GeoPoint($ride->pickup_lat, $ride->pickup_lng));
        $attributes = [
            'dispatch_round' => $ride->dispatch_round,
            'status' => RideRequestStatus::Pending,
            'distance_km' => $distanceKm,
            'eta_minutes' => $eta->durationMin,
            'score' => $score['score'] ?? null,
            'score_factors' => $score['factors'] ?? null,
            'expires_at' => now()->addSeconds((int) setting('dispatch.request_timeout_seconds')),
        ];

        $request = $reuse
            ? tap($reuse)->update($attributes + ['responded_at' => null, 'reject_reason' => null])
            : $ride->requests()->create(['driver_id' => $driver->id] + $attributes);

        $driver->increment('total_requests');
        RideRequestOffered::dispatch($request);

        return $request;
    }

    /** Available drivers for this ride's vehicle type, with an active account and no open offer anywhere. */
    private function manualQuery(Ride $ride): Builder
    {
        return Driver::available()
            ->servingVehicleType($ride->vehicle_type_id)
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active))
            ->whereDoesntHave('rideRequests', fn ($q) => $q->pending()->where('expires_at', '>', now()));
    }

    /**
     * With Log dispatch decisions on, writes one line per search step to the dispatch log: the round, radius, ranking,
     * every candidate (driver ID, distance, score) and the drivers offered. Driver IDs only, no names or phones.
     */
    private function logDecision(Ride $ride, string $decision, Collection $candidates, ?Collection $chosen = null): void
    {
        if (! setting('dispatch.log_decisions')) {
            return;
        }
        $row = fn (array $c) => ['driver_id' => $c['driver']->id, 'distance_km' => $c['distance_km'], 'score' => $c['score']['score'] ?? null];

        Log::channel('dispatch')->info("{$ride->booking_number} {$decision}", [
            'round' => $ride->dispatch_round,
            'radius_km' => $this->radiusForRound($ride->dispatch_round),
            'mode' => setting('dispatch.mode'),
            'ranking' => setting('dispatch.ranking'),
            'candidates' => $candidates->map($row)->all(),
            'offered' => $chosen?->map(fn (array $c) => $c['driver']->id)->all() ?? [],
        ]);
    }

    /** Gives up the search: closes any open offers and moves the ride to "no driver found", which tells the rider. */
    private function markNoDriverFound(Ride $ride): void
    {
        $this->logDecision($ride, 'no_driver_found', collect());
        $this->closePendingOffers($ride);
        $ride->transitionTo(RideStatus::NoDriverFound, note: 'Dispatch exhausted');
    }
}
