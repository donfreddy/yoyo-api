<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\IncentiveProgressResource;
use App\Services\Incentive\IncentiveService;
use Illuminate\Http\JsonResponse;

/** Running targets with live progress; reading also pays any target reached since the last check. */
class IncentiveController extends ApiController
{
    /** Running targets for the driver's city and vehicle type with live progress; a target reached is paid into the wallet once. */
    public function index(IncentiveService $incentives): JsonResponse
    {
        return $this->success(IncentiveProgressResource::collection($incentives->evaluate($this->currentDriver())));
    }
}
