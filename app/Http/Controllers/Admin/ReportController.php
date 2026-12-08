<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Models\ActivityLog;
use App\Models\Language;
use App\Services\Admin\ReportExporter;
use App\Services\Admin\ReportService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Rides, revenue and driver reports for a date range, with CSV, Excel and PDF downloads and a print-ready page. */
class ReportController extends Controller
{
    /** Rows shown on the page; downloads include every row (e.g. all drivers). */
    private const PAGE_ROWS = 100;

    private const WEEK_DAYS = 7;

    /** Builds the report data that the page, the downloads and the print page share. */
    public function __construct(private readonly ReportService $reports) {}

    /**
     * The chosen report (rides over the last 30 days by default) with its first rows, date presets and download formats.
     * Warns when the PDF download can't draw some of the text (Arabic, Bengali…) and points to Print instead.
     */
    public function index(ReportRequest $request, ReportExporter $exporter): View
    {
        $report = $this->build($request);

        return view('admin.reports.index', [
            'report' => $report,
            'rows' => array_slice($report['rows'], 0, self::PAGE_ROWS),
            'types' => ReportService::titles(),
            'presets' => [
                __('Last 7 days') => [today()->subDays(self::WEEK_DAYS - 1), today()],
                __('Last 30 days') => [today()->subDays(ReportRequest::DEFAULT_DAYS - 1), today()],
                __('This month') => [today()->startOfMonth(), today()],
                __('Last month') => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            ],
            'formats' => ReportExporter::FORMATS,
            'pdfCanShow' => $exporter->pdfCanShow($report),
        ]);
    }

    /** Downloads the report as CSV (the default), Excel or PDF and records the export in the activity log. */
    public function export(ReportRequest $request, ReportExporter $exporter): Response
    {
        $report = $this->build($request);
        $format = $request->exportFormat();
        $this->logExport($report, ReportExporter::FORMATS[$format]);

        return $exporter->download($report, $format);
    }

    /** The PDF's document with every row, for the browser to print: its "Save as PDF" draws every script. */
    public function print(ReportRequest $request): View
    {
        $report = $this->build($request);
        $this->logExport($report, 'a print-ready page');

        return view('admin.reports.document', [
            'report' => $report,
            'rows' => $report['rows'],
            'printable' => true,
            'direction' => Language::where('code', app()->getLocale())->value('direction') ?? 'ltr',
        ]);
    }

    /** Report data for the requested type and dates; the request fills in rides and the last 30 days when they are left out. */
    private function build(ReportRequest $request): array
    {
        return $this->reports->build($request->type(), $request->startDate(), $request->endDate());
    }

    /** Records the export in the activity log: which report, which dates and which format (or the print page). */
    private function logExport(array $report, string $as): void
    {
        ActivityLog::record('exported', sprintf('Exported the %s report for %s to %s as %s', $report['type'],
            $report['from']->toDateString(), $report['to']->toDateString(), $as));
    }
}
