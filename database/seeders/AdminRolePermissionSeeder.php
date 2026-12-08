<?php

namespace Database\Seeders;

use App\Models\AdminRole;
use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * Permission slugs follow "{module}.{action}" and double as Gate abilities (@can('drivers.approve')).
 * To add a module, add it to MODULES and re-run this seeder.
 */
class AdminRolePermissionSeeder extends Seeder
{
    /** module => actions */
    public const MODULES = [
        'dashboard' => ['view'],
        'riders' => ['view', 'create', 'edit', 'delete', 'suspend'],
        'drivers' => ['view', 'create', 'edit', 'delete', 'suspend', 'approve'],
        'documents' => ['view', 'approve'],
        'vehicles' => ['view', 'edit', 'approve'],
        'rides' => ['view', 'cancel', 'reassign', 'create', 'dispatch'],
        'no_shows' => ['view', 'review'],
        'dispatch' => ['view', 'manage'],
        'vehicle_types' => ['view', 'create', 'edit', 'delete'],
        'pricing' => ['view', 'edit'],
        'surge' => ['view', 'create', 'edit', 'delete'],
        'zones' => ['view', 'create', 'edit', 'delete'],
        'promo_codes' => ['view', 'create', 'edit', 'delete'],
        'wallet' => ['view', 'adjust'],
        'payments' => ['view', 'refund'],
        'withdrawals' => ['view', 'approve'],
        'referrals' => ['view', 'edit'],
        'incentives' => ['view', 'create', 'edit', 'delete'],
        'support_tickets' => ['view', 'reply', 'assign', 'close'],
        'sos' => ['view', 'manage'],
        'lost_items' => ['view', 'manage'],
        'notifications' => ['view', 'send'],
        'cms' => ['view', 'edit'],
        'languages' => ['view', 'edit'],
        'settings' => ['view', 'edit'],
        'reports' => ['view', 'export'],
        'admins' => ['view', 'create', 'edit', 'delete'],
        'roles' => ['view', 'edit'],
        'activity_logs' => ['view'],
    ];

    /** role slug => [name, description, permission patterns ("module.*" or exact slug)] */
    public const ROLES = [
        AdminRole::SUPER_ADMIN => ['Super Admin', 'Full access to everything.', []], // bypasses checks
        'operations' => ['Operations', 'Drivers, KYC, rides, dispatch, zones and pricing.', [
            'dashboard.*', 'riders.view', 'drivers.*', 'documents.*', 'vehicles.*', 'rides.*', 'dispatch.*', 'no_shows.*',
            'vehicle_types.*', 'pricing.*', 'surge.*', 'zones.*', 'incentives.*', 'sos.*', 'reports.view',
        ]],
        'finance' => ['Finance', 'Wallets, payments, refunds, withdrawals and reports.', [
            'dashboard.*', 'riders.view', 'drivers.view', 'rides.view', 'wallet.*', 'payments.*',
            'withdrawals.*', 'referrals.*', 'promo_codes.*', 'reports.*',
        ]],
        'support' => ['Support', 'Customer support, tickets, SOS and lost items.', [
            'dashboard.*', 'riders.view', 'riders.suspend', 'drivers.view', 'rides.view', 'rides.cancel',
            'support_tickets.*', 'sos.*', 'lost_items.*', 'notifications.view', 'no_shows.*',
        ]],
    ];

    public function run(): void
    {
        $allSlugs = [];
        $newSlugs = [];
        foreach (self::MODULES as $module => $actions) {
            foreach ($actions as $action) {
                $permission = Permission::updateOrCreate(['slug' => "{$module}.{$action}"], [
                    'module' => $module,
                    'name' => ucfirst($action).' '.str_replace('_', ' ', $module),
                ]);
                $allSlugs[] = $permission->slug;
                if ($permission->wasRecentlyCreated) {
                    $newSlugs[] = $permission->slug;
                }
            }
        }

        foreach (self::ROLES as $slug => [$name, $description, $patterns]) {
            $role = AdminRole::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'is_system' => true,
            ]);

            // Admins edit these roles in Admins & Roles, so a re-run keeps their changes and only grants new permissions.
            $granted = array_filter($role->wasRecentlyCreated ? $allSlugs : $newSlugs, function (string $permission) use ($patterns) {
                foreach ($patterns as $pattern) {
                    if (fnmatch($pattern, $permission)) {
                        return true;
                    }
                }

                return false;
            });

            $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', $granted)->pluck('id'));
            $role->flushPermissionCache();
        }
    }
}
