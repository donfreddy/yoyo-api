<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The Idempotency-Key an app sent with a booking: a retried request returns the ride it already booked.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->after('rider_id');
            $table->unique(['rider_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropUnique(['rider_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
