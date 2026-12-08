{{-- A report's columns, rows and totals, for the page and the PDF; $numericClass right-aligns number columns. --}}
@php($isNumeric = fn (string $columnFormat) => ! in_array($columnFormat, ['text', 'date'], true))
<thead>
    <tr>
        @foreach ($report['columns'] as [$label, $columnFormat])
            <th @class([$numericClass => $isNumeric($columnFormat)])>{{ $label }}</th>
        @endforeach
    </tr>
</thead>
<tbody class="{{ $bodyClass ?? '' }}">
    @foreach ($rows as $row)
        <tr>
            @foreach ($report['columns'] as $key => [, $columnFormat])
                <td @class([$numericClass => $isNumeric($columnFormat)])>{{ \App\Services\Admin\ReportService::format($row[$key], $columnFormat) }}</td>
            @endforeach
        </tr>
    @endforeach
</tbody>
<tfoot class="{{ $footClass ?? '' }}">
    <tr>
        @foreach ($report['columns'] as $key => [, $columnFormat])
            @php($total = $report['totals'][$key])
            <td @class([$numericClass => $isNumeric($columnFormat)])>{{ $loop->first || $total === null ? $total : \App\Services\Admin\ReportService::format($total, $columnFormat) }}</td>
        @endforeach
    </tr>
</tfoot>
