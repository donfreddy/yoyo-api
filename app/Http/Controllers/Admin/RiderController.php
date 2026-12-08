<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RideStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAccountStatusRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\ActivityLog;
use App\Models\Language;
use App\Models\User;
use App\Services\Admin\AccountStatusService;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RiderController extends Controller
{
    /** Riders newest first with their completed rides, searched by name, email, phone or referral code and filtered by status. */
    public function index(Request $request): View
    {
        $riders = User::riders()
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.trim($request->string('search')).'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)->orWhere('referral_code', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->withCount(['rides as completed_rides_count' => fn ($q) => $q->where('status', RideStatus::Completed)])
            ->latest()
            ->paginate(config('ridex.admin.per_page'))
            ->withQueryString();

        return view('admin.riders.index', [
            'riders' => $riders,
            'statuses' => UserStatus::options(),
        ]);
    }

    /**
     * One rider: ride totals and spend, the latest rides, wallet entries and activity log, saved places and emergency contacts.
     * Deleted riders still open, so their past rides stay reachable.
     */
    public function show(User $rider): View
    {
        $rides = $rider->rides()->with(['driver.user:id,name', 'vehicleType:id,name'])->latest()->limit(10)->get();

        $summary = $rider->rides()->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled, SUM(CASE WHEN status = ? THEN total_fare ELSE 0 END) as spent',
            [RideStatus::Completed->value, RideStatus::Cancelled->value, RideStatus::Completed->value]
        )->toBase()->first();

        return view('admin.riders.show', [
            'rider' => $rider->load(['savedPlaces', 'emergencyContacts', 'referrer:id,name,referral_code']),
            'rides' => $rides,
            'summary' => $summary,
            'transactions' => $rider->walletTransactions()->latest()->limit(10)->get(),
            'activity' => ActivityLog::about($rider)->limit(10)->get(),
            'statuses' => UserStatus::options(),
        ]);
    }

    /** The personal details form, with the active languages for the rider's app language. */
    public function edit(User $rider): View
    {
        return view('admin.riders.edit', ['rider' => $rider, 'languages' => Language::active()->pluck('name', 'code')]);
    }

    /** Saves the rider's personal details (email and phone unique among riders) and logs which fields changed. */
    public function update(UpdateUserRequest $request, User $rider): RedirectResponse
    {
        $rider->fill($request->validated());
        $changes = $rider->getDirty();
        $rider->save();

        ActivityLog::record('updated', "Edited rider #{$rider->id}", $rider, ['changed' => array_keys($changes)]);

        return redirect()->route('admin.riders.show', $rider)->with('success', __('Rider updated.'));
    }

    /**
     * Activates, deactivates, suspends or bans the rider and notifies them; every status but active needs a reason and signs them out.
     * Only activating is allowed while the rider has a ride in progress.
     */
    public function updateStatus(UpdateAccountStatusRequest $request, User $rider, AccountStatusService $accounts): RedirectResponse
    {
        $accounts->change($rider, UserStatus::from($request->validated('status')), $request->validated('reason'));

        return back()->with('success', __('Account status changed to :status.', ['status' => __($rider->status->label())]));
    }

    /**
     * Deletes the account as the apps do: personal data is wiped and the phone and email freed; rides and payments are kept.
     * Refused while the rider has a ride in progress.
     */
    public function destroy(Request $request, User $rider, AuthService $auth): RedirectResponse
    {
        $auth->deleteAccount($rider, $request->user());

        return redirect()->route('admin.riders.index')->with('success', __('Rider account deleted.'));
    }
}
