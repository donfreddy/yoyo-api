<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One record per reported no-show, kept for admin review and rider disputes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('no_show_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                       // App\Enums\NoShowType
            $table->string('status', 20)->default('open');    // App\Enums\NoShowStatus
            $table->decimal('fee_amount', 10, 2)->default(0);     // charged to the rider (rider no-show)
            $table->decimal('penalty_amount', 10, 2)->default(0); // moved from the driver to the rider (driver no-show)
            $table->unsignedInteger('waited_seconds')->nullable();
            $table->unsignedInteger('distance_to_pickup_m')->nullable(); // null without a fresh GPS fix
            $table->unsignedInteger('gps_age_seconds')->nullable();
            $table->string('dispute_reason', 500)->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            // A ride has at most one report of each kind, so a retried report never charges twice.
            $table->unique(['ride_id', 'type']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('no_show_reports');
    }
};
