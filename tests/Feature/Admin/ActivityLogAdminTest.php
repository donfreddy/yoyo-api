<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;

class ActivityLogAdminTest extends AdminTestCase
{
    public function test_entries_are_listed_and_filtered(): void
    {
        $viewer = $this->actingAsAdmin();
        $gone = $this->admin('support');
        $rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550003333', 'name' => 'Rae Rider']);

        ActivityLog::record('created', 'Created promo code SAVE5', causer: $viewer);
        ActivityLog::record('status_changed', 'Suspended rider Rae', $rider, causer: $gone);
        ActivityLog::record('account_deleted', 'Rider deleted their account', $rider, causer: $rider);
        ActivityLog::create(['action' => 'gps_spoof', 'description' => 'Mock location detected'])->forceFill(['created_at' => now()->subDays(10)])->save();
        $gone->delete();

        $this->get(route('admin.activity-logs.index'))->assertOk()
            ->assertSee(['Created promo code SAVE5', 'Suspended rider Rae', 'Rider deleted their account', 'Mock location detected'])
            ->assertSee('Deleted account'); // a deleted admin keeps their name on past entries

        $cases = [
            'action' => [['action' => 'status_changed'], 'Suspended rider Rae'],
            'system' => [['causer' => 'system'], 'Mock location detected'],
            'app users' => [['causer' => 'app'], 'Rider deleted their account'],
            'one admin' => [['causer' => $gone->id], 'Suspended rider Rae'],
            'search' => [['search' => 'promo'], 'Created promo code SAVE5'],
            'older than' => [['to' => now()->subDays(5)->toDateString()], 'Mock location detected'],
        ];
        $all = ['Created promo code SAVE5', 'Suspended rider Rae', 'Rider deleted their account', 'Mock location detected'];
        foreach ($cases as $name => [$filter, $expected]) {
            $response = $this->get(route('admin.activity-logs.index', $filter))->assertOk();
            $response->assertSee($expected);
            foreach (array_diff($all, [$expected]) as $other) {
                $this->assertStringNotContainsString($other, $response->getContent(), "Filter \"{$name}\" should hide: {$other}");
            }
        }

        $this->get(route('admin.activity-logs.index', ['type' => 'user', 'from' => now()->toDateString()]))
            ->assertSee(['Suspended rider Rae', 'Rider deleted their account'])->assertDontSee('Mock location detected');
        $this->assertSame('Support Admin', ActivityLog::about($rider)->get()->last()->causer->name);
    }

    public function test_only_permitted_roles_see_the_log(): void
    {
        $this->actingAsAdmin('operations');

        $this->get(route('admin.activity-logs.index'))->assertForbidden();
    }
}
