<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payout details are encrypted at rest, and ciphertext is not valid JSON: MySQL/MariaDB JSON columns
 * reject it, so databases created before this fix store them as text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', fn (Blueprint $table) => $table->text('payout_details')->nullable()->change());
        Schema::table('withdrawals', fn (Blueprint $table) => $table->text('account_details')->change());
    }

    public function down(): void
    {
        // Nothing to restore: JSON columns cannot hold the encrypted values.
    }
};
