<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deactivating an admin (or deleting their role) ends their session on the
 * very next request, not just at the next login.
 */
class EnsureAdminIsActive
{
    /** Logs out an admin who is deactivated or has no role, ends the session and sends them to the login page with an error. */
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('admin')->user();

        if ($admin && (! $admin->is_active || ! $admin->role)) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->withErrors(['email' => __('Your admin account is disabled.')]);
        }

        return $next($request);
    }
}
