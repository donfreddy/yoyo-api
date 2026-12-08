<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ratings, saved places, safety (emergency contacts, SOS), in-ride chat and
 * the predefined lists shown in the apps (quick messages, cancel reasons).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rater_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ratee_id')->constrained('users')->cascadeOnDelete();
            $table->string('rater_type', 10);                     // rider | driver
            $table->unsignedTinyInteger('rating');                // 1–5
            $table->text('review')->nullable();
            $table->json('tags')->nullable();                     // ["clean_car","great_conversation"]
            $table->timestamps();

            $table->unique(['ride_id', 'rater_id']);
            $table->index(['ratee_id', 'created_at']);
        });

        Schema::create('saved_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 20)->default('other');        // home | work | other
            $table->string('name');
            $table->string('address', 500);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamps();
        });

        Schema::create('emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('country_code', 8);
            $table->string('phone', 20);
            $table->string('relationship', 50)->nullable();
            $table->boolean('auto_share_trips')->default(false);  // Send live-trip link automatically
            $table->timestamps();
        });

        Schema::create('sos_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('status', 20)->default('active')->index(); // App\Enums\SosStatus
            $table->text('admin_notes')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20)->default('text');          // App\Enums\ChatMessageType
            $table->text('message');
            $table->json('meta')->nullable();                     // image url, lat/lng...
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['ride_id', 'created_at']);
        });

        Schema::create('quick_messages', function (Blueprint $table) {
            $table->id();
            $table->string('app', 10)->default('both');           // App\Enums\AppTarget
            $table->string('message');
            $table->json('translations')->nullable();             // {"ar":"...","es":"..."}
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cancellation_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('app', 10)->default('rider');          // Who sees this reason
            $table->string('reason');
            $table->json('translations')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_reasons');
        Schema::dropIfExists('quick_messages');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('sos_alerts');
        Schema::dropIfExists('emergency_contacts');
        Schema::dropIfExists('saved_places');
        Schema::dropIfExists('ratings');
    }
};
