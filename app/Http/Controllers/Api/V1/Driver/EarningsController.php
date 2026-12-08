<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\RideStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\EarningTripResource;
use App\Services\Driver\EarningsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EarningsController extends ApiController
{
    /** ?period=today|week|month (default today). */
    public function summary(Request $request, EarningsService $earnings): JsonResponse
    {
        $period = $request->validate(['period' => ['nullable', Rule::in(EarningsService::PERIODS)]])['period'] ?? 'today';

        return $this->success($earnings->summary($this->currentDriver(), $period));
    }

    /** The driver's completed trips, latest first and paginated, with the fare, commission, earning and tip of each. */
    public function trips(): JsonResponse
    {
        $rides = $this->currentDriver()->rides()
            ->where('status', RideStatus::Completed)
            ->latest('completed_at')
            ->latest('id')
            ->paginate((int) setting('ride.history_per_page'));

        return $this->success(EarningTripResource::collection($rides));
    }
}
