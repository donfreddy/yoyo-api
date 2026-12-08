<?php

namespace Tests\Feature\Safety;

use App\Models\ActivityLog;
use App\Models\Driver;
use App\Services\Safety\DeviceIntegrityService;
use Tests\Feature\Ride\RideTestCase;

class DeviceIntegrityTest extends RideTestCase
{
    private function reporting(string $risks): static
    {
        return $this->api()->withHeaders([DeviceIntegrityService::HEADER => $risks]);
    }

    private function offlineDriver(): Driver
    {
        $driver = $this->onlineDriver(1, ['is_online' => false]);
        $this->actingAsDriver($driver);

        return $driver;
    }

    public function test_flag_mode_records_findings_without_blocking(): void
    {
        $driver = $this->offlineDriver();

        $this->reporting('hooks, privileged_access,bogus')->getJson('/api/v1/driver/home')->assertOk();

        $user = $driver->user->fresh();
        $this->assertSame(['hooks', 'privileged_access'], $user->device_risks);
        $this->assertStringStartsWith('Hooking framework, Rooted / jailbroken · ', $user->deviceSecuritySummary());
        $this->assertTrue(ActivityLog::about($user)->where('action', 'device_risk')->exists());
    }

    public function test_restrict_mode_blocks_going_online_accepting_and_payouts(): void
    {
        config(['ridex.security.device_integrity_mode' => DeviceIntegrityService::MODE_RESTRICT]);
        $driver = $this->offlineDriver();

        $this->reporting('privileged_access')->postJson('/api/v1/driver/status', ['online' => true])
            ->assertForbidden()->assertJsonPath('error_code', 'device_not_trusted')->assertJsonPath('data.risks', ['privileged_access']);
        $this->api()->postJson('/api/v1/driver/status', ['online' => false])->assertOk();
        $this->api()->postJson('/api/v1/driver/withdrawals', ['amount' => 50])->assertForbidden();

        $driver->forceFill(['is_online' => true])->save();
        $offer = $this->book()->requests()->pending()->firstOrFail();
        $this->actingAsDriver($driver);
        $this->api()->postJson("/api/v1/driver/ride-requests/{$offer->id}/accept")->assertForbidden()->assertJsonPath('error_code', 'device_not_trusted');
    }

    public function test_custom_rom_findings_only_flag_and_a_clean_report_clears_them(): void
    {
        config(['ridex.security.device_integrity_mode' => DeviceIntegrityService::MODE_RESTRICT]);
        $driver = $this->onlineDriver(1);
        $offer = $this->book()->requests()->pending()->firstOrFail();
        $this->actingAsDriver($driver);

        $this->reporting('bootloader,dev_mode')->postJson("/api/v1/driver/ride-requests/{$offer->id}/accept")->assertOk();
        $this->assertSame(['bootloader', 'dev_mode'], $driver->user->fresh()->device_risks);

        $this->api()->getJson('/api/v1/driver/home')->assertOk();
        $this->assertSame(['bootloader', 'dev_mode'], $driver->user->fresh()->device_risks, 'no header keeps the last report');

        $this->reporting('none')->getJson('/api/v1/driver/home')->assertOk();
        $this->assertNull($driver->user->fresh()->device_risks);
        $this->assertStringStartsWith('Passed · ', $driver->user->fresh()->deviceSecuritySummary());
    }

    public function test_off_mode_ignores_reports(): void
    {
        config(['ridex.security.device_integrity_mode' => DeviceIntegrityService::MODE_OFF]);
        $driver = $this->offlineDriver();

        $this->reporting('hooks')->getJson('/api/v1/driver/home')->assertOk();
        $this->assertNull($driver->user->fresh()->device_risks_reported_at);
    }
}
