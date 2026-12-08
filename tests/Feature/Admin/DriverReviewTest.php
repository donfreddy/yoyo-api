<?php

namespace Tests\Feature\Admin;

use App\Enums\DocumentType;
use App\Models\City;
use App\Models\Country;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Notifications\DocumentReviewed;
use App\Notifications\DriverApplicationReviewed;
use App\Services\Driver\DriverReviewService;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

class DriverReviewTest extends AdminTestCase
{
    private Driver $driver;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();

        $country = Country::create(['name' => 'US', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$']);
        $city = City::create(['country_id' => $country->id, 'name' => 'New York', 'latitude' => 40.7, 'longitude' => -74]);
        $type = VehicleType::create(['name' => 'Economy', 'slug' => 'economy', 'service_types' => ['ride']]);

        $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550002222', 'name' => 'Dee Driver']);
        $this->driver = $user->driver()->create(['approval_status' => 'under_review', 'city_id' => $city->id]);
        $this->vehicle = $this->driver->vehicles()->create(['vehicle_type_id' => $type->id, 'make' => 'Toyota', 'model' => 'Prius', 'plate_number' => 'DEE123', 'is_default' => true]);

        foreach (DocumentType::requiredForDriver() as $t) {
            $this->driver->documents()->create(['document_type' => $t, 'file_front' => "d/{$t->value}.png", 'status' => 'pending', 'expires_at' => $t->expires() ? now()->addYear() : null]);
        }
        foreach (DocumentType::requiredForVehicle() as $t) {
            $this->driver->documents()->create(['document_type' => $t, 'vehicle_id' => $this->vehicle->id, 'file_front' => "d/{$t->value}.png", 'status' => 'pending', 'expires_at' => now()->addYear()]);
        }
    }

    private function approveAllDocuments(): void
    {
        $this->driver->documents->each(fn ($d) => $this->post(route('admin.documents.approve', $d))->assertSessionHas('success'));
    }

    public function test_review_pages_render(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.drivers.index'))->assertOk()->assertSee('Dee Driver');
        $this->get(route('admin.drivers.index', ['approval' => 'under_review', 'search' => 'DEE123']))->assertOk()->assertSee('Dee Driver');
        $this->get(route('admin.drivers.show', $this->driver))->assertOk()->assertSee('National ID is not approved.')->assertSee('DEE123');
        $this->get(route('admin.documents.index'))->assertOk()->assertSee('Driving License');
        $this->get(route('admin.drivers.edit', $this->driver))->assertOk();
    }

    public function test_cannot_approve_driver_until_everything_verified(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.drivers.approve', $this->driver))
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionHas('error_details', fn ($details) => count($details) === 7);

        $this->assertSame('under_review', $this->driver->fresh()->approval_status->value);
    }

    public function test_vehicle_needs_approved_documents_first(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.vehicles.approve', $this->vehicle))->assertSessionHas('error');
        $this->assertSame('pending', $this->vehicle->fresh()->status->value);
    }

    public function test_full_approval_flow_notifies_driver(): void
    {
        $admin = $this->actingAsAdmin();

        $this->approveAllDocuments();
        $this->post(route('admin.vehicles.approve', $this->vehicle))->assertSessionHas('success');
        $this->post(route('admin.drivers.approve', $this->driver))->assertSessionHas('success');

        $driver = $this->driver->fresh();
        $this->assertTrue($driver->isApproved());
        $this->assertSame($admin->id, $driver->approved_by);
        Notification::assertSentTo($driver->user, DriverApplicationReviewed::class);
        Notification::assertSentTo($driver->user, DocumentReviewed::class, 6);
        $this->assertDatabaseHas('activity_logs', ['action' => 'approved', 'subject_type' => 'driver', 'subject_id' => $driver->id]);

        // The profile lists every one of these admin actions with the admin's name.
        $this->get(route('admin.drivers.show', $driver))->assertOk()->assertSee("Approved driver #{$driver->id}")->assertSee($admin->name);
    }

    public function test_rejecting_document_requires_reason_and_notifies(): void
    {
        $this->actingAsAdmin();
        $doc = $this->driver->documents()->where('document_type', 'national_id')->first();

        $this->post(route('admin.documents.reject', $doc), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->post(route('admin.documents.reject', $doc), ['reason' => 'Image is blurry'])->assertSessionHas('success');
        $this->assertSame('rejected', $doc->fresh()->status->value);
        $this->assertSame('Image is blurry', $doc->fresh()->rejection_reason);
        Notification::assertSentTo($this->driver->user, DocumentReviewed::class);
    }

    public function test_expired_document_cannot_be_approved(): void
    {
        $this->actingAsAdmin();
        $doc = $this->driver->documents()->where('document_type', 'driving_license')->first();
        $doc->update(['expires_at' => now()->subDay()]);

        $this->post(route('admin.documents.approve', $doc))->assertSessionHas('error');
        $this->assertSame('pending', $doc->fresh()->status->value);
    }

    public function test_an_early_renewal_keeps_the_driver_working_until_it_is_approved(): void
    {
        $admin = $this->actingAsAdmin();
        $license = $this->approvedDriverWithLicenseExpiringSoon();

        $this->actingAsUser($this->driver->user);
        $items = collect($this->api()->getJson('/api/v1/driver/onboarding')->assertOk()->json('data.steps.documents.items'));
        $this->assertTrue($items->firstWhere('type', 'driving_license')['document']['expiring_soon']);
        $renewal = $this->renew($license);

        // The approved copy stays in force while the renewal waits for review.
        $this->assertNotSoftDeleted($license);
        $this->assertSame([], app(DriverReviewService::class)->approvalBlockers($this->driver->fresh()));

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.documents.approve', $renewal))->assertSessionHas('success');
        $this->assertSoftDeleted($license);
        $this->assertSame([], app(DriverReviewService::class)->approvalBlockers($this->driver->fresh()));
    }

    public function test_a_rejected_renewal_leaves_the_current_copy_in_force(): void
    {
        $admin = $this->actingAsAdmin();
        $license = $this->approvedDriverWithLicenseExpiringSoon();
        $this->actingAsUser($this->driver->user);
        $renewal = $this->renew($license);

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.documents.reject', $renewal), ['reason' => 'Photo is blurry'])->assertSessionHas('success');

        $this->assertNotSoftDeleted($license);
        $this->assertSame([], app(DriverReviewService::class)->approvalBlockers($this->driver->fresh()));
    }

    /** Approves everything as the signed-in admin, then moves the licence into the reminder window. */
    private function approvedDriverWithLicenseExpiringSoon(): DriverDocument
    {
        $this->approveAllDocuments();
        $this->post(route('admin.vehicles.approve', $this->vehicle))->assertSessionHas('success');
        $this->post(route('admin.drivers.approve', $this->driver))->assertSessionHas('success');

        $license = $this->driver->documents()->where('document_type', DocumentType::DrivingLicense)->first();
        $license->update(['expires_at' => today()->addDays(10)]);

        return $license;
    }

    /** Uploads a renewed copy from the driver app; returns its id. */
    private function renew(DriverDocument $document): int
    {
        return $this->api()->post("/api/v1/driver/documents/{$document->id}/reupload", [
            'file_front' => UploadedFile::fake()->image('license.jpg'),
            'file_back' => UploadedFile::fake()->image('license_back.jpg'),
            'expires_at' => today()->addYears(5)->toDateString(),
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
    }

    public function test_rejecting_application(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.drivers.reject', $this->driver), ['reason' => 'Documents do not match your name'])->assertSessionHas('success');

        $this->assertSame('rejected', $this->driver->fresh()->approval_status->value);
        Notification::assertSentTo($this->driver->user, DriverApplicationReviewed::class);
    }

    public function test_the_admin_changes_and_removes_the_drivers_profile_photo(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();
        $details = ['name' => 'Dee Driver', 'country_code' => '+1', 'phone' => '5550002222', 'language' => 'en', 'city_id' => $this->driver->city_id];

        $this->get(route('admin.drivers.edit', $this->driver))->assertOk()->assertSee(__('Profile photo'));
        $this->put(route('admin.drivers.update', $this->driver), $details + ['avatar' => UploadedFile::fake()->image('dee.jpg'), 'address' => '4 Elm Rd'])
            ->assertRedirect(route('admin.drivers.show', $this->driver));
        $photo = $this->driver->user->fresh()->avatar;
        Storage::disk('public')->assertExists($photo);
        $this->assertSame('4 Elm Rd', $this->driver->user->fresh()->address);

        $this->put(route('admin.drivers.update', $this->driver), $details + ['remove_avatar' => '1'])->assertRedirect();
        $this->assertNull($this->driver->user->fresh()->avatar);
        Storage::disk('public')->assertMissing($photo);
    }

    public function test_notifications_are_stored_for_in_app_inbox(): void
    {
        Notification::swap(new ChannelManager($this->app)); // real delivery
        $this->actingAsAdmin();
        $doc = $this->driver->documents()->first();

        $this->post(route('admin.documents.reject', $doc), ['reason' => 'Please retake']);

        $stored = $this->driver->user->notifications()->first();
        $this->assertSame('document.rejected', $stored->data['type']);
        $this->assertStringContainsString('Please retake', $stored->data['body']);
    }
}
