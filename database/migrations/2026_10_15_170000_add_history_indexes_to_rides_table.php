<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Indexes for the busiest reads: rider and driver history (newest first), driver earnings and reports by completion
// time, the drivers' demand heatmap (recent bookings) and the unread notifications badge.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->index(['rider_id', 'created_at']);
            $table->index(['driver_id', 'created_at']);
            $table->index(['driver_id', 'status', 'completed_at']);
            $table->index(['status', 'completed_at']);
            $table->index('created_at');
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropIndex(['rider_id', 'created_at']);
            $table->dropIndex(['driver_id', 'created_at']);
            $table->dropIndex(['driver_id', 'status', 'completed_at']);
            $table->dropIndex(['status', 'completed_at']);
            $table->dropIndex(['created_at']);
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }
};
