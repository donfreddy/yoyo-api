<?php

namespace Tests\Feature\Admin;

use App\Models\City;
use App\Models\Country;
use App\Models\PromoCode;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Zone;

class PromoCodeAdminTest extends AdminTestCase
{
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'welcome20', 'title' => '20% off', 'discount_type' => 'percentage', 'discount_value' => '20', 'max_discount' => '5',
            'min_fare' => '', 'usage_limit' => '', 'usage_limit_per_user' => '1', 'starts_at' => '', 'expires_at' => '', 'is_active' => 1,
        ];
    }

    private function promo(array $attributes = []): PromoCode
    {
        return PromoCode::create($attributes + ['code' => 'SAVE3', 'title' => '$3 off', 'discount_type' => 'fixed', 'discount_value' => 3, 'is_active' => true]);
    }

    public function test_pages_render(): void
    {
        $this->actingAsAdmin();
        $promo = $this->promo();
        $rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550007777', 'name' => 'Rae Rider']);
        $promo->usages()->create(['user_id' => $rider->id, 'discount_amount' => 3]);

        foreach (['all', 'active', 'scheduled', 'expired', 'inactive'] as $status) {
            $this->get(route('admin.promo-codes.index', ['status' => $status]))->assertOk();
        }
        $this->get(route('admin.promo-codes.create'))->assertOk();
        $this->get(route('admin.promo-codes.edit', $promo))->assertOk();
        $this->get(route('admin.promo-codes.show', $promo))->assertOk()->assertSee('Rae Rider')->assertSee(money(3));
    }

    public function test_code_is_created_with_its_targeting(): void
    {
        $this->actingAsAdmin();
        $type = VehicleType::create(['name' => 'Economy', 'slug' => 'economy', 'service_types' => ['ride']]);
        $city = City::create(['country_id' => Country::create(['name' => 'US', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$'])->id, 'name' => 'NYC', 'latitude' => 40.7, 'longitude' => -74]);
        $zone = Zone::create(['city_id' => $city->id, 'name' => 'Midtown', 'coordinates' => [['lat' => 40.7, 'lng' => -74], ['lat' => 40.8, 'lng' => -74], ['lat' => 40.8, 'lng' => -73.9]]]);

        $this->post(route('admin.promo-codes.store'), $this->input(['vehicle_type_ids' => [(string) $type->id], 'zone_ids' => [(string) $zone->id], 'first_ride_only' => 1]))
            ->assertRedirect(route('admin.promo-codes.index'))->assertSessionHasNoErrors();

        $promo = PromoCode::firstWhere('code', 'WELCOME20');
        $this->assertSame([[$type->id], [$zone->id]], [$promo->vehicle_type_ids, $promo->zone_ids]);
        $this->assertSame([5.0, 0.0, true], [$promo->max_discount, $promo->min_fare, $promo->first_ride_only]);
        $this->assertSame('20% off', $promo->discountLabel());
        $this->assertDatabaseHas('activity_logs', ['action' => 'created', 'subject_type' => 'promo_code', 'subject_id' => $promo->id]);

        // Unticking everything means "all"; a fixed discount has no cap.
        $this->put(route('admin.promo-codes.update', $promo), $this->input(['code' => 'WELCOME20', 'discount_type' => 'fixed', 'discount_value' => '4']))->assertSessionHasNoErrors();
        $this->assertSame([null, null, null], [$promo->fresh()->vehicle_type_ids, $promo->fresh()->zone_ids, $promo->fresh()->max_discount]);
    }

    public function test_validation_rules(): void
    {
        $this->actingAsAdmin();
        $this->promo(['code' => 'OLD'])->delete();

        $this->post(route('admin.promo-codes.store'), $this->input(['code' => 'bad code!', 'discount_value' => '150']))->assertSessionHasErrors(['code', 'discount_value']);
        $this->post(route('admin.promo-codes.store'), $this->input(['usage_limit' => '0', 'max_discount' => '0']))->assertSessionHasErrors(['usage_limit', 'max_discount']); // 0 is not "unlimited"
        $this->post(route('admin.promo-codes.store'), $this->input(['code' => 'old']))->assertSessionHasErrors('code'); // deleted codes stay taken
        $this->post(route('admin.promo-codes.store'), $this->input(['starts_at' => '2026-10-10T10:00', 'expires_at' => '2026-10-01T10:00']))->assertSessionHasErrors('expires_at');
        $this->assertSame(0, PromoCode::count());
    }

    public function test_status_tabs_follow_each_codes_state(): void
    {
        $this->actingAsAdmin();
        $this->promo(['code' => 'LIVE']);
        $this->promo(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->promo(['code' => 'GONE', 'expires_at' => now()->subDay()]);
        $this->promo(['code' => 'OFF', 'is_active' => false]);
        $usedUp = $this->promo(['code' => 'EMPTY', 'usage_limit' => 2]);
        $usedUp->forceFill(['used_count' => 2])->save();

        $this->assertSame(['LIVE' => 'active', 'LATER' => 'scheduled', 'GONE' => 'expired', 'OFF' => 'inactive', 'EMPTY' => 'used_up'],
            PromoCode::all()->mapWithKeys(fn (PromoCode $promo) => [$promo->code => $promo->state()])->all());
        $this->get(route('admin.promo-codes.index', ['status' => 'active']))->assertSee('LIVE')->assertDontSee('LATER')->assertDontSee('EMPTY');
        $this->get(route('admin.promo-codes.index', ['status' => 'scheduled']))->assertSee('LATER')->assertDontSee('LIVE');
        $this->get(route('admin.promo-codes.index', ['status' => 'expired']))->assertSee('GONE')->assertDontSee('LIVE');
        $this->get(route('admin.promo-codes.index', ['status' => 'inactive']))->assertSee('OFF')->assertDontSee('LIVE');
    }

    public function test_deleting_keeps_the_code_reserved(): void
    {
        $this->actingAsAdmin();
        $promo = $this->promo();

        $this->delete(route('admin.promo-codes.destroy', $promo))->assertSessionHas('success');

        $this->assertSoftDeleted($promo);
        $this->post(route('admin.promo-codes.store'), $this->input(['code' => 'save3']))->assertSessionHasErrors('code');
    }

    public function test_finance_manages_codes_and_support_cannot(): void
    {
        $this->actingAsAdmin('finance');
        $this->get(route('admin.promo-codes.index'))->assertOk();

        $this->actingAsAdmin('support');
        $this->get(route('admin.promo-codes.index'))->assertForbidden();
        $this->post(route('admin.promo-codes.store'), $this->input())->assertForbidden();
    }
}
