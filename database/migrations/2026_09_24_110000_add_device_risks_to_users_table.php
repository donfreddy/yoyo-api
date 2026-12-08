<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Latest security findings reported by the user's app (see DeviceIntegrityService). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('device_risks')->nullable()->after('app_version');
            $table->timestamp('device_risks_reported_at')->nullable()->after('device_risks');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['device_risks', 'device_risks_reported_at']));
    }
};
