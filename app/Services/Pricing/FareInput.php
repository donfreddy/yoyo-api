<?php

namespace App\Services\Pricing;

use App\Enums\ServiceType;
use App\Models\PromoCode;
use App\Models\VehicleType;
use App\Models\Zone;
use Carbon\CarbonInterface;

/**
 * Priced twice per ride: with estimated distance/duration at booking, then with actuals at completion
 * (reusing the booking-time surge multiplier so the rider is never surprised).
 */
final readonly class FareInput
{
    /**
     * What a fare depends on: vehicle type, product, distance, duration, pickup time, zones, waiting, tolls, product options, promo,
     * locked surge and the zone-to-zone fixed fare (looked up when quoting; at completion only the one locked at booking counts).
     */
    public function __construct(
        public VehicleType $vehicleType,
        public ServiceType $service,
        public float $distanceKm,
        public int $durationMin,
        public CarbonInterface $at,                // pickup time (scheduled time for scheduled rides)
        public ?Zone $pickupZone = null,
        public ?Zone $dropZone = null,
        public int $waitingMin = 0,
        public float $tolls = 0.0,
        public ?int $rentalHours = null,           // rental: chosen package
        public bool $roundTrip = false,            // outstation
        public int $outstationDays = 1,            // outstation: days booked (driver allowance)
        public ?PromoCode $promo = null,           // already validated by PromoService
        public ?float $lockedSurgeMultiplier = null, // final fare: reuse the booking-time multiplier
        public bool $lookupZoneFare = true,          // quotes look up a fixed zone fare; final fares don't
        public ?array $lockedZoneFare = null,        // final fare: {amount, apply_surge} from the booking
    ) {}
}
