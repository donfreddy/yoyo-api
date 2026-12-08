<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CountryRequest;
use App\Models\ActivityLog;
use App\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Countries give cities their dialling code, currency and default timezone. */
class CountryController extends Controller
{
    /** Countries by name with how many cities each has. */
    public function index(): View
    {
        return view('admin.countries.index', [
            'countries' => Country::withCount('cities')->orderBy('name')->paginate((int) setting('admin.per_page')),
        ]);
    }

    /** Blank form for a new country, active by default. */
    public function create(): View
    {
        return view('admin.countries.form', ['country' => new Country(['is_active' => true])]);
    }

    /** Creates the country (ISO code, dialling code, currency, timezone) and logs it; the two-letter ISO code must be unique. */
    public function store(CountryRequest $request): RedirectResponse
    {
        $country = Country::create($request->validated());
        ActivityLog::record('created', "Created country {$country->name}", $country);

        return redirect()->route('admin.countries.index')->with('success', __('Country created.'));
    }

    /** Edit form for the country's codes, currency, timezone and flag. */
    public function edit(Country $country): View
    {
        return view('admin.countries.form', ['country' => $country]);
    }

    /** Saves the country and logs it; cities without a timezone of their own follow the country's. */
    public function update(CountryRequest $request, Country $country): RedirectResponse
    {
        $country->update($request->validated());
        ActivityLog::record('updated', "Updated country {$country->name}", $country);

        return redirect()->route('admin.countries.index')->with('success', __('Country updated.'));
    }

    /** Deleting a country would cascade to its cities (deleted ones included) and their zones, so it needs none. */
    public function destroy(Country $country): RedirectResponse
    {
        if ($country->cities()->withTrashed()->exists()) {
            return back()->with('error', __(':name has cities, so it cannot be deleted. Deactivate it instead.', ['name' => $country->name]));
        }

        $country->delete();
        ActivityLog::record('deleted', "Deleted country {$country->name}", $country);

        return redirect()->route('admin.countries.index')->with('success', __('Country deleted.'));
    }
}
