<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * rides.fare_breakdown snapshots the full fare calculation so later fare-plan edits never alter history.
 * ride_requests logs one row per driver offer (sequential/broadcast dispatch, acceptance stats).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rides', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('booking_number', 20)->unique();       // Human-friendly, e.g. RX8K2P9Q
            $table->foreignId('rider_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();

            $table->string('ride_type', 20)->default('instant');  // App\Enums\RideType
            $table->string('status', 20)->default('searching');   // App\Enums\RideStatus
            $table->boolean('is_round_trip')->default(false);
            $table->boolean('is_airport_ride')->default(false);
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedSmallInteger('rental_hours')->nullable();
            $table->json('rental_package')->nullable();           // Snapshot of the chosen package

            // Book for someone else / guest booking
            $table->boolean('is_for_other')->default(false);
            $table->string('passenger_name')->nullable();
            $table->string('passenger_phone', 30)->nullable();

            // Locations (drop nullable: rentals may be open-ended)
            $table->string('pickup_address', 500);
            $table->decimal('pickup_lat', 10, 7);
            $table->decimal('pickup_lng', 10, 7);
            $table->string('pickup_note', 500)->nullable();       // Landmark / gate / terminal
            $table->string('drop_address', 500)->nullable();
            $table->decimal('drop_lat', 10, 7)->nullable();
            $table->decimal('drop_lng', 10, 7)->nullable();
            $table->text('route_polyline')->nullable();           // Encoded polyline from Directions API

            $table->string('otp', 6)->nullable();                 // Ride PIN the rider tells the driver
            $table->string('share_token', 64)->nullable()->unique(); // Public live-trip-sharing link

            // Distance / time: estimated at booking, actual at completion
            $table->decimal('estimated_distance_km', 8, 2)->default(0);
            $table->unsignedInteger('estimated_duration_min')->default(0);
            $table->decimal('actual_distance_km', 8, 2)->nullable();
            $table->unsignedInteger('actual_duration_min')->nullable();
            $table->unsignedInteger('waiting_minutes')->default(0);

            // Money (all in rides.currency)
            $table->string('currency', 3);
            $table->decimal('estimated_fare', 12, 2)->default(0);
            $table->decimal('surge_multiplier', 4, 2)->default(1.00);
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('toll_amount', 12, 2)->default(0);
            $table->decimal('tip_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total_fare', 12, 2)->nullable();     // Final amount charged to rider
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('driver_earning', 12, 2)->default(0);
            $table->json('fare_breakdown')->nullable();

            $table->string('payment_method', 20)->default('cash'); // App\Enums\PaymentMethod
            $table->string('payment_status', 20)->default('pending'); // App\Enums\PaymentStatus

            $table->string('cancelled_by', 20)->nullable();       // App\Enums\CancelledBy
            $table->string('cancel_reason', 500)->nullable();
            $table->decimal('cancellation_fee', 12, 2)->default(0);

            $table->unsignedSmallInteger('dispatch_round')->default(0);
            $table->timestamp('dispatch_started_at')->nullable();

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['rider_id', 'status']);
            $table->index(['driver_id', 'status']);
            $table->index(['status', 'scheduled_at']);            // Scheduled-ride dispatcher job
            $table->index(['zone_id', 'status']);                 // Demand-based surge
        });

        Schema::create('ride_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sort_order');
            $table->string('address', 500);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('departed_at')->nullable();
            $table->timestamps();

            $table->index(['ride_id', 'sort_order']);
        });

        Schema::create('ride_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('dispatch_round');       // Which search round produced this offer
            $table->string('status', 20)->default('pending');     // App\Enums\RideRequestStatus
            $table->decimal('distance_km', 8, 2)->nullable();     // Driver → pickup at offer time
            $table->unsignedSmallInteger('eta_minutes')->nullable();
            $table->timestamp('expires_at')->useCurrent();        // Offer timeout; explicit default stops MariaDB's ON UPDATE
            $table->timestamp('responded_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamps();

            $table->unique(['ride_id', 'driver_id']);             // Never offer the same ride twice to one driver
            $table->index(['driver_id', 'status']);
            $table->index(['status', 'expires_at']);              // Timeout sweeper
        });

        Schema::create('ride_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->nullableMorphs('actor');                      // User / Admin / null = system
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('promo_code_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('discount_amount', 12, 2);
            $table->timestamps();

            $table->index(['promo_code_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_code_usages');
        Schema::dropIfExists('ride_status_logs');
        Schema::dropIfExists('ride_requests');
        Schema::dropIfExists('ride_stops');
        Schema::dropIfExists('rides');
    }
};
