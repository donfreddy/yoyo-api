<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Sample service areas. Zone polygons are simplified outlines – redraw
 * them for your market in Admin → Zones (map polygon editor).
 */
class GeoSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            [
                'country' => ['iso2' => 'US', 'iso3' => 'USA', 'name' => 'United States', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_symbol' => '$', 'timezone' => 'America/New_York'],
                'airport_fee' => 5.00,
                'city' => ['name' => 'New York', 'latitude' => 40.7128, 'longitude' => -74.0060, 'timezone' => 'America/New_York'],
                'zones' => [
                    ['name' => 'Manhattan', 'priority' => 0, 'is_airport' => false, 'coordinates' => [
                        ['lat' => 40.7010, 'lng' => -74.0190], ['lat' => 40.7520, 'lng' => -74.0090],
                        ['lat' => 40.8790, 'lng' => -73.9330], ['lat' => 40.8740, 'lng' => -73.9100],
                        ['lat' => 40.7960, 'lng' => -73.9290], ['lat' => 40.7100, 'lng' => -73.9770],
                    ]],
                    ['name' => 'Brooklyn', 'priority' => 0, 'is_airport' => false, 'coordinates' => [
                        ['lat' => 40.7000, 'lng' => -74.0000], ['lat' => 40.7390, 'lng' => -73.9550],
                        ['lat' => 40.6950, 'lng' => -73.8700], ['lat' => 40.5700, 'lng' => -73.8900],
                        ['lat' => 40.5750, 'lng' => -74.0200], ['lat' => 40.6400, 'lng' => -74.0400],
                    ]],
                    ['name' => 'JFK Airport', 'priority' => 10, 'is_airport' => true, 'coordinates' => [
                        ['lat' => 40.6630, 'lng' => -73.8250], ['lat' => 40.6630, 'lng' => -73.7550],
                        ['lat' => 40.6200, 'lng' => -73.7550], ['lat' => 40.6200, 'lng' => -73.8250],
                    ]],
                ],
            ],
            [
                'country' => ['iso2' => 'GB', 'iso3' => 'GBR', 'name' => 'United Kingdom', 'phone_code' => '+44', 'currency_code' => 'GBP', 'currency_symbol' => '£', 'timezone' => 'Europe/London'],
                'airport_fee' => 5.00,
                'city' => ['name' => 'London', 'latitude' => 51.5074, 'longitude' => -0.1278, 'timezone' => 'Europe/London'],
                'zones' => [
                    ['name' => 'Central London', 'priority' => 0, 'is_airport' => false, 'coordinates' => [
                        ['lat' => 51.5400, 'lng' => -0.2200], ['lat' => 51.5500, 'lng' => -0.0300],
                        ['lat' => 51.4900, 'lng' => -0.0100], ['lat' => 51.4700, 'lng' => -0.2000],
                    ]],
                    ['name' => 'Heathrow Airport', 'priority' => 10, 'is_airport' => true, 'coordinates' => [
                        ['lat' => 51.4850, 'lng' => -0.5000], ['lat' => 51.4850, 'lng' => -0.4000],
                        ['lat' => 51.4550, 'lng' => -0.4000], ['lat' => 51.4550, 'lng' => -0.5000],
                    ]],
                ],
            ],
            [
                'country' => ['iso2' => 'BD', 'iso3' => 'BGD', 'name' => 'Bangladesh', 'phone_code' => '+880', 'currency_code' => 'BDT', 'currency_symbol' => '৳', 'timezone' => 'Asia/Dhaka'],
                'airport_fee' => 5.00,
                'city' => ['name' => 'Dhaka', 'latitude' => 23.8103, 'longitude' => 90.4125, 'timezone' => 'Asia/Dhaka'],
                'zones' => [
                    ['name' => 'Dhaka City', 'priority' => 0, 'is_airport' => false, 'coordinates' => [
                        ['lat' => 23.9000, 'lng' => 90.3300], ['lat' => 23.9000, 'lng' => 90.4800],
                        ['lat' => 23.7000, 'lng' => 90.4800], ['lat' => 23.7000, 'lng' => 90.3300],
                    ]],
                    ['name' => 'Hazrat Shahjalal Airport', 'priority' => 10, 'is_airport' => true, 'coordinates' => [
                        ['lat' => 23.8600, 'lng' => 90.3850], ['lat' => 23.8600, 'lng' => 90.4150],
                        ['lat' => 23.8300, 'lng' => 90.4150], ['lat' => 23.8300, 'lng' => 90.3850],
                    ]],
                ],
            ],
        ];

        foreach ($data as $entry) {
            $country = Country::updateOrCreate(['iso2' => $entry['country']['iso2']], $entry['country'] + ['is_active' => true]);
            $city = City::updateOrCreate(
                ['country_id' => $country->id, 'name' => $entry['city']['name']],
                $entry['city'] + ['is_active' => true]
            );

            foreach ($entry['zones'] as $zone) {
                // Airport zones charge a pickup/drop-off fee (zone settings JSON, editable per zone).
                $settings = $zone['is_airport'] ? ['airport_fee' => $entry['airport_fee']] : null;
                Zone::updateOrCreate(['city_id' => $city->id, 'name' => $zone['name']], $zone + ['is_active' => true, 'settings' => $settings]);
            }
        }
    }
}
