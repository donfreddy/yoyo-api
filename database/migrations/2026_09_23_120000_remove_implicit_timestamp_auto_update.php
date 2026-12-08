<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Databases created before the explicit defaults: MariaDB (explicit_defaults_for_timestamp=OFF) had given these
 * columns ON UPDATE CURRENT_TIMESTAMP, so any update overwrote them with the database clock.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'otp_verifications' => 'expires_at',
        'ride_requests' => 'expires_at',
        'ride_locations' => 'recorded_at',
        'driver_online_sessions' => 'started_at',
    ];

    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp($column)->useCurrent()->change());
        }
    }

    public function down(): void
    {
        // Nothing to restore: the automatic update was never intended.
    }
};
