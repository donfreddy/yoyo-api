<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// How many people and bags the rider books for (both optional; older rides keep NULL).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->unsignedTinyInteger('passenger_count')->nullable()->after('pickup_note');
            $table->unsignedTinyInteger('luggage_count')->nullable()->after('passenger_count');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['passenger_count', 'luggage_count']);
        });
    }
};
