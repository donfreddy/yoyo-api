<?php

namespace App\Services\Admin;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/** Downloads a report built by ReportService as CSV, Excel (.xlsx) or PDF. */
class ReportExporter
{
    public const FORMATS = ['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'];

    /** Characters that make spreadsheet apps treat a text cell as a formula. */
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /** UTF-8 byte order mark, so Excel reads non-Latin names in a CSV correctly. */
    private const UTF8_BOM = "\xEF\xBB\xBF";

    /** dompdf slows down sharply on long tables; CSV and Excel carry every row. */
    private const PDF_MAX_ROWS = 1000;

    /** dompdf draws Latin, Greek and Cyrillic; other scripts (Arabic, Bengali…) come out reversed or as boxes. */
    private const PDF_UNSUPPORTED_SCRIPT = '/[^\p{Latin}\p{Greek}\p{Cyrillic}\p{Common}\p{Inherited}]/u';

    /** Sends the report as a CSV, Excel or PDF file named after the app, type and dates; the PDF is A4 landscape and stops at PDF_MAX_ROWS rows. */
    public function download(array $report, string $format): Response
    {
        $filename = sprintf('%s-%s-report-%s-to-%s.%s', Str::slug(setting('branding.app_name') ?: config('app.name')),
            $report['type'], $report['from']->toDateString(), $report['to']->toDateString(), $format);

        return match ($format) {
            'csv' => $this->csv($report, $filename),
            'xlsx' => $this->xlsx($report, $filename),
            // Subsetting embeds only the glyphs used instead of whole fonts (laravel-dompdf turns it off).
            'pdf' => Pdf::loadView('admin.reports.document', ['report' => $report, 'rows' => array_slice($report['rows'], 0, self::PDF_MAX_ROWS)])
                ->setOption('isFontSubsettingEnabled', true)->setPaper('a4', 'landscape')->download($filename),
        };
    }

    /** Whether the PDF download can draw all the report's text; the print page (the browser's own PDF) always can. */
    public function pdfCanShow(array $report): bool
    {
        $texts = [(string) setting('branding.app_name'), (string) setting('currency.symbol')];
        array_walk_recursive($report, function (mixed $value) use (&$texts) {
            if (is_string($value)) {
                $texts[] = $value;
            }
        });

        return ! preg_match(self::PDF_UNSUPPORTED_SCRIPT, implode(' ', $texts));
    }

    /** Streams header, rows and totals as UTF-8 CSV with a byte order mark for Excel, with formula-like text made inert. */
    private function csv(array $report, string $filename): Response
    {
        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'w');
            fwrite($output, self::UTF8_BOM);
            foreach ($this->lines($report) as $line) {
                fputcsv($output, array_map(fn ($value) => is_string($value) ? $this->inertText($value) : $value, $line), escape: '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Writes the table to a temporary .xlsx file with a bold header and totals row, sends it and deletes it afterwards. */
    private function xlsx(array $report, string $filename): Response
    {
        $path = tempnam(sys_get_temp_dir(), 'report');
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = new Style(fontBold: true);
        $lines = $this->lines($report);
        $lastLine = array_key_last($lines);
        foreach ($lines as $index => $line) {
            $style = $index === 0 || $index === $lastLine ? $bold : null;
            // Text goes in as a string cell: openspout would turn "=…" into a live formula.
            $writer->addRow(new Row(array_map(fn ($value) => is_string($value) ? new StringCell($value, $style) : Cell::fromValue($value, $style), $line)));
        }
        $writer->close();

        return response()->download($path, $filename)->deleteFileAfterSend();
    }

    /** Header, rows and totals as raw values, so numbers stay numbers in a spreadsheet. */
    private function lines(array $report): array
    {
        $keys = array_keys($report['columns']);
        $header = array_map(fn (array $column) => $column[1] === 'percent' ? "{$column[0]} (%)" : $column[0], $report['columns']);

        return [array_values($header), ...array_map(fn (array $row) => array_map(fn (string $key) => $row[$key] ?? null, $keys), [...$report['rows'], $report['totals']])];
    }

    /** Stops a spreadsheet app running text such as a driver named "=HYPERLINK(…)" as a formula. */
    private function inertText(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_PREFIXES, true) ? "'".$value : $value;
    }
}
