<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Ride;
use App\Services\Dispatch\DispatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Manual dispatch: an admin sends a ride's offer to one chosen driver, who accepts or declines in the app as usual. */
class RideDispatchController extends Controller
{
    /** Offers the ride to the driver (releasing a scheduled ride first) and returns to the ride. */
    public function store(Request $request, Ride $ride, DispatchService $dispatch): RedirectResponse
    {
        $driverId = $request->validate(['driver_id' => ['required', 'integer', 'exists:drivers,id']])['driver_id'];
        $dispatch->offerManually($ride, Driver::findOrFail($driverId), $request->user('admin'));

        return back()->with('success', __('Offer sent. The driver has :seconds seconds to answer.', ['seconds' => (int) setting('dispatch.request_timeout_seconds')]));
    }
}
