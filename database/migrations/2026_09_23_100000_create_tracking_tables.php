<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** GPS trail per trip (server-side distance), online sessions (hours online) and GPS-spoof counters. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamp('recorded_at')->useCurrent(); // explicit default: stops MariaDB adding ON UPDATE CURRENT_TIMESTAMP

            $table->index(['ride_id', 'recorded_at']);
        });

        Schema::create('driver_online_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at')->useCurrent(); // explicit default: stops MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->timestamp('ended_at')->nullable();

            $table->index(['driver_id', 'started_at']);
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->unsignedInteger('gps_spoof_flags')->default(0)->after('cancelled_trips');
            $table->timestamp('last_spoof_at')->nullable()->after('gps_spoof_flags');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->dropColumn(['gps_spoof_flags', 'last_spoof_at']));
        Schema::dropIfExists('driver_online_sessions');
        Schema::dropIfExists('ride_locations');
    }
};
