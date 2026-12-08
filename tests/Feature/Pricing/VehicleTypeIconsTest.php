<?php

namespace Tests\Feature\Pricing;

use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleTypeIconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_installs_the_bundled_icons_without_replacing_uploaded_ones(): void
    {
        $disk = Storage::fake(config('ridex.uploads.disk'));
        $disk->put('vehicle-types/moto.png', 'uploaded by an admin');

        $this->seed(VehicleTypeSeeder::class);

        foreach (VehicleType::pluck('slug') as $slug) {
            $this->assertTrue($disk->exists("vehicle-types/{$slug}.png"), $slug);
        }
        $this->assertSame('uploaded by an admin', $disk->get('vehicle-types/moto.png'));
        $this->assertSame(file_get_contents(resource_path('images/vehicle-types/economy.png')), $disk->get('vehicle-types/economy.png'));
        $this->assertStringEndsWith('/storage/vehicle-types/economy.png', VehicleType::where('slug', 'economy')->first()->icon_url);
    }

    public function test_every_bundled_type_gets_a_top_down_map_marker(): void
    {
        $disk = Storage::fake(config('ridex.uploads.disk'));

        $this->seed(VehicleTypeSeeder::class);

        foreach (VehicleType::all() as $type) {
            $this->assertSame("vehicle-types/map-{$type->slug}.png", $type->map_icon, $type->slug);
            $this->assertSame(file_get_contents(resource_path("images/vehicle-types/map/{$type->slug}.png")), $disk->get($type->map_icon));
        }
        $this->assertStringEndsWith('/storage/vehicle-types/map-moto.png', VehicleType::where('slug', 'moto')->first()->map_icon_url);
    }
}
