<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\AdminRole;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        // Credentials come from .env (through config, so they survive config:cache) so buyers never ship the default password.
        $admin = Admin::firstOrNew(['email' => config('ridex.admin.email')]);
        $admin->fill([
            'admin_role_id' => AdminRole::where('slug', AdminRole::SUPER_ADMIN)->value('id'),
            'name' => config('ridex.admin.name'),
            'is_active' => true,
        ]);
        // Re-seeding never resets a password changed after install (the installer leaves ADMIN_PASSWORD empty).
        if (! $admin->exists) {
            $admin->password = config('ridex.admin.password');
        }
        $admin->save();

        if (app()->isProduction()) {
            return;
        }

        // One demo account per role to showcase RBAC.
        foreach (['operations', 'finance', 'support'] as $slug) {
            Admin::updateOrCreate(['email' => "{$slug}@ridex.test"], [
                'admin_role_id' => AdminRole::where('slug', $slug)->value('id'),
                'name' => ucfirst($slug).' Manager',
                'password' => 'password',
                'is_active' => true,
            ]);
        }
    }
}
