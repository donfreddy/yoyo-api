<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `translations` JSON is keyed by locale: {"ar": {"title": "...", "content": "..."}}.
 * Default-language values live in the regular columns, so untranslated rows still render.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('native_name')->nullable();
            $table->string('code', 10)->unique();                 // en, ar, es...
            $table->string('direction', 3)->default('ltr');       // ltr | rtl
            $table->string('flag')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();                     // about-us, terms, privacy-policy
            $table->string('title');
            $table->longText('content');
            $table->json('translations')->nullable();
            $table->string('app', 10)->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 50)->default('general');
            $table->string('question');
            $table->text('answer');
            $table->json('translations')->nullable();
            $table->string('app', 10)->default('both');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('image');
            $table->string('action_type', 20)->nullable();        // url | promo | screen
            $table->string('action_value')->nullable();
            $table->string('app', 10)->default('rider');
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('languages');
    }
};
