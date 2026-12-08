<?php

namespace Tests\Feature\Driver;

use App\Enums\DriverApprovalStatus;
use App\Enums\VehicleStatus;
use App\Models\City;
use App\Models\Country;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Driver $driver;

    private City $city;

    private VehicleType $economy;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $country = Country::create(['name' => 'United States', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$']);
        $this->city = City::create(['country_id' => $country->id, 'name' => 'New York', 'latitude' => 40.7, 'longitude' => -74]);
        $this->economy = VehicleType::create(['name' => 'Economy', 'slug' => 'economy', 'service_types' => ['ride']]);

        $this->user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550000002', 'phone_verified_at' => now()]);
        $this->driver = $this->user->driver()->create(['approval_status' => DriverApprovalStatus::Pending]);
        $this->actingAsUser($this->user);
    }

    private function completeProfile(): void
    {
        $this->api()->post('/api/v1/driver/onboarding/profile', [
            'name' => 'Sam Park', 'city_id' => $this->city->id, 'date_of_birth' => '1990-05-01', 'address' => '7 Pine Ave',
            'avatar' => UploadedFile::fake()->image('me.jpg'),
        ])->assertOk()->assertJsonPath('data.steps.profile.complete', true);
        $this->assertSame('7 Pine Ave', $this->user->fresh()->address);
        $this->assertNotNull($this->user->fresh()->avatar);
    }

    private function uploadPersonalDocs(): void
    {
        foreach (['profile_photo' => false, 'national_id' => true, 'driving_license' => true] as $type => $back) {
            $this->api()->post('/api/v1/driver/documents', array_filter([
                'document_type' => $type,
                'file_front' => UploadedFile::fake()->image("{$type}.jpg"),
                'file_back' => $back ? UploadedFile::fake()->image("{$type}_back.jpg") : null,
                'expires_at' => $type === 'driving_license' ? now()->addYears(3)->toDateString() : null,
            ]))->assertCreated();
        }
    }

    private function addVehicleWithDocs(): int
    {
        $vehicleId = $this->api()->post('/api/v1/driver/vehicles', [
            'vehicle_type_id' => $this->economy->id, 'make' => 'Toyota', 'model' => 'Corolla',
            'year' => 2022, 'color' => 'White', 'plate_number' => 'abc-123',
        ])->assertCreated()->assertJsonPath('data.plate_number', 'ABC123')->assertJsonPath('data.is_default', true)->json('data.id');

        foreach (['vehicle_registration', 'insurance', 'fitness_certificate'] as $type) {
            $this->api()->post('/api/v1/driver/documents', [
                'document_type' => $type, 'vehicle_id' => $vehicleId,
                'file_front' => UploadedFile::fake()->create("{$type}.pdf", 200, 'application/pdf'),
                'expires_at' => now()->addYear()->toDateString(),
            ])->assertCreated();
        }

        return $vehicleId;
    }

    public function test_full_onboarding_journey(): void
    {
        $this->api()->getJson('/api/v1/driver/onboarding')
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'pending')
            ->assertJsonPath('data.can_submit', false)
            ->assertJsonCount(3, 'data.steps.documents.items');

        $this->completeProfile();
        $this->uploadPersonalDocs();
        $this->addVehicleWithDocs();

        $this->api()->getJson('/api/v1/driver/onboarding')
            ->assertJsonPath('data.steps.documents.complete', true)
            ->assertJsonPath('data.steps.vehicle.complete', true)
            ->assertJsonPath('data.can_submit', true);

        $this->api()->postJson('/api/v1/driver/onboarding/submit')
            ->assertOk()->assertJsonPath('data.approval_status', 'under_review');

        $this->api()->postJson('/api/v1/driver/onboarding/submit')
            ->assertStatus(409)->assertJsonPath('error_code', 'already_submitted');

        $this->assertDatabaseHas('activity_logs', ['action' => 'submitted']);
        $this->assertSame($this->driver->fresh()->current_vehicle_id, Vehicle::first()->id);
    }

    public function test_incomplete_application_cannot_be_submitted(): void
    {
        $this->completeProfile();

        $this->api()->postJson('/api/v1/driver/onboarding/submit')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'onboarding_incomplete')
            ->assertJsonPath('data.onboarding.steps.documents.complete', false);
    }

    public function test_drivers_must_be_adults(): void
    {
        $this->api()->postJson('/api/v1/driver/onboarding/profile', [
            'name' => 'Kid', 'city_id' => $this->city->id, 'date_of_birth' => now()->subYears(17)->toDateString(),
        ])->assertJsonValidationErrors('date_of_birth');
    }

    public function test_documents_are_private_with_signed_urls(): void
    {
        $this->uploadPersonalDocs();
        $doc = $this->driver->documents()->first();

        Storage::disk('local')->assertExists($doc->file_front);
        Storage::disk('public')->assertMissing($doc->file_front);

        // Storage::fake() replaces temporaryUrl() with a stub ("?expiration="); the real
        // local disk returns a Laravel signed URL. Either way it must be temporary.
        $url = $this->api()->getJson("/api/v1/driver/documents/{$doc->id}")->json('data.file_front_url');
        $this->assertStringContainsString('expiration=', $url);
        $this->assertStringNotContainsString('/storage/', $url);
    }

    public function test_document_validation_rules(): void
    {
        // Licence needs back side + future expiry.
        $this->api()->post('/api/v1/driver/documents', [
            'document_type' => 'driving_license',
            'file_front' => UploadedFile::fake()->image('l.jpg'),
            'expires_at' => now()->subDay()->toDateString(),
        ])->assertJsonValidationErrors(['file_back', 'expires_at']);

        // Vehicle docs need one of MY vehicles.
        $other = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550000003'])
            ->driver()->create(['approval_status' => 'pending']);
        $foreignVehicle = $other->vehicles()->create(['vehicle_type_id' => $this->economy->id, 'make' => 'X', 'model' => 'Y', 'plate_number' => 'ZZZ999']);

        $this->api()->post('/api/v1/driver/documents', [
            'document_type' => 'insurance', 'vehicle_id' => $foreignVehicle->id,
            'file_front' => UploadedFile::fake()->image('i.jpg'), 'expires_at' => now()->addYear()->toDateString(),
        ])->assertJsonValidationErrors('vehicle_id');

        // Executables are rejected.
        $this->api()->post('/api/v1/driver/documents', [
            'document_type' => 'profile_photo', 'file_front' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
        ])->assertJsonValidationErrors('file_front');
    }

    public function test_reupload_replaces_rejected_document_and_keeps_history(): void
    {
        $this->uploadPersonalDocs();
        $doc = $this->driver->documents()->where('document_type', 'national_id')->first();
        $doc->update(['status' => 'rejected', 'rejection_reason' => 'Blurry photo']);

        $newId = $this->api()->post("/api/v1/driver/documents/{$doc->id}/reupload", [
            'file_front' => UploadedFile::fake()->image('id.jpg'),
            'file_back' => UploadedFile::fake()->image('id_back.jpg'),
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->assertNotSame($doc->id, $newId);
        $this->assertSoftDeleted($doc);
    }

    public function test_cannot_see_other_drivers_documents_or_vehicles(): void
    {
        $other = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550000003'])
            ->driver()->create(['approval_status' => 'pending']);
        $doc = $other->documents()->create(['document_type' => 'national_id', 'file_front' => 'x.jpg', 'status' => 'pending']);
        $vehicle = $other->vehicles()->create(['vehicle_type_id' => $this->economy->id, 'make' => 'X', 'model' => 'Y', 'plate_number' => 'ZZZ999']);

        $this->api()->getJson("/api/v1/driver/documents/{$doc->id}")->assertNotFound();
        $this->api()->getJson("/api/v1/driver/vehicles/{$vehicle->id}")->assertNotFound();
        $this->api()->deleteJson("/api/v1/driver/vehicles/{$vehicle->id}")->assertNotFound();
    }

    public function test_duplicate_plate_is_rejected_regardless_of_formatting(): void
    {
        $this->addVehicleWithDocs();

        $this->api()->postJson('/api/v1/driver/vehicles', [
            'vehicle_type_id' => $this->economy->id, 'make' => 'Honda', 'model' => 'Civic',
            'year' => 2021, 'color' => 'Blue', 'plate_number' => 'ABC 123',
        ])->assertJsonValidationErrors('plate_number');
    }

    public function test_editing_approved_vehicle_identity_requires_review(): void
    {
        $id = $this->addVehicleWithDocs();
        Vehicle::find($id)->update(['status' => VehicleStatus::Approved]);

        $this->api()->putJson("/api/v1/driver/vehicles/{$id}", ['color' => 'Black'])->assertJsonPath('data.status', 'approved');
        $this->api()->putJson("/api/v1/driver/vehicles/{$id}", ['plate_number' => 'NEW777'])->assertJsonPath('data.status', 'pending');
    }

    public function test_switching_default_vehicle(): void
    {
        $first = $this->addVehicleWithDocs();
        $second = $this->api()->postJson('/api/v1/driver/vehicles', [
            'vehicle_type_id' => $this->economy->id, 'make' => 'Honda', 'model' => 'Civic', 'year' => 2021, 'color' => 'Blue', 'plate_number' => 'XYZ789',
        ])->assertJsonPath('data.is_default', false)->json('data.id');

        $this->api()->postJson("/api/v1/driver/vehicles/{$second}/default")->assertOk()->assertJsonPath('data.is_default', true);
        $this->assertFalse(Vehicle::find($first)->is_default);
        $this->assertSame($second, $this->driver->fresh()->current_vehicle_id);
        // Exactly one active vehicle at any time.
        $this->assertSame(1, $this->driver->vehicles()->where('is_default', true)->count());

        // Approved drivers may only switch to approved vehicles.
        $this->driver->update(['approval_status' => DriverApprovalStatus::Approved]);
        $this->api()->postJson("/api/v1/driver/vehicles/{$first}/default")->assertStatus(409)->assertJsonPath('error_code', 'vehicle_not_approved');
    }

    public function test_cannot_switch_default_vehicle_during_a_trip(): void
    {
        $first = $this->addVehicleWithDocs();
        $second = $this->driver->vehicles()->create([
            'vehicle_type_id' => $this->economy->id, 'make' => 'Honda', 'model' => 'Civic', 'plate_number' => 'XYZ789', 'status' => VehicleStatus::Approved,
        ]);
        Vehicle::find($first)->update(['status' => VehicleStatus::Approved]);
        $this->driver->update(['approval_status' => DriverApprovalStatus::Approved, 'is_on_trip' => true]);

        $this->api()->postJson("/api/v1/driver/vehicles/{$second->id}/default")->assertStatus(409)->assertJsonPath('error_code', 'on_trip');
        $this->assertSame($first, $this->driver->fresh()->current_vehicle_id);
        $this->assertFalse($second->fresh()->is_default);
    }

    public function test_deleting_default_vehicle_promotes_another(): void
    {
        $first = $this->addVehicleWithDocs();
        $second = $this->api()->postJson('/api/v1/driver/vehicles', [
            'vehicle_type_id' => $this->economy->id, 'make' => 'Honda', 'model' => 'Civic', 'year' => 2021, 'color' => 'Blue', 'plate_number' => 'XYZ789',
        ])->json('data.id');

        $this->api()->deleteJson("/api/v1/driver/vehicles/{$first}")->assertOk();

        $this->assertTrue(Vehicle::find($second)->is_default);
        $this->assertSame($second, $this->driver->fresh()->current_vehicle_id);
        $this->assertSame(0, $this->driver->documents()->where('vehicle_id', $first)->count());
    }

    public function test_unapproved_driver_cannot_reach_trip_endpoints(): void
    {
        $this->api()->getJson('/api/v1/driver/home')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'driver_not_approved')
            ->assertJsonPath('data.approval_status', 'pending');
    }

    public function test_driver_login_revokes_other_devices(): void
    {
        $this->user->createToken('old-phone');
        $this->app['auth']->forgetGuards();

        $code = $this->api()->postJson('/api/v1/auth/otp/send', ['country_code' => '+1', 'phone' => '5550000002'])->json('data.debug_code');
        $this->api()->postJson('/api/v1/auth/otp/verify', ['country_code' => '+1', 'phone' => '5550000002', 'code' => $code, 'user_type' => 'driver'])->assertOk();

        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_document_requirements_endpoint(): void
    {
        $this->api()->getJson('/api/v1/driver/documents/requirements')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonFragment(['type' => 'insurance', 'scope' => 'vehicle', 'requires_expiry' => true]);
    }
}
