<?php

namespace App\Services\Admin;

use App\Enums\DocumentStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\LostItemStatus;
use App\Enums\RideStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\LostItem;
use App\Models\Ride;
use App\Models\SupportTicket;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;

/** Figures are cached briefly (TTL) so a dashboard left open by several admins doesn't hammer the database. */
class DashboardService
{
    private const TTL = 60;

    /** Dashboard card counters: riders, drivers, pending reviews and documents, today's rides, revenue and commission (cached for TTL seconds). */
    public function stats(): array
    {
        return Cache::remember('admin.dashboard.stats', self::TTL, function () {
            $today = today();
            $completedToday = Ride::where('status', RideStatus::Completed)->where('completed_at', '>=', $today);

            return [
                'riders' => User::riders()->count(),
                'riders_new_today' => User::riders()->where('created_at', '>=', $today)->count(),
                'drivers' => Driver::count(),
                'drivers_approved' => Driver::approved()->count(),
                'drivers_online' => Driver::approved()->where('is_online', true)->count(),
                'drivers_pending_review' => Driver::where('approval_status', DriverApprovalStatus::UnderReview)->count(),
                'documents_pending' => DriverDocument::where('status', DocumentStatus::Pending)->count(),
                'rides_active' => Ride::active()->count(),
                'rides_today' => Ride::where('created_at', '>=', $today)->count(),
                'rides_completed_today' => (clone $completedToday)->count(),
                'rides_cancelled_today' => Ride::where('status', RideStatus::Cancelled)->where('cancelled_at', '>=', $today)->count(),
                'revenue_today' => (float) (clone $completedToday)->sum('total_fare'),
                'commission_today' => (float) (clone $completedToday)->sum('commission_amount'),
            ];
        });
    }

    /**
     * Completed vs cancelled rides per day for the last $days days
     * (missing days are filled with zeros for a continuous chart).
     */
    public function ridesChart(int $days = 14): array
    {
        return Cache::remember("admin.dashboard.chart.{$days}", self::TTL, function () use ($days) {
            $from = today()->subDays($days - 1);

            $rows = Ride::query()
                ->selectRaw('DATE(created_at) as day, status, COUNT(*) as total')
                ->where('created_at', '>=', $from)
                ->whereIn('status', [RideStatus::Completed->value, RideStatus::Cancelled->value])
                ->groupBy('day', 'status')
                ->get()
                ->groupBy('day');

            $labels = $completed = $cancelled = [];
            foreach (CarbonPeriod::create($from, today()) as $date) {
                $key = $date->toDateString();
                $labels[] = $date->translatedFormat('M j');
                $dayRows = $rows->get($key, collect());
                $completed[] = (int) $dayRows->firstWhere('status', RideStatus::Completed)?->total;
                $cancelled[] = (int) $dayRows->firstWhere('status', RideStatus::Cancelled)?->total;
            }

            return compact('labels', 'completed', 'cancelled');
        });
    }

    /** The latest rides of any status, with the rider, driver and vehicle type loaded, for the dashboard table (not cached). */
    public function recentRides(int $limit = 8)
    {
        return Ride::with(['rider:id,name,phone,country_code', 'driver.user:id,name', 'vehicleType:id,name'])
            ->latest()
            ->limit($limit)
            ->get();
    }

    /** Help-desk counters and the tickets waiting on support, most urgent (then longest waiting) first. */
    public function supportTickets(int $limit = 5): array
    {
        return [
            'needs_support' => SupportTicket::needsSupport()->count(),
            'urgent' => SupportTicket::needsSupport()->where('priority', TicketPriority::Urgent)->count(),
            'awaiting_user' => SupportTicket::where('status', TicketStatus::AwaitingReply)->count(),
            'tickets' => SupportTicket::needsSupport()->with('user:id,name')->mostUrgentFirst()->oldest('updated_at')->limit($limit)->get(),
        ];
    }

    /** Lost & Found counters and the latest open reports. */
    public function lostItems(int $limit = 5): array
    {
        return [
            'open' => LostItem::open()->count(),
            'found' => LostItem::where('status', LostItemStatus::Found)->count(),
            'items' => LostItem::open()->with(['rider:id,name', 'ride:id,booking_number'])->latest('id')->limit($limit)->get(),
        ];
    }

    /** Drivers whose application is under review, least recently updated first, with their account and city loaded. */
    public function driversAwaitingReview(int $limit = 6)
    {
        return Driver::with(['user:id,name,phone,country_code,avatar', 'city:id,name'])
            ->where('approval_status', DriverApprovalStatus::UnderReview)
            ->oldest('updated_at')
            ->limit($limit)
            ->get();
    }
}
