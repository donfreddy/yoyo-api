<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RideStatus;
use App\Enums\RideType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectRequest;
use App\Models\ActivityLog;
use App\Models\Ride;
use App\Models\VehicleType;
use App\Services\Dispatch\DispatchService;
use App\Services\Pricing\FareBreakdown;
use App\Services\Ride\RideService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RideController extends Controller
{
    /** Manual dispatch looks this many times beyond the automatic search radius, and lists at most this many drivers. */
    private const MANUAL_RADIUS_FACTOR = 2;

    private const MANUAL_CANDIDATES = 10;

    /**
     * Rides newest first, filtered by status, type, vehicle type or day, and searched by booking number or rider or driver name or phone.
     * The header counts the rides in progress right now.
     */
    public function index(Request $request): View
    {
        $rides = Ride::with(['rider:id,name,country_code,phone', 'driver.user:id,name', 'vehicleType:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('ride_type', $request->string('type')))
            ->when($request->filled('vehicle_type'), fn ($q) => $q->where('vehicle_type_id', $request->integer('vehicle_type')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('created_at', $request->date('date')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.trim($request->string('search')).'%';
                $query->where(fn ($q) => $q->where('booking_number', 'like', $term)
                    ->orWhereHas('rider', fn ($r) => $r->where('name', 'like', $term)->orWhere('phone', 'like', $term))
                    ->orWhereHas('driver.user', fn ($d) => $d->where('name', 'like', $term)->orWhere('phone', 'like', $term)));
            })
            ->latest()
            ->paginate(config('ridex.admin.per_page'))
            ->withQueryString();

        return view('admin.rides.index', [
            'rides' => $rides,
            'statuses' => RideStatus::options(),
            'types' => RideType::options(),
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id'),
            'activeCount' => Ride::active()->count(),
        ]);
    }

    /**
     * Everything about one ride: rider, driver and vehicle, stops, fare breakdown, payments and status history.
     * Also the drivers it was offered to, the chat, ratings, SOS alerts, support tickets, lost items and no-shows, and while it
     * waits for a driver, the nearby drivers an admin can send it to.
     */
    public function show(Ride $ride, DispatchService $dispatch): View
    {
        $ride->load(['rider', 'driver.user', 'vehicle', 'vehicleType', 'zone.city', 'stops', 'promoCode', 'payments',
            'statusLogs.actor', 'requests' => fn ($q) => $q->with('driver.user:id,name')->orderBy('id'),
            'ratings', 'chatMessages' => fn ($q) => $q->orderBy('id'), 'sosAlerts', 'supportTickets', 'lostItems', 'noShowReports', 'bookedByAdmin:id,name']);
        $dispatchable = in_array($ride->status, [RideStatus::Searching, RideStatus::Scheduled], true) && Gate::allows('rides.dispatch');
        $manualRadiusKm = (float) setting('dispatch.max_search_radius_km') * self::MANUAL_RADIUS_FACTOR;

        return view('admin.rides.show', [
            'ride' => $ride,
            'dispatchable' => $dispatchable,
            'manualRadiusKm' => $manualRadiusKm,
            'nearbyDrivers' => $dispatchable ? $dispatch->manualCandidates($ride, $manualRadiusKm, self::MANUAL_CANDIDATES) : collect(),
            'fare' => $ride->fare_breakdown ? FareBreakdown::fromArray($ride->fare_breakdown) : null,
        ]);
    }

    /** Cancels the ride with a reason and no fee, telling the rider and driver; refuses a ride that has started or ended. */
    public function cancel(RejectRequest $request, Ride $ride, RideService $rides): RedirectResponse
    {
        $rides->cancelByAdmin($ride, $request->user(), $request->validated('reason'));
        ActivityLog::record('ride.cancelled', "Cancelled ride {$ride->booking_number}", $ride, ['reason' => $request->validated('reason')]);

        return back()->with('success', __('Ride :booking cancelled.', ['booking' => $ride->booking_number]));
    }
}
