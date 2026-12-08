<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live tracking streams via Firebase; the API keeps only the latest fix in current_lat/lng,
 * which dispatch queries with an indexed bounding-box pre-filter plus a Haversine sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete(); // Zone of last known position

            $table->string('approval_status', 20)->default('pending')->index(); // App\Enums\DriverApprovalStatus
            $table->text('rejection_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->nullOnDelete();

            // Live state used by the dispatch engine
            $table->boolean('is_online')->default(false);
            $table->boolean('is_on_trip')->default(false);
            $table->decimal('current_lat', 10, 7)->nullable();
            $table->decimal('current_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('heading')->nullable();   // 0–359°, rotates the car marker
            $table->timestamp('location_updated_at')->nullable();  // Stale locations are skipped by dispatch
            $table->timestamp('last_online_at')->nullable();
            $table->timestamp('last_trip_ended_at')->nullable();   // Fairness: idle drivers get priority on ties

            // Performance stats (denormalised for fast dashboards)
            $table->unsignedInteger('total_trips')->default(0);
            $table->unsignedInteger('total_requests')->default(0);
            $table->unsignedInteger('accepted_requests')->default(0);
            $table->unsignedInteger('cancelled_trips')->default(0);
            $table->decimal('total_earnings', 14, 2)->default(0);

            // Payout details: {"bank_name":..,"account_name":..,"account_number":..,"routing":..}
            $table->text('payout_details')->nullable();            // Encrypted (not JSON), see Driver casts

            $table->timestamps();
            $table->softDeletes();

            // Dispatch lookup: online + free + approved drivers inside a lat/lng box
            $table->index(['is_online', 'is_on_trip', 'approval_status', 'current_lat', 'current_lng'], 'drivers_dispatch_index');
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->constrained()->restrictOnDelete();
            $table->string('make');
            $table->string('model');
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('color', 30)->nullable();
            $table->string('plate_number', 30)->unique();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_default')->default(false);         // Vehicle used when going online
            $table->string('status', 20)->default('pending')->index(); // App\Enums\VehicleStatus
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['driver_id', 'is_default']);
        });

        Schema::table('drivers', function (Blueprint $table) {
            // Added after `vehicles` exists (circular reference).
            $table->foreignId('current_vehicle_id')->nullable()->after('zone_id')->constrained('vehicles')->nullOnDelete();
        });

        Schema::create('driver_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->cascadeOnDelete(); // Set for vehicle documents
            $table->string('document_type', 40);                  // App\Enums\DocumentType
            $table->string('document_number')->nullable();
            $table->string('file_front');
            $table->string('file_back')->nullable();
            $table->date('expires_at')->nullable()->index();      // Scanned daily by the expiry job
            $table->string('status', 20)->default('pending')->index(); // App\Enums\DocumentStatus
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('expiry_reminder_sent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['driver_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_documents');
        Schema::table('drivers', fn (Blueprint $table) => $table->dropConstrainedForeignId('current_vehicle_id'));
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('drivers');
    }
};
