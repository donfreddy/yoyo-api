<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rides an admin booked for a rider (phone bookings; null for app bookings), and rides only an admin sends to drivers.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->foreignId('booked_by_admin_id')->nullable()->after('rider_id')->constrained('admins')->nullOnDelete();
            $table->boolean('manual_dispatch')->default(false)->after('dispatch_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booked_by_admin_id');
            $table->dropColumn('manual_dispatch');
        });
    }
};
