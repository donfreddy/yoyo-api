<?php

namespace App\Http\Middleware;

use App\Services\Safety\DeviceIntegrityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Saves the signed-in user's device findings before the route runs, so restrict mode sees the latest. */
class RecordDeviceRisk
{
    /** Receives the service that parses and stores the device findings. */
    public function __construct(private readonly DeviceIntegrityService $integrity) {}

    /** Stores the X-Device-Risk findings for the Sanctum user when the header is sent; never refuses the request itself. */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->has(DeviceIntegrityService::HEADER) && $user = $request->user('sanctum')) {
            $this->integrity->record($user, $request);
        }

        return $next($request);
    }
}
