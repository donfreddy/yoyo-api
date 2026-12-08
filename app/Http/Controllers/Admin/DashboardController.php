<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SosAlert;
use App\Services\Admin\DashboardService;
use App\Support\AdminMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Today's counters, a 14-day ride chart, recent rides and drivers to review; SOS, ticket and Lost & Found panels need their own permissions.
     * A role without the dashboard is sent to its first menu page instead, or gets a 403 when it has none.
     */
    public function __invoke(Request $request, DashboardService $dashboard): View|RedirectResponse
    {
        $admin = $request->user('admin');

        // Sign-in lands here, so a role without the dashboard opens its first menu page instead.
        if (! $admin->hasPermission('dashboard.view')) {
            $firstPage = collect(AdminMenu::for($admin))->firstWhere('route');
            abort_unless($firstPage, 403);

            return redirect()->route($firstPage['route']);
        }

        return view('admin.dashboard', [
            'stats' => $dashboard->stats(),
            'chart' => $dashboard->ridesChart(),
            'recentRides' => $dashboard->recentRides(),
            'awaitingReview' => $dashboard->driversAwaitingReview(),
            'unhandledSos' => $admin->hasPermission('sos.view') ? SosAlert::unhandled()->count() : 0,
            'supportTickets' => $admin->hasPermission('support_tickets.view') ? $dashboard->supportTickets() : null,
            'lostItems' => $admin->hasPermission('lost_items.view') ? $dashboard->lostItems() : null,
        ]);
    }
}
