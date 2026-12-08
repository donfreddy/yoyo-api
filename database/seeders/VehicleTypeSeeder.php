<?php

namespace Database\Seeders;

use App\Models\FarePlan;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Vehicle categories with a default (all-zones) fare plan for each service.
 * Amounts are in the platform currency; tune them in Admin → Pricing.
 */
class VehicleTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            // slug => [name, description, capacity, services, ride fare plan]
            'moto' => ['Moto', 'Beat the traffic on a motorbike', 1, ['ride'],
                ['base_fare' => 1.00, 'per_km' => 0.50, 'per_minute' => 0.08, 'minimum_fare' => 2.50, 'booking_fee' => 0.25, 'commission_value' => 15]],
            'economy' => ['Economy', 'Affordable everyday rides', 4, ['ride', 'rental', 'outstation'],
                ['base_fare' => 2.50, 'per_km' => 1.10, 'per_minute' => 0.20, 'minimum_fare' => 6.00, 'booking_fee' => 1.00, 'commission_value' => 20]],
            'comfort' => ['Comfort', 'Newer cars with extra legroom', 4, ['ride', 'rental', 'outstation'],
                ['base_fare' => 3.50, 'per_km' => 1.45, 'per_minute' => 0.28, 'minimum_fare' => 8.00, 'booking_fee' => 1.25, 'commission_value' => 20]],
            'xl' => ['XL', 'Affordable rides for groups up to 6', 6, ['ride', 'rental', 'outstation'],
                ['base_fare' => 4.50, 'per_km' => 1.90, 'per_minute' => 0.35, 'minimum_fare' => 10.00, 'booking_fee' => 1.50, 'commission_value' => 20]],
            'premium' => ['Premium', 'Luxury cars with top-rated drivers', 4, ['ride', 'rental', 'outstation'],
                ['base_fare' => 7.00, 'per_km' => 2.75, 'per_minute' => 0.50, 'minimum_fare' => 15.00, 'booking_fee' => 2.00, 'commission_value' => 25]],
        ];

        $sort = 0;
        foreach ($types as $slug => [$name, $description, $capacity, $services, $fare]) {
            $type = VehicleType::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'capacity' => $capacity,
                'service_types' => $services,
                'icon' => $this->bundledImage("{$slug}.png"),
                'map_icon' => $this->bundledImage("map/{$slug}.png"),
                'sort_order' => $sort++,
                'is_active' => true,
            ]);

            $common = [
                'tax_percent' => 5,
                'free_waiting_minutes' => 3,
                'waiting_charge_per_minute' => round($fare['per_minute'], 2),
                'cancellation_fee' => round($fare['minimum_fare'] / 2, 2),
                'free_cancellation_minutes' => 2,
                'commission_type' => 'percentage',
                'is_active' => true,
            ];

            FarePlan::updateOrCreate(
                ['vehicle_type_id' => $type->id, 'zone_id' => null, 'service_type' => 'ride'],
                $fare + $common + ['base_distance_km' => 1]
            );

            if (in_array('rental', $services, true)) {
                $hourly = $fare['per_minute'] * 60 + $fare['per_km'] * 10;
                FarePlan::updateOrCreate(
                    ['vehicle_type_id' => $type->id, 'zone_id' => null, 'service_type' => 'rental'],
                    $common + [
                        'base_fare' => 0, 'per_km' => $fare['per_km'], 'per_minute' => $fare['per_minute'],
                        'minimum_fare' => round($hourly, 2), 'booking_fee' => $fare['booking_fee'],
                        'commission_value' => $fare['commission_value'],
                        'rental_packages' => collect([1, 2, 4, 8])->map(fn (int $h) => [
                            'hours' => $h,
                            'km' => $h * 10,
                            'price' => round($hourly * $h * ($h >= 4 ? 0.9 : 1), 2), // 10% off longer packages
                            'extra_km' => $fare['per_km'],
                            'extra_minute' => $fare['per_minute'],
                        ])->all(),
                    ]
                );
            }

            if (in_array('outstation', $services, true)) {
                FarePlan::updateOrCreate(
                    ['vehicle_type_id' => $type->id, 'zone_id' => null, 'service_type' => 'outstation'],
                    $common + [
                        'base_fare' => $fare['base_fare'] * 2, 'per_km' => $fare['per_km'] * 0.8, 'per_minute' => 0,
                        'minimum_fare' => $fare['minimum_fare'] * 5, 'booking_fee' => $fare['booking_fee'],
                        'commission_value' => $fare['commission_value'],
                        'outstation_settings' => [
                            'per_km_one_way' => round($fare['per_km'] * 0.8, 2),
                            'per_km_round_trip' => round($fare['per_km'] * 0.65, 2),
                            'driver_allowance_per_day' => 20,
                            'night_charge' => 10,
                            'min_km_per_day' => 250,
                        ],
                    ]
                );
            }
        }
    }

    /** Copies a bundled image (resources/images/vehicle-types) to the uploads disk, where admin uploads live too; null if none. */
    private function bundledImage(string $file): ?string
    {
        $source = resource_path("images/vehicle-types/{$file}");
        if (! is_file($source)) {
            return null;
        }

        $path = 'vehicle-types/'.str_replace('/', '-', $file);
        $disk = Storage::disk(config('ridex.uploads.disk'));
        if (! $disk->exists($path)) {
            $disk->put($path, (string) file_get_contents($source), 'public');
        }

        return $path;
    }
}
