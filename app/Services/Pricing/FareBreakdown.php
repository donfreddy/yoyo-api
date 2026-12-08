<?php

namespace App\Services\Pricing;

/**
 * Fare result, stored verbatim in rides.fare_breakdown so past rides never change with tariffs.
 * toRiderArray() hides commission and driver earnings.
 */
final readonly class FareBreakdown
{
    /** Every fare line in the store currency (rounded per step by PricingService), the money split and the trip it was priced on. */
    public function __construct(
        public string $currency,
        public string $service,
        public int $farePlanId,
        public float $baseFare,
        public float $distanceFare,
        public float $timeFare,
        public float $packageFare,          // rental package price / outstation trip charge
        public float $driverAllowance,      // outstation only
        public float $nightCharge,          // outstation only
        public float $waitingCharge,
        public float $surgeMultiplier,
        public float $surgeAmount,
        public float $minimumFareAdjustment,
        public float $bookingFee,
        public float $airportFee,
        public float $subtotal,             // everything above
        public float $discount,
        public float $taxPercent,
        public float $tax,
        public float $tolls,
        public float $total,                // what the rider pays
        public float $commission,           // platform's cut of the trip fare
        public float $driverEarning,        // what the driver earns (before tips / incentives)
        public float $distanceKm,
        public int $durationMin,
        public ?string $promoCode = null,
        public ?string $surgeRule = null,
        public array $meta = [],            // e.g. rental package details
    ) {}

    /** Rebuild from a stored rides.fare_breakdown array. */
    public static function fromArray(array $data): self
    {
        return new self(
            currency: $data['currency'], service: $data['service'], farePlanId: $data['fare_plan_id'],
            baseFare: $data['base_fare'], distanceFare: $data['distance_fare'], timeFare: $data['time_fare'],
            packageFare: $data['package_fare'], driverAllowance: $data['driver_allowance'], nightCharge: $data['night_charge'],
            waitingCharge: $data['waiting_charge'], surgeMultiplier: $data['surge_multiplier'], surgeAmount: $data['surge_amount'],
            minimumFareAdjustment: $data['minimum_fare_adjustment'], bookingFee: $data['booking_fee'], airportFee: $data['airport_fee'],
            subtotal: $data['subtotal'], discount: $data['discount'], taxPercent: $data['tax_percent'], tax: $data['tax'],
            tolls: $data['tolls'], total: $data['total'], commission: $data['commission'], driverEarning: $data['driver_earning'],
            distanceKm: $data['distance_km'], durationMin: $data['duration_min'], promoCode: $data['promo_code'] ?? null,
            surgeRule: $data['surge_rule'] ?? null, meta: $data['meta'] ?? [],
        );
    }

    /** Every field in snake_case, as stored in rides.fare_breakdown and read back by fromArray(); includes commission and driver earning. */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'service' => $this->service,
            'fare_plan_id' => $this->farePlanId,
            'distance_km' => $this->distanceKm,
            'duration_min' => $this->durationMin,
            'base_fare' => $this->baseFare,
            'distance_fare' => $this->distanceFare,
            'time_fare' => $this->timeFare,
            'package_fare' => $this->packageFare,
            'driver_allowance' => $this->driverAllowance,
            'night_charge' => $this->nightCharge,
            'waiting_charge' => $this->waitingCharge,
            'surge_multiplier' => $this->surgeMultiplier,
            'surge_amount' => $this->surgeAmount,
            'surge_rule' => $this->surgeRule,
            'minimum_fare_adjustment' => $this->minimumFareAdjustment,
            'booking_fee' => $this->bookingFee,
            'airport_fee' => $this->airportFee,
            'subtotal' => $this->subtotal,
            'promo_code' => $this->promoCode,
            'discount' => $this->discount,
            'tax_percent' => $this->taxPercent,
            'tax' => $this->tax,
            'tolls' => $this->tolls,
            'total' => $this->total,
            'commission' => $this->commission,
            'driver_earning' => $this->driverEarning,
            'meta' => $this->meta,
        ];
    }

    /**
     * Receipt-style lines for the rider app (zero lines omitted, labels translated).
     * The app renders `items` in order and shows `total` at the bottom.
     */
    public function toRiderArray(): array
    {
        $lines = [
            'base_fare' => __('Base fare'),
            'package_fare' => match (true) {
                $this->service === 'rental' => __('Rental package'),
                isset($this->meta['zone_fare']) => __('Fixed fare'),
                default => __('Trip charge'),
            },
            'distance_fare' => __('Distance (:km km)', ['km' => $this->distanceKm]),
            'time_fare' => __('Time (:min min)', ['min' => $this->durationMin]),
            'driver_allowance' => __('Driver allowance'),
            'night_charge' => __('Night charge'),
            'waiting_charge' => __('Waiting time'),
            'surge_amount' => __('High demand (:x×)', ['x' => $this->surgeMultiplier]),
            'minimum_fare_adjustment' => __('Minimum fare adjustment'),
            'booking_fee' => __('Booking fee'),
            'airport_fee' => __('Airport fee'),
            'discount' => $this->promoCode ? __('Promo :code', ['code' => $this->promoCode]) : __('Discount'),
            'tax' => __('Tax (:p%)', ['p' => $this->taxPercent]),
            'tolls' => __('Tolls'),
        ];

        $values = $this->toArray();
        $items = [];
        foreach ($lines as $key => $label) {
            if (abs($values[$key]) >= 0.005) {
                $items[] = ['key' => $key, 'label' => $label, 'amount' => $key === 'discount' ? -$values[$key] : $values[$key]];
            }
        }

        return [
            'currency' => $this->currency,
            'items' => $items,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'total' => $this->total,
            'surge_multiplier' => $this->surgeMultiplier,
            'distance_km' => $this->distanceKm,
            'duration_min' => $this->durationMin,
            'meta' => $this->meta,
        ];
    }
}
