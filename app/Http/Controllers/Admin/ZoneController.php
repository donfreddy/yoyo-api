<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ZoneRequest;
use App\Models\ActivityLog;
use App\Models\City;
use App\Models\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Service areas drawn on a map. Pricing, surge and airport fees find a trip's zone by point. */
class ZoneController extends Controller
{
    /**
     * Zones by city, highest priority first, with their fare plan and surge rule counts, optionally for one city.
     * The map shows them all, each linking to its edit page when the admin may edit zones.
     */
    public function index(Request $request): View
    {
        $cityId = $request->integer('city_id') ?: null;
        $zones = fn () => Zone::query()->with('city:id,name')->when($cityId, fn ($query) => $query->where('city_id', $cityId));

        return view('admin.zones.index', [
            'zones' => $zones()->withCount(['farePlans', 'surgeSettings'])
                ->orderBy('city_id')->orderByDesc('priority')->orderBy('name')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'cities' => City::orderBy('name')->pluck('name', 'id')->all(),
            'cityId' => $cityId,
            'mapZones' => $this->mapData($zones()->get(), $request->user()->can('zones.edit')),
            'center' => $this->center($cityId ? City::find($cityId) : null),
        ]);
    }

    /** Empty zone form (priority 0, switched on), in the city the admin was browsing, if any. */
    public function create(Request $request): View
    {
        return $this->form(new Zone(['city_id' => $request->integer('city_id') ?: null, 'priority' => 0, 'is_active' => true]));
    }

    /** Creates the zone from the polygon drawn on the map and logs it; an airport zone may carry its own fee. */
    public function store(ZoneRequest $request): RedirectResponse
    {
        $zone = Zone::create($request->zoneData());
        ActivityLog::record('created', "Created zone “{$zone->name}”", $zone);

        return redirect()->route('admin.zones.index', ['city_id' => $zone->city_id])->with('success', __('Zone created.'));
    }

    /** The map form for this zone, with the other zones drawn for reference. */
    public function edit(Zone $zone): View
    {
        return $this->form($zone);
    }

    /** Saves the polygon and fields and logs it; an airport fee is kept only while the zone is an airport. */
    public function update(ZoneRequest $request, Zone $zone): RedirectResponse
    {
        $zone->update($request->zoneData($zone));
        ActivityLog::record('updated', "Updated zone “{$zone->name}”", $zone);

        return redirect()->route('admin.zones.index', ['city_id' => $zone->city_id])->with('success', __('Zone updated.'));
    }

    /** Rides keep pointing at a deleted (soft) zone; its fare plans and surge rules would silently stop applying. */
    public function destroy(Zone $zone): RedirectResponse
    {
        if ($zone->farePlans()->exists() || $zone->surgeSettings()->exists()) {
            return back()->with('error', __(':name has fare plans or surge rules. Remove them first, or deactivate the zone.', ['name' => $zone->name]));
        }

        $zone->delete();
        ActivityLog::record('deleted', "Deleted zone “{$zone->name}”", $zone);

        return redirect()->route('admin.zones.index')->with('success', __('Zone deleted.'));
    }

    /** The map form: cities with their centres, the other zones drawn for reference, and where the map starts. */
    private function form(Zone $zone): View
    {
        $cities = City::orderBy('name')->get(['id', 'name', 'latitude', 'longitude']);
        $city = $cities->firstWhere('id', $zone->city_id) ?? $cities->first();

        return view('admin.zones.form', [
            'zone' => $zone,
            'cities' => $cities->pluck('name', 'id')->all(),
            'cityCenters' => $cities->mapWithKeys(fn (City $c) => [$c->id => [$c->latitude, $c->longitude]])->all(),
            'otherZones' => $this->mapData(Zone::whereKeyNot($zone->id)->get(), false),
            'center' => $this->center($city),
        ]);
    }

    /** Polygons for the maps; names are rendered as text by the script, never as HTML. */
    private function mapData(Collection $zones, bool $linkToEdit): array
    {
        return $zones->map(fn (Zone $zone) => [
            'name' => $zone->name,
            'airport' => $zone->is_airport,
            'active' => $zone->is_active,
            'coordinates' => $zone->coordinates,
            'url' => $linkToEdit ? route('admin.zones.edit', $zone) : null,
        ])->values()->all();
    }

    /** The chosen city, else the default one; the maps zoom to the zones when there are any. */
    private function center(?City $city): array
    {
        return $city ? [$city->latitude, $city->longitude] : City::defaultCenter();
    }
}
