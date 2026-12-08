<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zone polygons are JSON rather than spatial types so the schema stays portable (incl. SQLite).
 * The indexed bbox columns pre-filter candidates before an exact point-in-polygon test in PHP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('iso2', 2)->unique();
            $table->char('iso3', 3)->nullable();
            $table->string('phone_code', 8);
            $table->string('currency_code', 3);
            $table->string('currency_symbol', 8);
            $table->string('timezone', 64)->nullable();
            $table->string('flag')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('timezone', 64)->nullable();           // Falls back to country timezone
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('coordinates');                          // Polygon: [{"lat":..,"lng":..}, ...]
            $table->decimal('min_lat', 10, 7);
            $table->decimal('max_lat', 10, 7);
            $table->decimal('min_lng', 10, 7);
            $table->decimal('max_lng', 10, 7);
            $table->boolean('is_airport')->default(false);        // Enables airport pickup/drop rules
            $table->unsignedSmallInteger('priority')->default(0); // Higher wins when zones overlap (e.g. airport inside city)
            $table->json('settings')->nullable();                 // Per-zone overrides: dispatch radius, timeouts, etc.
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'min_lat', 'max_lat', 'min_lng', 'max_lng'], 'zones_bbox_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zones');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('countries');
    }
};
