<?php

namespace Tests\Feature\Admin;

use App\Enums\CancelledBy;
use App\Enums\RideStatus;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\User;
use App\Services\Admin\ReportExporter;
use Illuminate\Support\Carbon;
use ZipArchive;

class ReportAdminTest extends AdminTestCase
{
    private const RANGE = ['from' => '2026-09-20', 'to' => '2026-09-24'];

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-24 12:00:00'));
        // A name that a spreadsheet would run as a formula if exported carelessly.
        $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550009999', 'name' => '=Dan Driver']);
        $this->driver = $user->driver()->create(['approval_status' => 'approved']);

        $completed = ['status' => RideStatus::Completed];
        $this->ride($completed + ['created_at' => '2026-09-22 09:00', 'completed_at' => '2026-09-22 09:30', 'total_fare' => 20, 'driver_earning' => 15,
            'commission_amount' => 4, 'tax_amount' => 1, 'discount_amount' => 2, 'actual_distance_km' => 8.5]);
        $this->ride(['status' => RideStatus::Cancelled, 'cancelled_by' => CancelledBy::Driver, 'created_at' => '2026-09-22 10:00', 'cancelled_at' => '2026-09-22 10:05', 'cancellation_fee' => 3]);
        $this->ride(['status' => RideStatus::NoDriverFound, 'driver_id' => null, 'created_at' => '2026-09-22 11:00']);
        $this->ride($completed + ['created_at' => '2026-09-23 18:00', 'completed_at' => '2026-09-23 18:40', 'total_fare' => 30, 'driver_earning' => 24,
            'commission_amount' => 6, 'actual_distance_km' => 12]);
        $this->ride($completed + ['created_at' => '2026-09-10 08:00', 'completed_at' => '2026-09-10 08:20', 'total_fare' => 99, 'driver_earning' => 80]); // outside the range
    }

    private function ride(array $attributes): Ride
    {
        return tap($this->createRide(), fn (Ride $ride) => $ride->forceFill($attributes + ['driver_id' => $this->driver->id])->save());
    }

    private function report(string $type): array
    {
        $this->actingAsAdmin();

        return $this->get(route('admin.reports.index', self::RANGE + ['type' => $type]))->assertOk()->viewData('report');
    }

    public function test_rides_report_counts_each_day(): void
    {
        $report = $this->report('rides');

        $this->assertCount(5, $report['rows']); // every day, rides or not
        $this->assertSame(['day' => '2026-09-22', 'requested' => 3, 'completed' => 1, 'cancelled_by_rider' => 0, 'cancelled_by_driver' => 1,
            'cancelled_other' => 0, 'no_driver' => 1, 'completion_rate' => 33.3], $report['rows'][2]);
        $this->assertSame([4, 2, 50.0], [$report['totals']['requested'], $report['totals']['completed'], $report['totals']['completion_rate']]);
        $this->assertNull($report['rows'][0]['completion_rate']); // no requests that day
        // Chart series per day: completed, cancelled, no driver found.
        $this->assertSame([[0, 0, 1, 1, 0], [0, 0, 1, 0, 0], [0, 0, 1, 0, 0]], array_column($report['chart']['datasets'], 'data'));
    }

    public function test_revenue_report_adds_up_completed_trips_and_fees(): void
    {
        $report = $this->report('revenue');

        $this->assertSame(['day' => '2026-09-22', 'trips' => 1, 'payments' => 20.0, 'driver_earnings' => 15.0, 'platform_share' => 5.0,
            'commission' => 4.0, 'tax' => 1.0, 'discounts' => 2.0, 'cancellation_fees' => 3.0], $report['rows'][2]);
        $this->assertSame([2, 50.0, 11.0, 3.0], [$report['totals']['trips'], $report['totals']['payments'], $report['totals']['platform_share'], $report['totals']['cancellation_fees']]);
    }

    public function test_drivers_report_lists_each_driver(): void
    {
        $report = $this->report('drivers');

        $this->assertSame([['driver' => '=Dan Driver', 'phone' => '+15550009999', 'city' => null, 'trips' => 2, 'cancelled' => 1, 'distance' => 20.5,
            'earnings' => 39.0, 'commission' => 10.0]], $report['rows']);
        $this->assertSame('1 driver', $report['totals']['driver']);
        $this->assertNull($report['chart']);
    }

    public function test_reports_download_as_csv_excel_and_pdf(): void
    {
        $this->actingAsAdmin();
        $query = self::RANGE + ['type' => 'drivers'];

        $csv = $this->get(route('admin.reports.export', $query + ['format' => 'csv']))->assertOk()->assertDownload('ridex-drivers-report-2026-09-20-to-2026-09-24.csv');
        $content = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFDriver,Phone,City,Trips", $content);
        $this->assertStringContainsString("\"'=Dan Driver\",'+15550009999,,2,1,20.5,39,10", $content); // formula-like text stays text

        $xlsx = $this->get(route('admin.reports.export', $query + ['format' => 'xlsx']))->assertOk()->assertDownload();
        $path = $xlsx->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path); // deleted after sending in real use; tests never send
        $this->assertStringContainsString('=Dan Driver', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet); // written as text, never as a formula

        $pdf = $this->get(route('admin.reports.export', $query + ['format' => 'pdf']))->assertOk()->assertDownload();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->assertDatabaseCount('activity_logs', 3);
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'Exported the drivers report for 2026-09-20 to 2026-09-24 as PDF']);
    }

    public function test_print_page_draws_scripts_the_pdf_cannot(): void
    {
        $this->actingAsAdmin();
        $query = ['type' => 'drivers'] + self::RANGE; // the page's parameter order
        $this->get(route('admin.reports.index', $query))->assertOk()->assertSee(route('admin.reports.print', $query))->assertDontSee('Use Print and choose');

        $this->driver->user->update(['name' => 'শামীম হোসেন']);

        $this->get(route('admin.reports.index', $query))->assertOk()->assertSee('Use Print and choose');
        $this->get(route('admin.reports.print', $query))->assertOk()
            ->assertSee('শামীম হোসেন')->assertSee('dir="ltr"', false)->assertSee('window.print()', false);
        $this->assertDatabaseHas('activity_logs', ['action' => 'exported', 'description' => 'Exported the drivers report for 2026-09-20 to 2026-09-24 as a print-ready page']);

        $this->actingAsAdmin('operations'); // may view reports but not export them
        $this->get(route('admin.reports.print', $query))->assertForbidden();
    }

    public function test_pdf_check_flags_scripts_dompdf_cannot_draw(): void
    {
        $exporter = app(ReportExporter::class);
        $report = fn (string $name) => ['rows' => [['driver' => $name]]];

        foreach (['José Muñoz', 'François Ødegård', 'Αλέξης', 'Дмитрий', '=Dan, #1 (VIP)'] as $name) {
            $this->assertTrue($exporter->pdfCanShow($report($name)), $name);
        }
        foreach (['سالم أحمد', 'শামীম হোসেন', 'דוד', '王伟', 'अनिल'] as $name) {
            $this->assertFalse($exporter->pdfCanShow($report($name)), $name);
        }
    }

    public function test_dates_are_validated_and_default_to_the_last_month(): void
    {
        $this->actingAsAdmin();

        $report = $this->get(route('admin.reports.index'))->assertOk()->viewData('report');
        $this->assertSame(['rides', '2026-08-26', '2026-09-24'], [$report['type'], $report['from']->toDateString(), $report['to']->toDateString()]);

        $this->get(route('admin.reports.index', ['from' => '2026-09-24', 'to' => '2026-09-01']))->assertRedirect(route('admin.reports.index'))->assertSessionHasErrors('to');
        $this->get(route('admin.reports.index', ['from' => '2025-01-01', 'to' => '2026-09-24']))->assertSessionHasErrors('from');
        $this->get(route('admin.reports.index', ['to' => '2026-09-01']))->assertOk(); // "to" alone is fine
        $this->get(route('admin.reports.index', ['type' => 'secrets']))->assertSessionHasErrors('type');
    }

    public function test_viewing_and_exporting_need_their_own_permissions(): void
    {
        $this->actingAsAdmin('operations'); // reports.view only
        $this->get(route('admin.reports.index'))->assertOk()->assertDontSee(route('admin.reports.export', ['type' => 'rides']));
        $this->get(route('admin.reports.export', ['format' => 'csv']))->assertForbidden();

        $this->actingAsAdmin('support');
        $this->get(route('admin.reports.index'))->assertForbidden();
    }
}
