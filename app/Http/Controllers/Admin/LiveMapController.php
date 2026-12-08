<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RideStatus;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Driver;
use App\Models\Ride;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class LiveMapController extends Controller
{
    /** Admin map refresh; slower than driver pings since operators watch trends, not single cars. */
    private const REFRESH_SECONDS = 10;

    /** The live map page, centred on the first active city; its script reloads data() every REFRESH_SECONDS. */
    public function index(): View
    {
        $city = City::where('is_active', true)->orderBy('id')->first();

        return view('admin.live-map', [
            'center' => $city ? [$city->latitude, $city->longitude] : [0, 0],
            'refreshSeconds' => self::REFRESH_SECONDS,
        ]);
    }

    /** JSON for the map: online drivers (free, on a trip, or stale with no recent location) and active rides at their pickup, with counts. */
    public function data(): JsonResponse
    {
        $staleBefore = now()->subSeconds((int) setting('dispatch.location_stale_seconds'));

        $drivers = Driver::approved()->where('is_online', true)->whereNotNull('current_lat')
            ->with(['user:id,name', 'currentVehicle:id,make,model,color,plate_number'])
            ->get()
            ->map(fn (Driver $d) => [
                'lat' => $d->current_lat,
                'lng' => $d->current_lng,
                'state' => $d->is_on_trip ? 'on_trip' : ($d->location_updated_at?->lt($staleBefore) ? 'stale' : 'free'),
                'name' => $d->user?->name,
                'vehicle' => $d->currentVehicle ? $d->currentVehicle->display_name.' · '.$d->currentVehicle->plate_number : null,
                'url' => route('admin.drivers.show', $d),
            ]);

        $rides = Ride::active()->get(['id', 'booking_number', 'status', 'pickup_lat', 'pickup_lng'])
            ->map(fn (Ride $r) => [
                'lat' => $r->pickup_lat,
                'lng' => $r->pickup_lng,
                'status' => $r->status->value,
                'status_label' => __($r->status->label()),
                'booking_number' => $r->booking_number,
                'url' => route('admin.rides.show', $r),
            ]);

        return response()->json([
            'drivers' => $drivers,
            'rides' => $rides,
            'counts' => [
                'free' => $drivers->where('state', 'free')->count(),
                'on_trip' => $drivers->where('state', 'on_trip')->count(),
                'stale' => $drivers->where('state', 'stale')->count(),
                'searching' => $rides->where('status', RideStatus::Searching->value)->count(),
                'rides' => $rides->count(),
            ],
        ]);
    }
}
