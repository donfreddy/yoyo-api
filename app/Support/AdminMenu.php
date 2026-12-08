<?php

namespace App\Support;

use App\Enums\DocumentStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\WithdrawalStatus;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\LostItem;
use App\Models\NoShowReport;
use App\Models\SosAlert;
use App\Models\SupportTicket;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\Route;

/**
 * Admin sidebar: an item shows only if its route exists and the admin has its permission,
 * so modules from later build steps appear automatically once their routes are registered.
 */
class AdminMenu
{
    /** Every heading and item in sidebar order, with its route, icon, permission, active-route patterns and optional badge key. */
    public static function definition(): array
    {
        return [
            ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'home', 'permission' => 'dashboard.view'],

            ['heading' => 'Operations'],
            ['label' => 'Live Map', 'route' => 'admin.live-map', 'icon' => 'map', 'permission' => 'rides.view'],
            ['label' => 'Rides', 'route' => 'admin.rides.index', 'icon' => 'map-pin', 'permission' => 'rides.view', 'active' => 'admin.rides.*'],
            ['label' => 'No-shows', 'route' => 'admin.no-shows.index', 'icon' => 'user-minus', 'permission' => 'no_shows.view', 'active' => 'admin.no-shows.*', 'badge' => 'no_shows_pending'],
            ['label' => 'Dispatch Settings', 'route' => 'admin.dispatch-settings.edit', 'icon' => 'signal', 'permission' => 'dispatch.view', 'active' => 'admin.dispatch-settings.*'],
            ['label' => 'SOS Alerts', 'route' => 'admin.sos.index', 'icon' => 'exclamation-triangle', 'permission' => 'sos.view', 'active' => 'admin.sos.*', 'badge' => 'sos_unhandled'],

            ['heading' => 'Users'],
            ['label' => 'Riders', 'route' => 'admin.riders.index', 'icon' => 'users', 'permission' => 'riders.view', 'active' => 'admin.riders.*'],
            ['label' => 'Drivers', 'route' => 'admin.drivers.index', 'icon' => 'identification', 'permission' => 'drivers.view', 'active' => 'admin.drivers.*', 'badge' => 'drivers_pending_review'],
            ['label' => 'KYC Documents', 'route' => 'admin.documents.index', 'icon' => 'document-check', 'permission' => 'documents.view', 'active' => 'admin.documents.*', 'badge' => 'documents_pending'],

            ['heading' => 'Pricing & Areas'],
            ['label' => 'Vehicle Types', 'route' => 'admin.vehicle-types.index', 'icon' => 'truck', 'permission' => 'vehicle_types.view', 'active' => 'admin.vehicle-types.*'],
            ['label' => 'Fare Plans', 'route' => 'admin.fare-plans.index', 'icon' => 'calculator', 'permission' => 'pricing.view', 'active' => 'admin.fare-plans.*'],
            ['label' => 'Fixed Zone Fares', 'route' => 'admin.zone-fares.index', 'icon' => 'arrows-right-left', 'permission' => 'pricing.view', 'active' => 'admin.zone-fares.*'],
            ['label' => 'Surge Pricing', 'route' => 'admin.surge.index', 'icon' => 'bolt', 'permission' => 'surge.view', 'active' => 'admin.surge.*'],
            ['label' => 'Zones', 'route' => 'admin.zones.index', 'icon' => 'globe-alt', 'permission' => 'zones.view', 'active' => ['admin.zones.*', 'admin.cities.*', 'admin.countries.*']],

            ['heading' => 'Finance'],
            ['label' => 'Transactions', 'route' => 'admin.transactions.index', 'icon' => 'banknotes', 'permission' => 'wallet.view', 'active' => 'admin.transactions.*'],
            ['label' => 'Payments', 'route' => 'admin.payments.index', 'icon' => 'credit-card', 'permission' => 'payments.view', 'active' => 'admin.payments.*'],
            ['label' => 'Withdrawals', 'route' => 'admin.withdrawals.index', 'icon' => 'arrow-down-tray', 'permission' => 'withdrawals.view', 'active' => 'admin.withdrawals.*', 'badge' => 'withdrawals_pending'],
            ['label' => 'Promo Codes', 'route' => 'admin.promo-codes.index', 'icon' => 'ticket', 'permission' => 'promo_codes.view', 'active' => 'admin.promo-codes.*'],
            ['label' => 'Incentives', 'route' => 'admin.incentives.index', 'icon' => 'trophy', 'permission' => 'incentives.view', 'active' => 'admin.incentives.*'],
            ['label' => 'Referrals', 'route' => 'admin.referrals.index', 'icon' => 'gift', 'permission' => 'referrals.view', 'active' => 'admin.referrals.*'],

            ['heading' => 'Support'],
            ['label' => 'Support Tickets', 'route' => 'admin.tickets.index', 'icon' => 'lifebuoy', 'permission' => 'support_tickets.view', 'active' => 'admin.tickets.*', 'badge' => 'tickets_needing_support'],
            ['label' => 'Lost & Found', 'route' => 'admin.lost-items.index', 'icon' => 'magnifying-glass', 'permission' => 'lost_items.view', 'active' => 'admin.lost-items.*', 'badge' => 'lost_items_open'],
            ['label' => 'Push Notifications', 'route' => 'admin.push.index', 'icon' => 'megaphone', 'permission' => 'notifications.view', 'active' => 'admin.push.*'],

            ['heading' => 'System'],
            ['label' => 'Reports', 'route' => 'admin.reports.index', 'icon' => 'chart-bar', 'permission' => 'reports.view', 'active' => 'admin.reports.*'],
            ['label' => 'Content (CMS)', 'route' => 'admin.cms.pages.index', 'icon' => 'document-text', 'permission' => 'cms.view', 'active' => 'admin.cms.*'],
            ['label' => 'Languages', 'route' => 'admin.languages.index', 'icon' => 'language', 'permission' => 'languages.view', 'active' => 'admin.languages.*'],
            ['label' => 'Settings', 'route' => 'admin.settings.index', 'icon' => 'cog-6-tooth', 'permission' => 'settings.view', 'active' => 'admin.settings.*'],
            ['label' => 'Admins & Roles', 'route' => 'admin.admins.index', 'icon' => 'shield-check', 'permission' => 'admins.view', 'active' => ['admin.admins.*', 'admin.roles.*']],
            ['label' => 'Activity Log', 'route' => 'admin.activity-logs.index', 'icon' => 'clipboard-document-list', 'permission' => 'activity_logs.view', 'active' => 'admin.activity-logs.*'],

            // Super Admin only: AdminRole::SUPER_ADMIN is not a permission slug, so no other role holds it.
            ['heading' => 'Super Admin'],
            ['label' => 'Firebase Configuration', 'route' => 'admin.firebase.edit', 'icon' => 'fire', 'permission' => AdminRole::SUPER_ADMIN, 'active' => 'admin.firebase.*'],
            ['label' => 'Maps, SMS & Sign-in', 'route' => 'admin.integrations.edit', 'icon' => 'key', 'permission' => AdminRole::SUPER_ADMIN, 'active' => 'admin.integrations.*'],
            ['label' => 'Payment Configuration', 'route' => 'admin.payment-config.edit', 'icon' => 'credit-card', 'permission' => AdminRole::SUPER_ADMIN, 'active' => 'admin.payment-config.*'],
        ];
    }

    /**
     * Live "needs attention" counters (indexed COUNT queries, not cached, so a
     * badge drops the moment an admin clears the queue).
     */
    protected static function badgeCount(string $key): int
    {
        return match ($key) {
            'drivers_pending_review' => Driver::where('approval_status', DriverApprovalStatus::UnderReview)->count(),
            'documents_pending' => DriverDocument::where('status', DocumentStatus::Pending)->count(),
            'withdrawals_pending' => Withdrawal::where('status', WithdrawalStatus::Pending)->count(),
            'sos_unhandled' => SosAlert::unhandled()->count(),
            'tickets_needing_support' => SupportTicket::needsSupport()->count(),
            'lost_items_open' => LostItem::open()->count(),
            'no_shows_pending' => NoShowReport::pending()->count(),
            default => 0,
        };
    }

    /** Items visible to $admin; headings without visible items are dropped. */
    public static function for(Admin $admin): array
    {
        $visible = [];
        $pendingHeading = null;

        foreach (static::definition() as $item) {
            if (isset($item['heading'])) {
                $pendingHeading = $item;

                continue;
            }
            if (! Route::has($item['route']) || ! $admin->hasPermission($item['permission'])) {
                continue;
            }
            if (isset($item['badge'])) {
                $item['badge_count'] = static::badgeCount($item['badge']);
            }
            if ($pendingHeading) {
                $visible[] = $pendingHeading;
                $pendingHeading = null;
            }
            $item['is_active'] = request()->routeIs(...(array) ($item['active'] ?? $item['route']));
            $visible[] = $item;
        }

        return $visible;
    }
}
