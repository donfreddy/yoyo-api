<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * wallet_transactions is an append-only ledger; users.wallet_balance is a cached total updated
 * in the same locked DB transaction. balance_before/after let the balance be audited and rebuilt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);                           // App\Enums\TransactionType
            $table->string('source', 30)->index();                // App\Enums\TransactionSource
            $table->decimal('amount', 12, 2);                     // Always positive; direction = type
            $table->decimal('balance_before', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('currency', 3);
            $table->string('description')->nullable();
            $table->nullableMorphs('reference');                  // Ride, Payment, Withdrawal, Referral...
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete(); // Manual adjustments
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 20)->default('ride');       // App\Enums\PaymentPurpose
            $table->string('method', 20);                         // App\Enums\PaymentMethod
            $table->string('gateway', 30)->nullable();            // stripe | razorpay | paypal | flutterwave | ...
            $table->decimal('amount', 12, 2);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->string('currency', 3);
            $table->string('status', 20)->default('pending')->index(); // App\Enums\PaymentStatus
            $table->string('gateway_transaction_id')->nullable()->index();
            $table->json('gateway_response')->nullable();         // Raw payload for debugging / disputes
            $table->string('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        // Tokenised cards only – raw PAN/CVV never touch our servers.
        Schema::create('saved_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 30);
            $table->string('gateway_customer_id')->nullable();
            $table->string('gateway_payment_method_id');
            $table->string('brand', 20)->nullable();              // visa | mastercard | amex ...
            $table->string('last4', 4);
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // Driver's user account
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('method', 30)->default('bank_transfer');
            $table->text('account_details');                      // Encrypted snapshot at request time (not JSON)
            $table->string('status', 20)->default('pending')->index(); // App\Enums\WithdrawalStatus
            $table->string('transaction_reference')->nullable();  // Bank / payout reference
            $table->text('admin_note')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('referral_code', 20);
            $table->decimal('referrer_reward', 10, 2)->default(0);
            $table->decimal('referred_reward', 10, 2)->default(0);
            $table->string('status', 20)->default('pending')->index(); // Completed after referred user's first ride
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('driver_incentives', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('zone_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('period', 20)->default('daily');       // App\Enums\IncentivePeriod
            $table->string('target_type', 20)->default('trips');  // App\Enums\IncentiveTarget
            $table->decimal('target_value', 12, 2);               // e.g. 10 trips or 200.00 earnings
            $table->decimal('reward_amount', 12, 2);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('driver_incentive_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_incentive_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');                         // Which day/week/month this row tracks
            $table->decimal('progress', 12, 2)->default(0);
            $table->timestamp('achieved_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->unique(['driver_incentive_id', 'driver_id', 'period_start'], 'incentive_progress_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_incentive_progress');
        Schema::dropIfExists('driver_incentives');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('withdrawals');
        Schema::dropIfExists('saved_cards');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('wallet_transactions');
    }
};
