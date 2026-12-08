<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Destination mode: where a driver is heading (e.g. home); one row per use, counted against the daily limit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('address');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamp('set_at')->useCurrent(); // explicit default: stops MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->timestamp('ended_at')->nullable();

            $table->index(['driver_id', 'set_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_destinations');
    }
};
