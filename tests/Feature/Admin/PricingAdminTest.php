<?php

namespace Tests\Feature\Admin;

use App\Models\AdminRole;
use App\Models\FarePlan;
use App\Models\Permission;
use App\Models\SurgeSetting;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PricingAdminTest extends AdminTestCase
{
    private VehicleType $type;

    private array $planData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->type = VehicleType::create(['name' => 'Economy', 'slug' => 'economy', 'service_types' => ['ride', 'rental']]);
        $this->planData = [
            'vehicle_type_id' => $this->type->id, 'zone_id' => '', 'service_type' => 'ride',
            'base_fare' => 2.5, 'base_distance_km' => 1, 'per_km' => 1.1, 'per_minute' => 0.2, 'minimum_fare' => 6,
            'booking_fee' => 1, 'tax_percent' => 5, 'cancellation_fee' => 3, 'free_cancellation_minutes' => 2,
            'free_waiting_minutes' => 3, 'waiting_charge_per_minute' => 0.2, 'commission_type' => 'percentage', 'commission_value' => 20, 'is_active' => 1,
        ];
    }

    public function test_pages_render(): void
    {
        $this->actingAsAdmin();
        $plan = FarePlan::create(array_merge($this->planData, ['zone_id' => null]));
        $rule = SurgeSetting::create(['name' => 'Rush', 'type' => 'peak_hour', 'multiplier' => 1.5, 'days_of_week' => [1], 'start_time' => '08:00:00', 'end_time' => '09:00:00']);

        foreach ([
            route('admin.vehicle-types.index'), route('admin.vehicle-types.create'), route('admin.vehicle-types.edit', $this->type),
            route('admin.fare-plans.index'), route('admin.fare-plans.create'), route('admin.fare-plans.edit', $plan),
            route('admin.surge.index'), route('admin.surge.create'), route('admin.surge.edit', $rule),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_create_vehicle_type_with_icon_and_map_marker(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();

        $this->post(route('admin.vehicle-types.store'), [
            'name' => 'Bike Taxi', 'capacity' => 1, 'service_types' => ['ride'], 'is_active' => 1,
            'icon' => UploadedFile::fake()->image('bike.png', 64, 64),
            'map_icon' => UploadedFile::fake()->image('bike-top.png', 72, 144),
        ])->assertRedirect();

        $type = VehicleType::firstWhere('slug', 'bike-taxi');
        $this->assertNotNull($type);
        Storage::disk('public')->assertExists($type->icon);
        Storage::disk('public')->assertExists($type->map_icon);
        $this->get(route('admin.vehicle-types.edit', $type))->assertOk()->assertSee(__('Map marker (PNG, WebP)'));
    }

    public function test_vehicle_type_in_use_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $driver = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5551112222'])->driver()->create(['approval_status' => 'pending']);
        $driver->vehicles()->create(['vehicle_type_id' => $this->type->id, 'make' => 'A', 'model' => 'B', 'plate_number' => 'X1']);

        $this->delete(route('admin.vehicle-types.destroy', $this->type))->assertSessionHas('error');
        $this->assertNotSoftDeleted($this->type);
    }

    public function test_create_default_fare_plan_and_block_duplicates(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.fare-plans.store'), $this->planData)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('fare_plans', ['vehicle_type_id' => $this->type->id, 'zone_id' => null, 'per_km' => 1.1]);

        // A second DEFAULT plan (NULL zone) must be rejected even though MySQL's unique index allows it.
        $this->post(route('admin.fare-plans.store'), $this->planData)->assertSessionHasErrors('zone_id');
        $this->assertSame(1, FarePlan::count());
    }

    public function test_rental_plan_requires_packages_and_normalises_them(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.fare-plans.store'), ['service_type' => 'rental', 'rental_packages' => []] + $this->planData)
            ->assertSessionHasErrors('rental_packages');

        $this->post(route('admin.fare-plans.store'), ['service_type' => 'rental', 'rental_packages' => [
            ['hours' => '4', 'km' => '40', 'price' => '80', 'extra_km' => '1.5', 'extra_minute' => '0.25'],
            ['hours' => '1', 'km' => '10', 'price' => '25', 'extra_km' => '1.5', 'extra_minute' => '0.25'],
            ['hours' => '', 'km' => '', 'price' => '', 'extra_km' => '', 'extra_minute' => ''], // blank row ignored
        ]] + $this->planData)->assertSessionHasNoErrors();

        $packages = FarePlan::firstWhere('service_type', 'rental')->rental_packages;
        $this->assertSame([1, 4], array_column($packages, 'hours')); // sorted, ints
        $this->assertEquals(25, $packages[0]['price']);
    }

    public function test_update_is_audited_and_simulator_uses_saved_plan(): void
    {
        $this->actingAsAdmin();
        $plan = FarePlan::create(array_merge($this->planData, ['zone_id' => null]));

        $this->put(route('admin.fare-plans.update', $plan), array_merge($this->planData, ['per_km' => 2]))->assertSessionHas('success');
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'subject_type' => 'fare_plan', 'subject_id' => $plan->id]);

        // 2.5 + (8 − 1) × 2 + 20 × 0.2 = 20.50 ; + 1 = 21.50 ; tax 5% = 1.08 → 22.58
        $this->postJson(route('admin.fare-plans.simulate', $plan), ['distance_km' => 8, 'duration_min' => 20])
            ->assertOk()->assertJsonPath('rider.total', 22.58)->assertJsonPath('commission', 4.1);
    }

    public function test_surge_rule_validation_and_create(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.surge.store'), ['name' => 'Bad', 'type' => 'peak_hour', 'multiplier' => 1.5])->assertSessionHasErrors(['days_of_week', 'start_time', 'end_time']);
        $this->post(route('admin.surge.store'), ['name' => 'Too high', 'type' => 'demand', 'multiplier' => 9, 'demand_ratio' => 2])->assertSessionHasErrors('multiplier');

        $this->post(route('admin.surge.store'), [
            'name' => 'Friday night', 'type' => 'peak_hour', 'multiplier' => 1.4, 'days_of_week' => ['5'],
            'start_time' => '22:00', 'end_time' => '02:00', 'demand_ratio' => '3', 'is_active' => 1,
        ])->assertRedirect(route('admin.surge.index'));

        $rule = SurgeSetting::firstWhere('name', 'Friday night');
        $this->assertSame([5], $rule->days_of_week);
        $this->assertSame('22:00:00', $rule->start_time);
        $this->assertNull($rule->demand_ratio); // irrelevant fields are not stored
    }

    public function test_support_role_cannot_touch_pricing(): void
    {
        $this->actingAsAdmin('support');

        $this->get(route('admin.fare-plans.index'))->assertForbidden();
        $this->post(route('admin.surge.store'), [])->assertForbidden();
    }

    public function test_finance_can_view_but_not_edit_fare_plans(): void
    {
        $plan = FarePlan::create(array_merge($this->planData, ['zone_id' => null]));
        // Grant finance read-only pricing access for this test.
        $role = AdminRole::firstWhere('slug', 'finance');
        $role->permissions()->attach(Permission::firstWhere('slug', 'pricing.view'));
        $role->flushPermissionCache();
        $this->actingAsAdmin('finance');

        $this->get(route('admin.fare-plans.edit', $plan))->assertOk()->assertDontSee('Save changes');
        $this->put(route('admin.fare-plans.update', $plan), $this->planData)->assertForbidden();
    }
}
