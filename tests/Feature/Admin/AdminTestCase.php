<?php

namespace Tests\Feature\Admin;

use App\Enums\RideStatus;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Ride;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\AdminRolePermissionSeeder;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // assets aren't needed to test server-side behaviour
        $this->seed([AdminRolePermissionSeeder::class, LanguageSeeder::class]);
    }

    protected function admin(string $role = AdminRole::SUPER_ADMIN, array $attributes = []): Admin
    {
        return Admin::create($attributes + [
            'admin_role_id' => AdminRole::where('slug', $role)->value('id'),
            'name' => ucfirst($role).' Admin',
            'email' => $role.'@test.local',
            'password' => 'secret-pass-1',
            'is_active' => true,
        ]);
    }

    /** A ride by "Rita Rider" for admin pages (no pricing or dispatch involved). */
    protected function createRide(array $attributes = []): Ride
    {
        $rider = User::firstOrCreate(['country_code' => '+1', 'phone' => '5550001234'], ['user_type' => 'rider', 'name' => 'Rita Rider']);
        $type = VehicleType::firstOrCreate(['slug' => 'economy'], ['name' => 'Economy', 'service_types' => ['ride']]);

        return Ride::create($attributes + [
            'rider_id' => $rider->id, 'vehicle_type_id' => $type->id, 'status' => RideStatus::Searching, 'currency' => 'USD',
            'pickup_address' => 'Times Square', 'pickup_lat' => 40.758, 'pickup_lng' => -73.9855, 'drop_address' => 'Wall St', 'drop_lat' => 40.7, 'drop_lng' => -74.0,
            'estimated_fare' => 12.5,
        ]);
    }

    protected function actingAsAdmin(string $role = AdminRole::SUPER_ADMIN): Admin
    {
        $admin = $this->admin($role)->fresh(); // fully loaded, like a real session
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
