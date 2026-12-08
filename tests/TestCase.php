<?php

namespace Tests;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Settings are memoised in-process; start every test from a clean slate
        // so values fall back to config() unless a test writes them.
        Setting::flushCache();

        // Never use the developer's real Firebase key (uploaded to private storage or FIREBASE_CREDENTIALS).
        Storage::fake('local');

        config([
            // The log provider returns the code as debug_code only in debug mode, which .env.example switches off.
            'app.debug' => true,
            'ridex.auth.otp_provider' => 'log',
            'ridex.auth.demo_mode' => false,
            'ridex.auth.otp_length' => 6,
            'ridex.auth.otp_max_attempts' => 5,
            'ridex.auth.driver_single_device' => true,
            'ridex.referral.enabled' => true,
            'services.firebase.credentials' => null,
        ]);
    }

    /** Authenticate as a user re-read from the DB (all columns loaded, like a real request). */
    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user->fresh());

        return $this;
    }

    /** Standard JSON headers the apps send. */
    protected function api(): static
    {
        return $this->withHeaders(['Accept' => 'application/json']);
    }
}
