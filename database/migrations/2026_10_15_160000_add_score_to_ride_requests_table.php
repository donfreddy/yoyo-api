<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// With scored matching on, each offer keeps the driver's 0–100 score and the factors behind it (null otherwise).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ride_requests', function (Blueprint $table) {
            $table->decimal('score', 5, 2)->nullable()->after('eta_minutes');
            $table->json('score_factors')->nullable()->after('score');
        });
    }

    public function down(): void
    {
        Schema::table('ride_requests', function (Blueprint $table) {
            $table->dropColumn(['score', 'score_factors']);
        });
    }
};
