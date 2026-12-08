<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectRequest;
use App\Models\Vehicle;
use App\Services\Driver\DriverReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VehicleReviewController extends Controller
{
    /** The review service checks the vehicle's documents, logs each decision and notifies the driver. */
    public function __construct(private readonly DriverReviewService $review) {}

    /** Approves the vehicle and notifies the driver; refuses while a required vehicle document is not approved or has expired. */
    public function approve(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->review->reviewVehicle($vehicle, true, null, $request->user());

        return back()->with('success', __('Vehicle :plate approved.', ['plate' => $vehicle->plate_number]));
    }

    /** Rejects the vehicle with a reason the driver sees, and notifies them. */
    public function reject(RejectRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $this->review->reviewVehicle($vehicle, false, $request->validated('reason'), $request->user());

        return back()->with('success', __('Vehicle :plate rejected.', ['plate' => $vehicle->plate_number]));
    }
}
