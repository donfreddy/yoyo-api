<?php

namespace App\Services\Promo;

use App\Enums\RideStatus;
use App\Exceptions\ApiException;
use App\Models\PromoCode;
use App\Models\User;
use App\Models\Zone;

/**
 * Eligibility checks; the first failure wins with a specific error_code. The min_fare rule is applied
 * by PromoCode::discountFor() during pricing, so eligibility is checked once for all vehicle types.
 */
class PromoService
{
    /** The promo for a code (any case, spaces trimmed); throws a 422 when it is unknown, inactive, not started, expired or used up. */
    public function find(string $code): PromoCode
    {
        $promo = PromoCode::where('code', strtoupper(trim($code)))->first();

        [$message, $errorCode] = match ($promo?->state()) {
            null, 'inactive' => [__('This promo code is not valid.'), 'promo_invalid'],
            'scheduled', 'expired' => [__('This promo code has expired.'), 'promo_expired'],
            'used_up' => [__('This promo code has reached its usage limit.'), 'promo_exhausted'],
            default => [null, null],
        };
        if ($errorCode) {
            throw new ApiException($message, 422, $errorCode);
        }

        return $promo;
    }

    /** Validate for a rider and a pickup zone. Vehicle restriction is checked per type with appliesToVehicleType(). */
    public function validateFor(string $code, User $rider, ?Zone $zone): PromoCode
    {
        $promo = $this->find($code);

        if ($error = $this->ineligibility($promo, $rider, $zone)) {
            throw $error;
        }

        return $promo;
    }

    /** Why this rider cannot use the promo here, or null when they can. */
    public function ineligibility(PromoCode $promo, User $rider, ?Zone $zone): ?ApiException
    {
        $used = $promo->usages()->where('user_id', $rider->id)->count();
        if ($used >= $promo->usage_limit_per_user) {
            return new ApiException(__('You have already used this promo code.'), 422, 'promo_already_used');
        }

        if ($promo->first_ride_only && $rider->rides()->where('status', RideStatus::Completed)->exists()) {
            return new ApiException(__('This promo code is only valid on your first ride.'), 422, 'promo_first_ride_only');
        }

        if (! empty($promo->zone_ids) && ! in_array($zone?->id, $promo->zone_ids)) {
            return new ApiException(__('This promo code is not valid in this area.'), 422, 'promo_not_applicable');
        }

        return null;
    }

    /** Whether the promo covers this vehicle type; a promo with no vehicle types listed covers them all. */
    public function appliesToVehicleType(PromoCode $promo, int $vehicleTypeId): bool
    {
        return empty($promo->vehicle_type_ids) || in_array($vehicleTypeId, $promo->vehicle_type_ids);
    }
}
