<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Key-value settings read through the cached setting() helper (e.g. dispatch.search_radius_km).
         * `is_public` settings are exposed to the mobile apps via /api/v1/config.
         */
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 50)->index();                 // branding | general | dispatch | payment ...
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->string('type', 20)->default('string');        // string | integer | float | boolean | json | file
            $table->boolean('is_public')->default(false);
            $table->boolean('is_encrypted')->default(false);      // API secrets are encrypted at rest
            $table->timestamps();
        });

        // Audit trail of admin (and important system) actions.
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('causer');                     // Admin / User / null = system
            $table->nullableMorphs('subject');                    // The affected model
            $table->string('action', 50)->index();                // created | updated | approved | login ...
            $table->string('description');
            $table->json('properties')->nullable();               // {"old":{...},"new":{...}}
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('settings');
    }
};
