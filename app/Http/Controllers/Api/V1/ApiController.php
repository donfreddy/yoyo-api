<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Driver;
use App\Models\Ride;
use Illuminate\Database\Eloquent\Model;

abstract class ApiController extends Controller
{
    use ApiResponse;

    /** Driver profile of the authenticated driver-app user. */
    protected function currentDriver(): Driver
    {
        return request()->user()->driver
            ?? throw new ApiException(__('Driver profile not found.'), 404, 'driver_profile_missing');
    }

    /** 404 (not 403) so other users' record ids cannot be probed. */
    protected function abortUnlessOwner(Model $model, string $column, ?int $ownerId): void
    {
        abort_unless($ownerId !== null && $model->getAttribute($column) === $ownerId, 404);
    }

    /** 404 unless the record's driver_id is the signed-in driver's own profile. */
    protected function abortUnlessOwnedByCurrentDriver(Model $model): void
    {
        $this->abortUnlessOwner($model, 'driver_id', $this->currentDriver()->id);
    }

    /** Optional `ride_uuid` input: it must be one of the current user's rides (404 otherwise). */
    protected function involvedRide(?string $uuid): ?Ride
    {
        if ($uuid === null) {
            return null;
        }

        $ride = Ride::where('uuid', $uuid)->first();
        abort_unless($ride?->involves(request()->user()), 404);

        return $ride;
    }
}
