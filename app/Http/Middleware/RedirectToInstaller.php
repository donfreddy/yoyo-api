<?php

namespace App\Http\Middleware;

use App\Services\Install\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until RideX is installed, the admin panel leads to the installer and the API answers 503. */
class RedirectToInstaller
{
    /** Receives the installer, which knows whether installation is still pending. */
    public function __construct(private readonly Installer $installer) {}

    /** Before installation, API calls get 503 `not_installed` and web pages redirect to the installer; install routes always pass. */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->installer->pending() || $request->routeIs('install.*')) {
            return $next($request);
        }

        return $request->is('api/*')
            ? response()->json(['success' => false, 'message' => __('The platform is not installed yet.'), 'error_code' => 'not_installed'], Response::HTTP_SERVICE_UNAVAILABLE)
            : redirect()->route('install.show');
    }
}
