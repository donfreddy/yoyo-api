<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route group to one app (`user.type:rider|driver`) and blocks suspended/banned
 * accounts on every request, so admin suspensions apply immediately even with a valid token.
 */
class EnsureUserType
{
    /** Refuses with 403 when the user's type is not $type, or when the account is not active (error code `account_<status>`). */
    public function handle(Request $request, Closure $next, string $type): Response
    {
        $user = $request->user();

        if (! $user || $user->user_type->value !== $type) {
            return response()->json([
                'success' => false,
                'message' => __('This account cannot access the :type app.', ['type' => $type]),
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->status !== UserStatus::Active) {
            return response()->json([
                'success' => false,
                'message' => __('Your account is :status. Please contact support.', ['status' => $user->status->label()]),
                'error_code' => 'account_'.$user->status->value,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
