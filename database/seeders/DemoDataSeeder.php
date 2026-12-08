<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\TransactionSource;
use App\Models\Driver;
use App\Models\EmergencyContact;
use App\Models\SavedPlace;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\Zone;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo logins: rider +1 5550000001, approved driver +1 5550000002, under-review driver +1 5550000003.
 * With RIDEX_DEMO_MODE=true the OTP is always RIDEX_DEMO_OTP (default 123456).
 */
class DemoDataSeeder extends Seeder
{
    private const DEMO_WALLET_CREDIT = 50;

    public function run(): void
    {
        $rider = User::updateOrCreate(
            ['phone' => '5550000001', 'user_type' => 'rider'],
            ['name' => 'Demo Rider', 'email' => 'rider@ridex.test', 'country_code' => '+1',
                'phone_verified_at' => now(), 'status' => 'active', 'language' => 'en']
        );
        // Through the wallet so the ledger explains the balance; only on the first seed.
        if (! $rider->walletTransactions()->exists()) {
            app(WalletService::class)->credit($rider, self::DEMO_WALLET_CREDIT, TransactionSource::Promo, description: 'Welcome credit');
        }

        SavedPlace::updateOrCreate(['user_id' => $rider->id, 'label' => 'home'], [
            'name' => 'Home', 'address' => '350 5th Ave, New York, NY 10118', 'lat' => 40.7484, 'lng' => -73.9857,
        ]);
        SavedPlace::updateOrCreate(['user_id' => $rider->id, 'label' => 'work'], [
            'name' => 'Office', 'address' => '11 Wall St, New York, NY 10005', 'lat' => 40.7069, 'lng' => -74.0113,
        ]);
        EmergencyContact::updateOrCreate(['user_id' => $rider->id, 'phone' => '5550000099'], [
            'name' => 'Jane Doe', 'country_code' => '+1', 'relationship' => 'Sister', 'auto_share_trips' => false,
        ]);

        $driverUser = User::updateOrCreate(
            ['phone' => '5550000002', 'user_type' => 'driver'],
            ['name' => 'Demo Driver', 'email' => 'driver@ridex.test', 'country_code' => '+1',
                'phone_verified_at' => now(), 'status' => 'active', 'language' => 'en']
        );
        $driverUser->forceFill(['rating' => 4.9, 'total_ratings' => 128])->save();

        $manhattan = Zone::where('name', 'Manhattan')->first();

        $driver = Driver::updateOrCreate(['user_id' => $driverUser->id], [
            'city_id' => $manhattan?->city_id,
            'zone_id' => $manhattan?->id,
            'approval_status' => 'approved',
            'approved_at' => now(),
            'is_online' => true,
            'is_on_trip' => false,
            'current_lat' => 40.7505,
            'current_lng' => -73.9934,
            'heading' => 90,
            'location_updated_at' => now(),
        ]);
        $driver->forceFill(['total_trips' => 342, 'total_requests' => 400, 'accepted_requests' => 372, 'total_earnings' => 5230.75])->save();

        $vehicle = Vehicle::updateOrCreate(['plate_number' => 'RDX-1001'], [
            'driver_id' => $driver->id,
            'vehicle_type_id' => VehicleType::where('slug', 'economy')->value('id'),
            'make' => 'Toyota', 'model' => 'Corolla', 'year' => 2022, 'color' => 'White', 'seats' => 4,
            'is_default' => true, 'status' => 'approved',
        ]);
        $driver->update(['current_vehicle_id' => $vehicle->id]);

        $this->seedDocuments($driver, $vehicle, 'approved');

        $this->seedDriverAwaitingReview($manhattan?->city_id);
    }

    /** A complete application waiting for the admin – showcases the KYC review screens. */
    private function seedDriverAwaitingReview(?int $cityId): void
    {
        $user = User::updateOrCreate(
            ['phone' => '5550000003', 'user_type' => 'driver'],
            ['name' => 'Alex Morgan', 'email' => 'alex@ridex.test', 'country_code' => '+1', 'gender' => 'male',
                'date_of_birth' => '1991-04-12', 'phone_verified_at' => now(), 'status' => 'active', 'language' => 'en']
        );

        $driver = Driver::updateOrCreate(['user_id' => $user->id], ['city_id' => $cityId, 'approval_status' => 'under_review']);

        $vehicle = Vehicle::updateOrCreate(['plate_number' => 'RDX2002'], [
            'driver_id' => $driver->id,
            'vehicle_type_id' => VehicleType::where('slug', 'comfort')->value('id'),
            'make' => 'Honda', 'model' => 'Accord', 'year' => 2023, 'color' => 'Black', 'seats' => 4,
            'is_default' => true, 'status' => 'pending',
        ]);
        $driver->update(['current_vehicle_id' => $vehicle->id]);

        $this->seedDocuments($driver, $vehicle, 'pending');
    }

    /** Every required KYC document for $driver and $vehicle, with generated sample images, in $status. */
    private function seedDocuments(Driver $driver, Vehicle $vehicle, string $status): void
    {
        $holder = $driver->user->name;
        $upload = fn (DocumentType $type, string $side) => $this->sampleImage("driver-documents/{$driver->id}/{$type->value}-{$side}.png", $type->label(), $side, $holder);
        $review = $status === 'approved'
            ? ['reviewed_at' => now()]
            : ['reviewed_at' => null, 'reviewed_by' => null, 'rejection_reason' => null];

        foreach (DocumentType::requiredForDriver() as $type) {
            $driver->documents()->updateOrCreate(['document_type' => $type, 'vehicle_id' => null], [
                'document_number' => $type === DocumentType::ProfilePhoto ? null : strtoupper(substr($type->value, 0, 2)).'-'.random_int(100000, 999999),
                'file_front' => $upload($type, 'front'),
                'file_back' => $type->hasBackSide() ? $upload($type, 'back') : null,
                'expires_at' => $type->expires() ? now()->addYears(3) : null,
                'status' => $status,
            ] + $review);
        }
        foreach (DocumentType::requiredForVehicle() as $type) {
            $driver->documents()->updateOrCreate(['document_type' => $type, 'vehicle_id' => $vehicle->id], [
                'file_front' => $upload($type, 'front'),
                'expires_at' => now()->addYear(),
                'status' => $status,
            ] + $review);
        }
    }

    /**
     * Writes a labelled placeholder "document" image to the private disk.
     * Uses GD when available; otherwise a 1x1 PNG so seeding never fails.
     */
    private function sampleImage(string $path, string $label, string $side, string $holder): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(640, 400);
            imagefill($img, 0, 0, imagecolorallocate($img, 226, 232, 240));
            imagefilledrectangle($img, 0, 0, 640, 70, imagecolorallocate($img, 15, 157, 88));
            $dark = imagecolorallocate($img, 30, 41, 59);
            $white = imagecolorallocate($img, 255, 255, 255);
            imagestring($img, 5, 24, 26, strtoupper($label).' ('.strtoupper($side).')', $white);
            imagefilledrectangle($img, 24, 100, 184, 300, imagecolorallocate($img, 148, 163, 184));
            foreach ([110 => 'NAME: '.strtoupper($holder), 150 => 'NO: SAMPLE-000000', 190 => 'ISSUED: 2024-01-01', 230 => 'VALID: 2029-01-01'] as $y => $text) {
                imagestring($img, 4, 210, $y, $text, $dark);
            }
            imagestring($img, 5, 210, 330, 'DEMO DOCUMENT - NOT VALID', imagecolorallocate($img, 220, 38, 38));
            ob_start();
            imagepng($img);
            $png = ob_get_clean();
        }

        Storage::disk(config('ridex.uploads.private_disk'))->put($path, $png);

        return $path;
    }
}
