<?php

namespace Database\Seeders;

use App\Models\SurgeSetting;
use App\Models\Zone;
use Illuminate\Database\Seeder;

class SurgeSettingSeeder extends Seeder
{
    public function run(): void
    {
        $weekdays = [1, 2, 3, 4, 5];

        $rules = [
            ['name' => 'Weekday morning rush', 'type' => 'peak_hour', 'multiplier' => 1.30, 'days_of_week' => $weekdays, 'start_time' => '07:30:00', 'end_time' => '09:30:00'],
            ['name' => 'Weekday evening rush', 'type' => 'peak_hour', 'multiplier' => 1.40, 'days_of_week' => $weekdays, 'start_time' => '17:00:00', 'end_time' => '19:30:00'],
            ['name' => 'Late night (Fri–Sat)', 'type' => 'peak_hour', 'multiplier' => 1.25, 'days_of_week' => [5, 6], 'start_time' => '23:00:00', 'end_time' => '03:00:00'],
            ['name' => 'High demand', 'type' => 'demand', 'multiplier' => 1.50, 'demand_ratio' => 2.00], // 2+ searching rides per free driver
        ];

        foreach ($rules as $rule) {
            SurgeSetting::updateOrCreate(['name' => $rule['name'], 'zone_id' => null], $rule + ['is_active' => true]);
        }

        // Airport-specific rule example.
        if ($jfk = Zone::where('name', 'JFK Airport')->first()) {
            SurgeSetting::updateOrCreate(['name' => 'JFK arrivals peak', 'zone_id' => $jfk->id], [
                'type' => 'peak_hour', 'multiplier' => 1.20, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7],
                'start_time' => '15:00:00', 'end_time' => '22:00:00', 'is_active' => true,
            ]);
        }
    }
}
