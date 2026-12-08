<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\Realtime\FirebaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Firebase custom token so the apps can listen to their realtime nodes (read-only by rules). */
class RealtimeController extends ApiController
{
    /** A Firebase custom token, the database URL and the paths this user may listen to; 503 when Firebase is not set up, so the app polls. */
    public function token(Request $request, FirebaseService $firebase): JsonResponse
    {
        if (! $firebase->isConfigured()) {
            return $this->error(__('Live updates are not configured; use polling.'), 503, 'realtime_unavailable');
        }

        $user = $request->user();

        return $this->success([
            'token' => $firebase->customToken($user),
            'uid' => FirebaseService::uidFor($user),
            'database_url' => $firebase->databaseUrl(),
            'paths' => $user->isDriver()
                ? ['offers' => 'drivers/'.FirebaseService::uidFor($user).'/offers', 'ride' => 'rides/{uuid}']
                : ['ride' => 'rides/{uuid}'],
        ]);
    }
}
