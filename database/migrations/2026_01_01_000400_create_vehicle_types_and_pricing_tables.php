<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fare plan lookup: zone-specific plan first, then the zone = NULL global default.
 * Surge: the highest matching active multiplier wins, capped by "surge.max_multiplier".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('image')->nullable();
            $table->unsignedTinyInteger('capacity')->default(4);
            $table->json('service_types');                        // ["ride","rental","outstation"]
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('fare_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->cascadeOnDelete(); // NULL = default for all zones
            $table->string('service_type', 20)->default('ride');  // App\Enums\ServiceType

            $table->decimal('base_fare', 10, 2)->default(0);
            $table->decimal('base_distance_km', 8, 2)->default(0); // Km included in base fare
            $table->decimal('per_km', 10, 2)->default(0);
            $table->decimal('per_minute', 10, 2)->default(0);
            $table->decimal('minimum_fare', 10, 2)->default(0);
            $table->decimal('booking_fee', 10, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);

            $table->unsignedSmallInteger('free_waiting_minutes')->default(3);
            $table->decimal('waiting_charge_per_minute', 10, 2)->default(0);
            $table->decimal('cancellation_fee', 10, 2)->default(0);
            $table->unsignedSmallInteger('free_cancellation_minutes')->default(2); // Grace window after acceptance

            $table->string('commission_type', 10)->default('percentage'); // percentage | fixed
            $table->decimal('commission_value', 10, 2)->default(20);

            // Rental packages: [{"hours":1,"km":10,"price":25,"extra_km":1.5,"extra_minute":0.3}, ...]
            $table->json('rental_packages')->nullable();
            // Outstation: {"per_km_one_way":1.2,"per_km_round_trip":1.0,"driver_allowance_per_day":20,"night_charge":10}
            $table->json('outstation_settings')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['vehicle_type_id', 'zone_id', 'service_type']);
        });

        Schema::create('surge_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('zone_id')->nullable()->constrained()->cascadeOnDelete();        // NULL = all zones
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->cascadeOnDelete(); // NULL = all types
            $table->string('type', 20)->default('peak_hour');     // App\Enums\SurgeType
            $table->decimal('multiplier', 4, 2)->default(1.00);

            // peak_hour: recurring weekly window
            $table->json('days_of_week')->nullable();             // [1..7], ISO-8601 (1 = Monday)
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();

            // manual: one-off window (events, holidays, weather)
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            // demand: applied when searching rides / online drivers >= ratio
            $table->decimal('demand_ratio', 5, 2)->nullable();

            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surge_settings');
        Schema::dropIfExists('fare_plans');
        Schema::dropIfExists('vehicle_types');
    }
};
