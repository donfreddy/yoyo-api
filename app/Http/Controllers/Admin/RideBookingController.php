<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminBookRideRequest;
use App\Models\City;
use App\Models\Ride;
use App\Models\VehicleType;
use App\Services\Admin\AdminBookingService;
use App\Support\PhoneCountries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Phone bookings: an admin books a ride for a rider, priced and dispatched exactly as an app booking. */
class RideBookingController extends Controller
{
    /** The booking form; ?from={ride uuid} fills it from an earlier ride ("Book again" after no driver was found). */
    public function create(Request $request): View
    {
        $from = $request->filled('from') ? Ride::with('rider')->firstWhere('uuid', $request->query('from')) : null;

        return view('admin.rides.create', [
            'from' => $from,
            'vehicleTypes' => VehicleType::where('is_active', true)->orderBy('sort_order')->pluck('name', 'id'),
            'center' => $from ? [$from->pickup_lat, $from->pickup_lng] : City::defaultCenter(),
            'defaultCountryCode' => PhoneCountries::callingCode(setting('localization.default_country')) ?? '+1',
        ]);
    }

    /** Books the ride (see AdminBookingService) and opens it; pricing or booking errors go back to the form. */
    public function store(AdminBookRideRequest $request, AdminBookingService $bookings): RedirectResponse
    {
        $ride = $bookings->book($request->user('admin'), $request->validated());

        return redirect()->route('admin.rides.show', $ride)->with('success', __('Ride :number booked.', ['number' => $ride->booking_number]));
    }
}
