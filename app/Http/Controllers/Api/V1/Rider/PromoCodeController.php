<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\PromoCodeResource;
use App\Models\PromoCode;
use App\Models\Zone;
use App\Services\Promo\PromoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Offers the rider can use (optionally at a pickup point) and code checks before booking. */
class PromoCodeController extends ApiController
{
    /** PromoService checks each code against the rider's usage, first-ride and area rules. */
    public function __construct(private readonly PromoService $promos) {}

    /** Valid codes this rider can still use, newest first; codes limited to areas only show when ?lat&lng is inside one of them. */
    public function index(Request $request): JsonResponse
    {
        $zone = $this->zoneFrom($request);

        $available = PromoCode::valid()->latest()->get()
            ->filter(fn (PromoCode $promo) => $this->promos->ineligibility($promo, $request->user(), $zone) === null)
            ->values();

        return $this->success(PromoCodeResource::collection($available));
    }

    /** Checks a code for this rider and the pickup at ?lat&lng; 422 with the reason when it is invalid, expired, used up or not usable. */
    public function validateCode(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:30']])['code'];

        return $this->success(new PromoCodeResource($this->promos->validateFor($code, $request->user(), $this->zoneFrom($request))));
    }

    /** The zone at the optional ?lat&lng, or null when no point is sent or it lies outside every zone. */
    private function zoneFrom(Request $request): ?Zone
    {
        $point = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);

        return isset($point['lat']) ? Zone::findByPoint((float) $point['lat'], (float) $point['lng']) : null;
    }
}
