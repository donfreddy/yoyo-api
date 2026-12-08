<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\Referral\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Refer & Earn for riders (invite riders) and drivers (invite drivers). */
class ReferralController extends ApiController
{
    /** The user's invite code, the reward amounts, the total earned and everyone they invited with each reward's status. */
    public function index(Request $request, ReferralService $referrals): JsonResponse
    {
        return $this->success($referrals->summary($request->user()));
    }
}
