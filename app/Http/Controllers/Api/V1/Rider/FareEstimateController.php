<?php

namespace App\Http\Controllers\Api\V1\Rider;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Rider\FareEstimateRequest;
use App\Services\Pricing\FareEstimator;
use Illuminate\Http\JsonResponse;

/**
 * Live fare estimate per vehicle type. Each option carries a quote_id the booking
 * endpoint accepts, so the price shown is the price charged (upfront pricing).
 */
class FareEstimateController extends ApiController
{
    /** One priced option per vehicle type offered at the pickup, each with a quote_id for booking; 422 when no type serves the trip there. */
    public function __invoke(FareEstimateRequest $request, FareEstimator $estimator): JsonResponse
    {
        return $this->success($estimator->estimate($request->user(), $request->validated()));
    }
}
