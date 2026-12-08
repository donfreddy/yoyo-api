<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NoShowStatus;
use App\Enums\NoShowType;
use App\Http\Controllers\Controller;
use App\Models\NoShowReport;
use App\Services\Ride\NoShowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Reported no-shows with their evidence: admins uphold them or reverse them (which returns the money once). */
class NoShowController extends Controller
{
    /** Reports newest first, waiting ones by default; ?status and ?type filter, ?status=all shows every report. */
    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');
        $reports = NoShowReport::with(['ride:id,uuid,booking_number,rider_id,currency', 'ride.rider:id,name', 'driver.user:id,name', 'reviewer:id,name'])
            ->when($status === 'pending', fn ($q) => $q->pending())
            ->when(in_array($status, NoShowStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when(in_array($request->query('type'), NoShowType::values(), true), fn ($q) => $q->where('type', $request->query('type')))
            ->latest()
            ->paginate((int) config('ridex.admin.per_page', 20))
            ->withQueryString();

        return view('admin.no-shows.index', ['reports' => $reports, 'status' => $status, 'types' => NoShowType::cases()]);
    }

    /** Upholds the report, or reverses it and returns the fee or penalty; the decision and note go into the activity log. */
    public function review(Request $request, NoShowReport $report, NoShowService $noShows): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['uphold', 'reverse'])], 'note' => ['nullable', 'string', 'max:500']]);
        $noShows->review($report, $request->user('admin'), $data['decision'] === 'reverse', $data['note'] ?? null);

        return back()->with('success', $data['decision'] === 'reverse' ? __('No-show reversed and the money returned.') : __('No-show upheld.'));
    }
}
