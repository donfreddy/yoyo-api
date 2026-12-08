<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CityRequest;
use App\Models\ActivityLog;
use App\Models\City;
use App\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Cities group zones and set local time for surge windows, night charges and document reminders. */
class CityController extends Controller
{
    /** Cities by name with their country and how many zones and drivers each has. */
    public function index(): View
    {
        return view('admin.cities.index', [
            'cities' => City::with('country:id,name,flag,timezone')->withCount(['zones', 'drivers'])->orderBy('name')
                ->paginate((int) setting('admin.per_page')),
        ]);
    }

    /** Blank form for a new city, active by default. */
    public function create(): View
    {
        return $this->form(new City(['is_active' => true]));
    }

    /** Creates the city, logs it, and opens the zone editor so the admin can draw its first zone. */
    public function store(CityRequest $request): RedirectResponse
    {
        $city = City::create($request->validated());
        ActivityLog::record('created', "Created city {$city->name}", $city);

        return redirect()->route('admin.zones.create', ['city_id' => $city->id])->with('success', __('City created. Now draw its first zone.'));
    }

    /** Edit form, with the map centred on the city's saved location. */
    public function edit(City $city): View
    {
        return $this->form($city);
    }

    /** Saves the city's name, country, map centre, timezone and active switch, and logs the change. */
    public function update(CityRequest $request, City $city): RedirectResponse
    {
        $city->update($request->validated());
        ActivityLog::record('updated', "Updated city {$city->name}", $city);

        return redirect()->route('admin.cities.index')->with('success', __('City updated.'));
    }

    /** A city in use keeps its history: deactivate it instead. */
    public function destroy(City $city): RedirectResponse
    {
        if ($city->zones()->exists() || $city->drivers()->exists() || $city->rides()->exists()) {
            return back()->with('error', __(':name has zones, drivers or rides. Deactivate it instead.', ['name' => $city->name]));
        }

        $city->delete();
        ActivityLog::record('deleted', "Deleted city {$city->name}", $city);

        return redirect()->route('admin.cities.index')->with('success', __('City deleted.'));
    }

    /** Shared create / edit form; a new city's map opens on the first active city, or at 0,0 before any exists. */
    private function form(City $city): View
    {
        return view('admin.cities.form', [
            'city' => $city,
            'countries' => Country::orderBy('name')->pluck('name', 'id')->all(),
            'center' => $city->exists ? [$city->latitude, $city->longitude] : City::defaultCenter(),
        ]);
    }
}
