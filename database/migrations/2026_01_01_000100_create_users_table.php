<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile app accounts (riders AND drivers); driver-specific profile lives in `drivers`.
 * One phone may own both a rider and a driver account, hence the composite unique keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('user_type', 20)->index();            // App\Enums\UserType
            $table->string('name')->nullable();                  // Null until profile completion
            $table->string('email')->nullable();
            $table->string('country_code', 8)->default('+1');
            $table->string('phone', 20)->nullable();              // Null for Google/Apple sign-ups until verified
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('password')->nullable();              // OTP / social login need no password
            $table->string('avatar')->nullable();
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('status', 20)->default('active')->index(); // App\Enums\UserStatus
            $table->string('language', 10)->default('en');

            $table->string('referral_code', 20)->unique();
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('wallet_balance', 12, 2)->default(0);

            // Reputation (denormalised average, recalculated on each new rating)
            $table->decimal('rating', 3, 2)->default(5.00);
            $table->unsignedInteger('total_ratings')->default(0);

            $table->string('fcm_token')->nullable();
            $table->string('device_type', 10)->nullable();        // android | ios
            $table->string('app_version', 20)->nullable();
            $table->string('social_provider', 20)->nullable();    // google | apple
            $table->string('social_id')->nullable();

            $table->json('notification_preferences')->nullable(); // {"ride_updates":true,"promotions":false,...}
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['phone', 'user_type']);
            $table->unique(['email', 'user_type']);
            $table->index(['social_provider', 'social_id']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        // Phone OTP challenges (Twilio / custom SMS). Firebase-Auth flows skip this table.
        Schema::create('otp_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('country_code', 8);
            $table->string('phone', 20)->nullable();
            $table->string('code');                               // Stored hashed
            $table->string('purpose', 30)->default('login');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->useCurrent();       // explicit default: stops MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->timestamp('verified_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['country_code', 'phone', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_verifications');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
