<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The Android Maps key lives only in the app builds (android/secrets.properties); nothing read this setting.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'map.google_api_key_android')->delete();
        Setting::flushCache();
    }

    public function down(): void
    {
        // Nothing to restore: the setting was never used.
    }
};
