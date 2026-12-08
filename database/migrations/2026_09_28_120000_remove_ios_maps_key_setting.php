<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The iOS Maps key lives only in the app builds again (ios/Flutter/Secrets.xcconfig), so the admin copy is removed.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'map.google_api_key_ios')->delete();
        Setting::flushCache();
    }

    public function down(): void
    {
        // Nothing to restore: the apps no longer read this setting.
    }
};
