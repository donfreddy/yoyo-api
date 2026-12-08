<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards driver routes that require completed KYC (going online, accepting
 * rides, earnings...). Onboarding routes (documents, vehicles) stay open.
 */
class EnsureDriverApproved
{
    /** Refuses with 403 `driver_not_approved` and the current approval status unless the user is an approved driver. */
    public function handle(Request $request, Closure $next): Response
    {
        $driver = $request->user()?->driver;

        if (! $driver || ! $driver->isApproved()) {
            return response()->json([
                'success' => false,
                'message' => __('Your driver account is awaiting approval.'),
                'error_code' => 'driver_not_approved',
                'data' => ['approval_status' => $driver?->approval_status?->value ?? 'pending'],
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
