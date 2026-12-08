<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\RateRideRequest;
use App\Http\Resources\RatingResource;
use App\Models\Ride;
use App\Services\Rating\RatingService;
use Illuminate\Http\JsonResponse;

/** Two-way rating after a completed ride: rider → driver (rider app) and driver → rider (driver app). */
class RatingController extends ApiController
{
    /** Rates the other person on a completed ride the user was on (404 otherwise) and updates their average; one rating each per ride. */
    public function store(RateRideRequest $request, Ride $ride, RatingService $ratings): JsonResponse
    {
        abort_unless($ride->involves($request->user()), 404);

        $rating = $ratings->rate($ride, $request->user(), (int) $request->validated('rating'), $request->validated('review'), $request->validated('tags') ?? []);

        return $this->created(new RatingResource($rating), __('Thanks for your feedback!'));
    }
}
