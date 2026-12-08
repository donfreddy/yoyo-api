<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A top-down, nose-up image the apps show on their maps for drivers of this type, turned to their heading. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_types', function (Blueprint $table) {
            $table->string('map_icon')->nullable()->after('icon');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_types', fn (Blueprint $table) => $table->dropColumn('map_icon'));
    }
};
