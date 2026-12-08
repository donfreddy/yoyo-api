<?php

namespace Tests\Feature\Wallet;

use App\Models\Driver;
use App\Models\PromoCode;
use App\Models\Referral;
use App\Models\User;
use Tests\Feature\Ride\RideTestCase;

class ReferralAndPromoTest extends RideTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->onlineDriver(1);
    }

    public function test_both_riders_are_rewarded_after_the_first_ride_only(): void
    {
        $friend = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5557770000', 'name' => 'Fay']);
        Referral::create(['referrer_id' => $friend->id, 'referred_id' => $this->rider->id, 'referral_code' => $friend->referral_code, 'referrer_reward' => 5, 'referred_reward' => 3, 'status' => 'pending']);

        $this->completeRide($this->driver);
        $this->completeRide($this->driver);

        $this->assertSame(5.0, (float) $friend->fresh()->wallet_balance);
        $this->assertSame(3.0, (float) $this->rider->fresh()->wallet_balance);
        $this->assertSame('completed', Referral::first()->status->value);

        $this->actingAsUser($friend);
        $this->api()->getJson('/api/v1/referrals')->assertOk()
            ->assertJsonPath('data.code', $friend->referral_code)
            ->assertJsonPath('data.total_earned', 5)
            ->assertJsonPath('data.referrals.0.status', 'completed');
    }

    public function test_offers_list_only_codes_the_rider_can_use(): void
    {
        PromoCode::create(['code' => 'WELCOME', 'title' => 'Welcome', 'discount_type' => 'percentage', 'discount_value' => 50, 'first_ride_only' => true, 'usage_limit_per_user' => 1, 'is_active' => true]);
        PromoCode::create(['code' => 'SAVE2', 'title' => 'Save 2', 'discount_type' => 'fixed', 'discount_value' => 2, 'usage_limit_per_user' => 5, 'is_active' => true]);

        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/rider/promo-codes')->assertOk()->assertJsonCount(2, 'data');

        $this->completeRide($this->driver);
        $this->actingAsUser($this->rider);
        $this->api()->getJson('/api/v1/rider/promo-codes')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'SAVE2')->assertJsonPath('data.0.label', '$2.00 off');

        $this->api()->postJson('/api/v1/rider/promo-codes/validate', ['code' => 'welcome'])
            ->assertStatus(422)->assertJsonPath('error_code', 'promo_first_ride_only');
        $this->api()->postJson('/api/v1/rider/promo-codes/validate', ['code' => 'save2'])->assertOk()->assertJsonPath('data.code', 'SAVE2');
    }
}
