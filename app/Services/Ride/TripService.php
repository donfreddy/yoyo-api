<?php

namespace App\Services\Ride;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RideStatus;
use App\Enums\ServiceType;
use App\Exceptions\ApiException;
use App\Jobs\ChargeSavedCard;
use App\Models\Driver;
use App\Models\FarePlan;
use App\Models\Ride;
use App\Models\RideStop;
use App\Models\Zone;
use App\Services\Dispatch\DispatchService;
use App\Services\Driver\DestinationService;
use App\Services\Incentive\IncentiveService;
use App\Services\Maps\GeoPoint;
use App\Services\Pricing\FareBreakdown;
use App\Services\Pricing\FareEstimator;
use App\Services\Pricing\FareInput;
use App\Services\Pricing\PricingService;
use App\Services\Referral\ReferralService;
use App\Services\Tracking\LocationService;
use App\Services\Wallet\RideSettlementService;
use Closure;
use Illuminate\Support\Facades\DB;

/** Driver-side trip flow: arrived → OTP start → stops → complete (final fare) → cash collected. */
class TripService
{
    private const SECONDS_PER_MINUTE = 60;

    /** Pricing, dispatch, cancellation, GPS trail and settlement services, plus the referral, incentive and destination follow-ups. */
    public function __construct(
        private readonly PricingService $pricing,
        private readonly DispatchService $dispatch,
        private readonly RideService $rides,
        private readonly LocationService $locations,
        private readonly RideSettlementService $settlement,
        private readonly ReferralService $referrals,
        private readonly IncentiveService $incentives,
        private readonly DestinationService $destinations,
        private readonly NoShowService $noShows,
    ) {}

    /** Marks the driver at the pickup; 409 unless the ride is accepted, 422 when a fresh GPS fix is beyond the arrival radius. */
    public function arrived(Ride $ride, Driver $driver): Ride
    {
        return $this->whileLocked($ride, function (Ride $ride) use ($driver) {
            $this->assertStatus($ride, RideStatus::Accepted);

            // Only enforced with a fresh GPS fix, so a stale location never blocks a driver who is really there.
            $distanceM = $this->distanceToPickupMeters($ride, $driver);
            if ($distanceM !== null && $distanceM > (int) setting('ride.arrival_radius_meters')) {
                throw new ApiException(__('You are :m m from the pickup point.', ['m' => $distanceM]), 422, 'too_far_from_pickup');
            }

            $ride->transitionTo(RideStatus::Arrived, $driver->user, lat: $driver->current_lat, lng: $driver->current_lng);
        });
    }

    /** Starts the trip and records the waiting time; 409 unless the driver has arrived, 422 for a wrong ride PIN (when PINs are on). */
    public function start(Ride $ride, Driver $driver, ?string $otp): Ride
    {
        return $this->whileLocked($ride, function (Ride $ride) use ($driver, $otp) {
            $this->assertStatus($ride, RideStatus::Arrived);

            if (setting('ride.otp_enabled') && ! hash_equals((string) $ride->otp, (string) $otp)) {
                throw new ApiException(__('The ride PIN is incorrect.'), 422, 'invalid_otp');
            }

            $ride->waiting_minutes = $this->waitingMinutes((int) $ride->arrived_at->diffInSeconds(now()));
            $ride->transitionTo(RideStatus::Started, $driver->user, lat: $driver->current_lat, lng: $driver->current_lng);
        });
    }

    /** Records when the driver first reached this stop; 409 unless the trip has started, 404 for another ride's stop. */
    public function stopArrived(Ride $ride, RideStop $stop): RideStop
    {
        $this->assertStatus($ride, RideStatus::Started);
        abort_unless($stop->ride_id === $ride->id, 404);

        $stop->arrived_at ??= now();
        $stop->save();

        return $stop;
    }

    /** @param  float  $reportedKm  Driver-app distance; used only when the server GPS trail is too sparse. */
    public function complete(Ride $ride, Driver $driver, float $reportedKm, float $tolls = 0.0): Ride
    {
        $ride = DB::transaction(function () use ($ride, $driver, $reportedKm, $tolls) {
            $ride = Ride::whereKey($ride->id)->lockForUpdate()->first();
            $driver = Driver::whereKey($driver->id)->lockForUpdate()->first();
            $this->assertStatus($ride, RideStatus::Started);

            $actualMin = (int) max(1, ceil($ride->started_at->diffInSeconds(now()) / 60));
            $trailKm = $this->locations->trailDistanceKm($ride);
            $measuredKm = $trailKm ?? $reportedKm;
            $fare = $this->finalFare($ride, $measuredKm, $actualMin, $tolls);

            $ride->forceFill([
                'actual_distance_km' => $this->cappedDistance($ride, $measuredKm),
                'actual_duration_min' => $actualMin,
                'fare_breakdown' => $fare->toArray(),
                'total_fare' => $fare->total,
                'discount_amount' => $fare->discount,
                'tax_amount' => $fare->tax,
                'toll_amount' => $fare->tolls,
                'commission_amount' => $fare->commission,
                'driver_earning' => $fare->driverEarning,
            ]);
            $ride->transitionTo(RideStatus::Completed, $driver->user,
                $trailKm !== null ? "Distance from GPS trail: {$trailKm} km" : "Distance reported by driver app: {$reportedKm} km",
                $driver->current_lat, $driver->current_lng);

            if ($ride->promoCode && $fare->discount > 0) {
                $ride->promoCode->usages()->create(['user_id' => $ride->rider_id, 'ride_id' => $ride->id, 'discount_amount' => $fare->discount]);
                $ride->promoCode->increment('used_count');
            }

            $driver->forceFill([
                'is_on_trip' => false,
                'last_trip_ended_at' => now(),
                'total_trips' => $driver->total_trips + 1,
                'total_earnings' => (float) $driver->total_earnings + $fare->driverEarning,
            ])->save();

            $this->settlement->settleCompleted($ride);

            return $ride;
        });

        // Rewards read the committed ride, so they run after the fare is final.
        $this->referrals->rewardFirstRide($ride->rider);
        $this->referrals->rewardFirstRide($driver->user);
        $this->incentives->evaluate($driver);
        $this->destinations->endIfReached($driver, $ride);

        if ($ride->payment_method === PaymentMethod::Card) {
            ChargeSavedCard::dispatch($ride);
        }

        return $ride;
    }

    /**
     * Upfront price is kept while the reported distance is within tolerance of the estimate
     * (waiting and tolls are always added); otherwise actual distance/time are billed.
     */
    public function finalFare(Ride $ride, float $reportedKm, int $actualMin, float $tolls): FareBreakdown
    {
        $service = FareEstimator::serviceFor($ride->ride_type);
        $distance = $this->cappedDistance($ride, $reportedKm);
        $estimate = (float) $ride->estimated_distance_km;
        $tolerance = $estimate * (float) setting('pricing.upfront_tolerance_percent') / 100;
        $keepUpfront = $service !== ServiceType::Rental && abs($distance - $estimate) <= $tolerance;

        $plan = $ride->farePlan()
            ?? FarePlan::resolve($ride->vehicle_type_id, $ride->zone_id, $service)
            ?? throw new ApiException(__('No fare plan found for this ride.'), 500, 'no_fare_plan');

        return $this->pricing->calculateWithPlan($plan, new FareInput(
            vehicleType: $ride->vehicleType,
            service: $service,
            distanceKm: $keepUpfront ? $estimate : $distance,
            durationMin: $keepUpfront ? (int) $ride->estimated_duration_min : $actualMin,
            at: $ride->started_at ?? now(),
            pickupZone: $ride->zone,
            dropZone: $ride->drop_lat !== null ? Zone::findByPoint($ride->drop_lat, $ride->drop_lng) : null,
            waitingMin: (int) $ride->waiting_minutes,
            tolls: min(max(0, $tolls), (float) setting('ride.max_tolls')),
            rentalHours: $ride->rental_hours,
            roundTrip: $ride->is_round_trip,
            outstationDays: (int) ($ride->fare_breakdown['meta']['days'] ?? 1),
            promo: $ride->promoCode,
            lockedSurgeMultiplier: (float) $ride->surge_multiplier,
            lookupZoneFare: false,
            lockedZoneFare: $ride->fare_breakdown['meta']['zone_fare'] ?? null,
        ));
    }

    /**
     * Driver cancels before the trip starts. A rider no-show (after the waiting time, see NoShowService) cancels the
     * ride with the no-show fee; any other reason re-dispatches the ride to another driver.
     */
    public function cancelByDriver(Ride $ride, Driver $driver, string $reason, bool $riderNoShow): Ride
    {
        if (! in_array($ride->status, [RideStatus::Accepted, RideStatus::Arrived], true)) {
            throw new ApiException(__('This trip can no longer be cancelled.'), 409, 'not_cancellable');
        }

        if ($riderNoShow) {
            return $this->noShows->reportRider($ride, $driver, $reason);
        }

        $this->dispatch->redispatch($ride, $driver, $reason);

        return $ride->refresh();
    }

    /** Driver confirms the cash was received (the platform's share was charged to their wallet at completion). */
    public function collectCash(Ride $ride): Ride
    {
        $this->assertStatus($ride, RideStatus::Completed);

        if ($ride->payment_method !== PaymentMethod::Cash || $ride->payment_status->isSettled()) {
            throw new ApiException(__('This trip has no cash to collect.'), 409, 'nothing_to_collect');
        }

        DB::transaction(function () use ($ride) {
            $ride->payments()->create([
                'user_id' => $ride->rider_id,
                'purpose' => PaymentPurpose::Ride,
                'method' => PaymentMethod::Cash,
                'amount' => $ride->total_fare,
                'currency' => $ride->currency,
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
            ]);
            $ride->update(['payment_status' => PaymentStatus::Paid]);
        });

        return $ride;
    }

    /** Waited seconds as billed minutes, rounded as set in Admin → Settings → Rides (down, up or nearest). */
    private function waitingMinutes(int $seconds): int
    {
        $minutes = max(0, $seconds) / self::SECONDS_PER_MINUTE;

        return (int) match (setting('ride.waiting_rounding')) {
            'up' => ceil($minutes),
            'nearest' => round($minutes),
            default => floor($minutes),
        };
    }

    /** Caps inflated reports at estimate × factor + tolerance (rentals: package km as the baseline). */
    private function cappedDistance(Ride $ride, float $reportedKm): float
    {
        $baseline = max((float) $ride->estimated_distance_km, (float) ($ride->rental_package['km'] ?? 0));
        $cap = $baseline * (float) setting('pricing.max_reported_distance_factor') + (float) setting('pricing.reported_distance_tolerance_km');

        return round(min(max(0, $reportedKm), $cap), 2);
    }

    /** Metres from the driver to the pickup, or null when their GPS fix is missing or stale. */
    private function distanceToPickupMeters(Ride $ride, Driver $driver): ?int
    {
        $fresh = $driver->current_lat !== null
            && $driver->location_updated_at?->gte(now()->subSeconds((int) setting('dispatch.location_stale_seconds')));

        return $fresh
            ? (int) round((new GeoPoint($driver->current_lat, $driver->current_lng))->distanceTo(new GeoPoint($ride->pickup_lat, $ride->pickup_lng)) * 1000)
            : null;
    }

    /** Runs $change on the ride locked and re-read, so a double tap or a parallel cancel can't apply twice; syncs the caller's model. */
    private function whileLocked(Ride $ride, Closure $change): Ride
    {
        return DB::transaction(function () use ($ride, $change) {
            $locked = Ride::whereKey($ride->id)->lockForUpdate()->first();
            $change($locked);
            $ride->setRawAttributes($locked->getAttributes(), true);

            return $ride;
        });
    }

    /** Throws a 409 naming the ride's current status unless it is the expected one. */
    private function assertStatus(Ride $ride, RideStatus $expected): void
    {
        if ($ride->status !== $expected) {
            throw new ApiException(__('This action is not possible while the ride is :status.', ['status' => __($ride->status->label())]), 409, 'invalid_ride_status');
        }
    }
}
