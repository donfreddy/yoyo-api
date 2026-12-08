<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentType;
use App\Enums\DriverApprovalStatus;
use App\Enums\RideStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectRequest;
use App\Http\Requests\Admin\UpdateAccountStatusRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\ActivityLog;
use App\Models\City;
use App\Models\Driver;
use App\Models\Language;
use App\Services\Admin\AccountStatusService;
use App\Services\Auth\AuthService;
use App\Services\Driver\DriverReviewService;
use App\Services\Driver\EarningsService;
use App\Services\Driver\PerformanceService;
use App\Services\Media\FileUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DriverController extends Controller
{
    /** Approval decisions go through the shared review service, which logs them and notifies the driver. */
    public function __construct(private readonly DriverReviewService $review) {}

    /** Drivers newest first with counts per approval tab; filters by approval, online now, city, or a name, email, phone or plate search. */
    public function index(Request $request): View
    {
        $drivers = Driver::query()
            ->with(['user', 'city:id,name', 'currentVehicle.vehicleType:id,name'])
            ->whereHas('user') // hide profiles of hard-deleted users
            ->when($request->filled('approval'), fn ($q) => $q->where('approval_status', $request->string('approval')))
            ->when($request->input('online') === '1', fn ($q) => $q->where('is_online', true))
            ->when($request->filled('city'), fn ($q) => $q->where('city_id', $request->integer('city')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.trim($request->string('search')).'%';
                $query->where(fn ($q) => $q
                    ->whereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term))
                    ->orWhereHas('vehicles', fn ($v) => $v->where('plate_number', 'like', $term)));
            })
            ->latest()
            ->paginate(config('ridex.admin.per_page'))
            ->withQueryString();

        // Counts per approval tab.
        $counts = Driver::query()->select('approval_status', DB::raw('COUNT(*) as total'))->groupBy('approval_status')
            ->pluck('total', 'approval_status');

        return view('admin.drivers.index', [
            'drivers' => $drivers,
            'counts' => $counts,
            'cities' => City::orderBy('name')->pluck('name', 'id'),
            'approvalStatuses' => DriverApprovalStatus::options(),
        ]);
    }

    /** Profile with documents, vehicles, approval blockers, last 10 rides and wallet entries, activity, and earnings for today, week or month. */
    public function show(Request $request, Driver $driver, PerformanceService $performance): View
    {
        $driver->load(['user', 'city', 'approvedBy:id,name', 'vehicles.vehicleType', 'currentVehicle', 'activeDestination']);
        $period = in_array($request->query('period'), EarningsService::PERIODS, true) ? $request->query('period') : EarningsService::PERIODS[0];

        // Latest (non-deleted) document per type, grouped: personal docs + per-vehicle docs.
        $documents = $driver->documents()->with('reviewer:id,name')->latest('id')->get();
        $personalDocs = collect(DocumentType::requiredForDriver())->mapWithKeys(fn ($type) => [
            $type->value => $documents->first(fn ($d) => $d->document_type === $type && $d->vehicle_id === null),
        ]);
        $extraDocs = $documents->filter(fn ($d) => $d->vehicle_id === null && ! in_array($d->document_type, DocumentType::requiredForDriver(), true));

        $summary = $driver->rides()->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = ? THEN driver_earning ELSE 0 END) as earned',
            [RideStatus::Completed->value, RideStatus::Completed->value]
        )->toBase()->first();

        return view('admin.drivers.show', [
            'driver' => $driver,
            'personalDocs' => $personalDocs,
            'extraDocs' => $extraDocs,
            'vehicleDocs' => $documents->whereNotNull('vehicle_id')->groupBy('vehicle_id'),
            'blockers' => $driver->isApproved() ? [] : $this->review->approvalBlockers($driver),
            'rides' => $driver->rides()->with(['rider:id,name', 'vehicleType:id,name'])->latest()->limit(10)->get(),
            'transactions' => $driver->user->walletTransactions()->latest('id')->limit(10)->get(),
            'summary' => $summary,
            'period' => $period,
            'performance' => $performance->summary($driver, $period),
            'activity' => ActivityLog::about($driver)->limit(15)->get(),
            'statuses' => UserStatus::options(),
        ]);
    }

    /** Edit form for the driver's personal details, city, app language and profile photo. */
    public function edit(Driver $driver): View
    {
        return view('admin.drivers.edit', [
            'driver' => $driver->load('user'),
            'cities' => City::orderBy('name')->pluck('name', 'id'),
            'languages' => Language::active()->pluck('name', 'code'),
        ]);
    }

    /** Saves the details and city, replaces or removes the photo riders see, and logs it; phone and email must be unique among drivers. */
    public function update(UpdateUserRequest $request, Driver $driver, FileUploadService $files): RedirectResponse
    {
        DB::transaction(function () use ($request, $driver, $files) {
            $user = $driver->user->fill($request->safe()->except(['city_id', 'avatar', 'remove_avatar']));
            if ($request->hasFile('avatar')) {
                $user->avatar = $files->storePublic($request->file('avatar'), 'avatars', $user->avatar);
            } elseif ($request->boolean('remove_avatar')) {
                $files->deletePublic($user->avatar);
                $user->avatar = null;
            }
            $user->save();
            $driver->update(['city_id' => $request->validated('city_id')]);
        });

        ActivityLog::record('updated', "Edited driver #{$driver->id}", $driver);

        return redirect()->route('admin.drivers.show', $driver)->with('success', __('Driver updated.'));
    }

    /** Approves the driver and notifies them; refuses while required documents or the default vehicle are missing or unapproved. */
    public function approve(Request $request, Driver $driver): RedirectResponse
    {
        $this->review->approve($driver, $request->user());

        return back()->with('success', __('Driver approved and notified.'));
    }

    /** Rejects the application with a reason the driver sees, takes them offline and notifies them. */
    public function reject(RejectRequest $request, Driver $driver): RedirectResponse
    {
        $this->review->reject($driver, $request->validated('reason'), $request->user());

        return back()->with('success', __('Driver application rejected.'));
    }

    /** Sets active, inactive, suspended or banned (a reason is required unless active); blocking signs the driver out and is refused mid-ride. */
    public function updateStatus(UpdateAccountStatusRequest $request, Driver $driver, AccountStatusService $accounts): RedirectResponse
    {
        $accounts->change($driver->user, UserStatus::from($request->validated('status')), $request->validated('reason'));

        return back()->with('success', __('Account status changed to :status.', ['status' => __($driver->user->status->label())]));
    }

    /** Deletes the account: personal data is scrubbed and the row soft-deleted, rides and payments kept; refused while a trip is in progress. */
    public function destroy(Request $request, Driver $driver, AuthService $auth): RedirectResponse
    {
        $auth->deleteAccount($driver->user, $request->user());

        return redirect()->route('admin.drivers.index')->with('success', __('Driver account deleted.'));
    }
}
