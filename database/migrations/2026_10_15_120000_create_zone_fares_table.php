<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fixed prices between two zones (e.g. airport to city centre), used instead of the distance and time charge.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zone_fares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_zone_id')->constrained('zones')->cascadeOnDelete();
            $table->foreignId('drop_zone_id')->constrained('zones')->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->cascadeOnDelete(); // null = every vehicle type
            $table->decimal('amount', 10, 2);
            $table->boolean('both_ways')->default(true);
            $table->boolean('apply_surge')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['pickup_zone_id', 'drop_zone_id', 'vehicle_type_id']);
            $table->index(['drop_zone_id', 'pickup_zone_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zone_fares');
    }
};
