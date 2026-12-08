<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Core seeders are idempotent (updateOrCreate). DemoDataSeeder is skipped in
 * production unless RIDEX_DEMO_MODE=true.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminRolePermissionSeeder::class,
            AdminSeeder::class,
            SettingSeeder::class,
            LanguageSeeder::class,
            GeoSeeder::class,
            VehicleTypeSeeder::class,
            SurgeSettingSeeder::class,
            ContentSeeder::class,
        ]);

        if (! app()->isProduction() || config('ridex.auth.demo_mode')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
