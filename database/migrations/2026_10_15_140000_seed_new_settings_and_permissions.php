<?php

use App\Models\Setting;
use Database\Seeders\AdminRolePermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

// Upgrades add the new settings (with their defaults) and admin permissions; both seeders keep existing values.
// A fresh install is seeded by the installer instead, so an empty settings table is left alone.
return new class extends Migration
{
    /** Seeds the missing settings and permissions on an installed panel. */
    public function up(): void
    {
        Cache::forget('ridex.settings.rows'); // the settings cache key before v1.0.1
        if (! Setting::query()->exists()) {
            return;
        }
        (new SettingSeeder)->run();
        (new AdminRolePermissionSeeder)->run();
        Setting::flushCache();
    }

    /** Nothing to undo: unused settings rows and permissions are harmless after a rollback. */
    public function down(): void {}
};
