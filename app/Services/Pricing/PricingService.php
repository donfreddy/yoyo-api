<?php

namespace App\Services\Pricing;

use App\Enums\ServiceType;
use App\Exceptions\ApiException;
use App\Models\FarePlan;
use App\Models\ZoneFare;

/**
 * Prices every product; the step order below is identical for estimates and final fares. Each amount is
 * rounded per step so items add up exactly to the total. Promo discounts are platform-funded.
 */
class PricingService
{
    /** Takes the surge service that supplies the multiplier for city rides. */
    public function __construct(private readonly SurgeService $surge) {}

    /** Resolve the fare plan for the pickup zone (zone-specific first, then default) and price the trip. */
    public function calculate(FareInput $input): FareBreakdown
    {
        $plan = FarePlan::resolve($input->vehicleType->id, $input->pickupZone?->id, $input->service);

        if (! $plan) {
            throw new ApiException(
                __(':type is not available for this service here.', ['type' => $input->vehicleType->name]),
                422,
                'no_fare_plan'
            );
        }

        return $this->calculateWithPlan($plan, $input);
    }

    /**
     * Prices the trip on this plan: trip charge (or a fixed zone-to-zone fare), surge (city rides only), waiting, minimum fare, booking
     * and airport fees, discount, tax, tolls.
     * Commission comes from the trip fare only and the driver keeps the rest plus tolls; throws ApiException (422) for an unknown rental package.
     */
    public function calculateWithPlan(FarePlan $plan, FareInput $input): FareBreakdown
    {
        $r = fn (float $amount) => $this->round($amount);
        $meta = [];

        $base = $distanceFare = $timeFare = $packageFare = $allowance = $night = 0.0;

        // 1. Trip charge -------------------------------------------------
        switch ($input->service) {
            case ServiceType::Ride:
                if ($zoneFare = $this->zoneFare($input)) {
                    // A fixed price between two zones replaces the distance and time charge.
                    $packageFare = $r($zoneFare['amount']);
                    $meta['zone_fare'] = $zoneFare;
                    break;
                }
                $base = $r($plan->base_fare);
                $distanceFare = $r(max(0, $input->distanceKm - $plan->base_distance_km) * $plan->per_km);
                $timeFare = $r($input->durationMin * $plan->per_minute);
                break;

            case ServiceType::Rental:
                $package = $this->rentalPackage($plan, $input->rentalHours);
                $packageFare = $r($package['price']);
                $extraKm = max(0, $input->distanceKm - $package['km']);
                $extraMin = max(0, $input->durationMin - $package['hours'] * 60);
                $distanceFare = $r($extraKm * ($package['extra_km'] ?? $plan->per_km));
                $timeFare = $r($extraMin * ($package['extra_minute'] ?? $plan->per_minute));
                $meta['rental_package'] = $package;
                break;

            case ServiceType::Outstation:
                $settings = $plan->outstation_settings ?? [];
                $days = max(1, $input->outstationDays);
                $base = $r($plan->base_fare);
                if ($input->roundTrip) {
                    // Round trips bill both ways, with a per-day minimum distance.
                    $billableKm = max($input->distanceKm * 2, ($settings['min_km_per_day'] ?? 0) * $days);
                    $rate = $settings['per_km_round_trip'] ?? $plan->per_km;
                } else {
                    $billableKm = $input->distanceKm;
                    $rate = $settings['per_km_one_way'] ?? $plan->per_km;
                }
                $packageFare = $r($billableKm * $rate);
                $allowance = $r(($settings['driver_allowance_per_day'] ?? 0) * $days);
                $night = $this->isNight($input) ? $r($settings['night_charge'] ?? 0) : 0.0;
                $meta += ['billable_km' => round($billableKm, 2), 'days' => $days, 'round_trip' => $input->roundTrip];
                break;
        }

        $tripCharge = $r($base + $distanceFare + $timeFare + $packageFare + $allowance + $night);

        // 2. Surge (city rides only; rentals/outstation are pre-booked, so never surged) ---
        $multiplier = 1.0;
        $surgeRule = null;
        if ($input->service === ServiceType::Ride && ($meta['zone_fare']['apply_surge'] ?? true)) {
            if ($input->lockedSurgeMultiplier !== null) {
                $multiplier = max(1.0, $input->lockedSurgeMultiplier);
            } else {
                $surge = $this->surge->multiplierFor($input->pickupZone, $input->vehicleType->id, $input->at);
                $multiplier = $surge->multiplier;
                $surgeRule = $surge->ruleName;
            }
        }
        $surgeAmount = $r($tripCharge * ($multiplier - 1));

        // 3. Waiting (not surged) ----------------------------------------
        $waiting = $r(max(0, $input->waitingMin - $plan->free_waiting_minutes) * $plan->waiting_charge_per_minute);

        // 4. Minimum fare ------------------------------------------------
        $fare = $r($tripCharge + $surgeAmount + $waiting);
        $minimumAdjustment = ! isset($meta['zone_fare']) && $fare < $plan->minimum_fare ? $r($plan->minimum_fare - $fare) : 0.0;
        $fare = $r($fare + $minimumAdjustment);

        // 5. Fees -> subtotal (airport fee if pickup or drop is an airport zone) ---
        $bookingFee = $r($plan->booking_fee);
        $airportFee = $r($this->airportFee($input));
        $subtotal = $r($fare + $bookingFee + $airportFee);

        // 6. Discount ----------------------------------------------------
        $discount = $input->promo ? $r(min($input->promo->discountFor($subtotal), $subtotal)) : 0.0;

        // 7. Tax ---------------------------------------------------------
        $tax = $r(($subtotal - $discount) * $plan->tax_percent / 100);

        // 8. Tolls -> total (passed through: not taxed, not commissioned) ---
        $tolls = $r(max(0, $input->tolls));
        $total = $r($subtotal - $discount + $tax + $tolls);

        // Money split: commission only on the trip fare (steps 1-4); driver keeps tolls.
        // Discounts reduce the platform's take, never the driver's earning.
        $commission = $r($plan->commissionFor($fare));
        $driverEarning = $r($fare - $commission + $tolls);

        return new FareBreakdown(
            currency: (string) setting('currency.code'),
            service: $input->service->value,
            farePlanId: $plan->id,
            baseFare: $base,
            distanceFare: $distanceFare,
            timeFare: $timeFare,
            packageFare: $packageFare,
            driverAllowance: $allowance,
            nightCharge: $night,
            waitingCharge: $waiting,
            surgeMultiplier: $multiplier,
            surgeAmount: $surgeAmount,
            minimumFareAdjustment: $minimumAdjustment,
            bookingFee: $bookingFee,
            airportFee: $airportFee,
            subtotal: $subtotal,
            discount: $discount,
            taxPercent: (float) $plan->tax_percent,
            tax: $tax,
            tolls: $tolls,
            total: $total,
            commission: $commission,
            driverEarning: $driverEarning,
            distanceKm: round($input->distanceKm, 2),
            durationMin: $input->durationMin,
            promoCode: $input->promo?->code,
            surgeRule: $surgeRule,
            meta: $meta,
        );
    }

    /**
     * The fixed zone-to-zone fare for this trip: the one locked at booking, else (when quoting) the matching active one; null for none.
     *
     * @return array{id: ?int, amount: float, apply_surge: bool}|null
     */
    private function zoneFare(FareInput $input): ?array
    {
        if ($input->lockedZoneFare !== null) {
            return $input->lockedZoneFare;
        }
        $fare = $input->lookupZoneFare ? ZoneFare::for($input->pickupZone, $input->dropZone, $input->vehicleType->id) : null;

        return $fare ? ['id' => $fare->id, 'amount' => (float) $fare->amount, 'apply_surge' => $fare->apply_surge] : null;
    }

    /** Rental package for the requested hours (exact match). */
    private function rentalPackage(FarePlan $plan, ?int $hours): array
    {
        $packages = collect($plan->rental_packages ?? []);
        $package = $packages->firstWhere('hours', $hours);

        if (! $package) {
            throw new ApiException(
                __('Choose one of the available rental packages: :hours hours.', ['hours' => $packages->pluck('hours')->implode(', ') ?: '—']),
                422,
                'invalid_rental_package'
            );
        }

        return $package;
    }

    /** Highest airport fee of the pickup / drop zone (zone settings: {"airport_fee": 5}). */
    private function airportFee(FareInput $input): float
    {
        return (float) collect([$input->pickupZone, $input->dropZone])
            ->filter(fn ($zone) => $zone?->is_airport)
            ->map(fn ($zone) => (float) data_get($zone->settings, 'airport_fee', 0))
            ->max();
    }

    /** Outstation trips starting 22:00–05:59 local time pay the night charge. */
    private function isNight(FareInput $input): bool
    {
        $hour = (int) $input->at->copy()
            ->setTimezone($input->pickupZone?->city?->effective_timezone ?? config('app.timezone'))
            ->format('G');

        return $hour >= 22 || $hour < 6;
    }

    /** Rounds to the currency's decimal places (the currency.decimals setting). */
    private function round(float $amount): float
    {
        return round($amount, (int) setting('currency.decimals'));
    }
}
