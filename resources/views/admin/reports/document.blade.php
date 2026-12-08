{{--
    A report as one document: dompdf renders it for PDF downloads, and with $printable (plus $direction) it is the
    print-ready page, whose browser "Save as PDF" draws every script (dompdf can't shape Arabic or show Bengali).
--}}
@php($printable ??= false)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($printable) dir="{{ $direction }}" @endif>
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111827; }
        h1 { margin: 0 0 4px; font-size: 16px; }
        .meta { margin: 0 0 12px; color: #6b7280; }
        .summary { margin: 0 0 12px; }
        .summary span { margin-right: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f3f4f6; font-size: 8px; text-transform: uppercase; }
        .num { text-align: right; }
        tfoot td { border-top: 2px solid #9ca3af; font-weight: bold; }
        .note { margin-top: 8px; color: #6b7280; }
        @if ($printable)
            @page { size: A4 landscape; margin: 12mm; }
            body { max-width: 1120px; margin: 0 auto; padding: 24px; font-family: system-ui, sans-serif; font-size: 12px; }
            .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin: 0 0 24px; padding: 12px 16px; border-radius: 8px; background: #f3f4f6; }
            .toolbar button { padding: 8px 14px; border: 0; border-radius: 8px; background: {{ brand_color() }}; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
            .toolbar span { color: #4b5563; }
            tfoot { display: table-row-group; } /* browsers would repeat the totals on every printed page */
            tr { break-inside: avoid; }
            [dir=rtl] th, [dir=rtl] td { text-align: right; }
            [dir=rtl] .num { text-align: left; }
            [dir=rtl] .summary span { margin: 0 0 0 16px; }
            @media print {
                body { max-width: none; padding: 0; font-size: 10px; }
                .toolbar { display: none; }
            }
        @endif
    </style>
</head>
<body>
    @if ($printable)
        <div class="toolbar">
            <button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
            <span>{{ __('To get a PDF, choose "Save as PDF" as the printer.') }}</span>
        </div>
    @endif

    <h1>{{ setting('branding.app_name') ?: config('app.name') }} · {{ __(':report report', ['report' => $report['title']]) }}</h1>
    <p class="meta">
        {{ $report['from']->toFormattedDateString() }} – {{ $report['to']->toFormattedDateString() }}
        · {{ __('Generated :time', ['time' => now()->toDayDateTimeString()]) }}
    </p>
    <p class="summary">
        @foreach ($report['summary'] as [$label, $value, $valueFormat])
            <span>{{ $label }}: <strong>{{ \App\Services\Admin\ReportService::format($value, $valueFormat) }}</strong></span>
        @endforeach
    </p>

    <table>
        @include('admin.reports.partials.table', ['numericClass' => 'num'])
    </table>

    @if (count($report['rows']) > count($rows))
        <p class="note">{{ __('This PDF lists the first :shown of :total rows; the totals cover all of them. Download CSV or Excel for every row.', ['shown' => count($rows), 'total' => count($report['rows'])]) }}</p>
    @endif

    @if ($printable)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>
