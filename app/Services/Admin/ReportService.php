<?php

namespace App\Services\Admin;

use App\Enums\CancelledBy;
use App\Enums\RideStatus;
use App\Models\Ride;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;

/**
 * Rides, revenue and driver reports for a date range. Each is a table (columns, rows, totals) plus summary
 * figures and an optional chart, so the page and every export (CSV, Excel, PDF) read the same data.
 */
class ReportService
{
    public const TYPES = ['rides', 'revenue', 'drivers'];

    /** Ride amounts are stored as decimal(…, 2). */
    private const MONEY_DECIMALS = 2;

    private const CANCELLED_COLOR = '#f87171';

    private const NO_DRIVER_COLOR = '#fbbf24';

    private const DRIVER_EARNINGS_COLOR = '#60a5fa';

    /** @return array<string, string> type => title */
    public static function titles(): array
    {
        return ['rides' => __('Rides'), 'revenue' => __('Revenue'), 'drivers' => __('Drivers')];
    }

    /** One of the TYPES reports for whole days from $from to $to: columns, rows, totals, summary cards and a chart (none for drivers). */
    public function build(string $type, CarbonInterface $from, CarbonInterface $to): array
    {
        $range = [Carbon::instance($from)->startOfDay(), Carbon::instance($to)->endOfDay()];

        return match ($type) {
            'rides' => $this->rides($range),
            'revenue' => $this->revenue($range),
            'drivers' => $this->drivers($range),
        } + ['type' => $type, 'title' => self::titles()[$type], 'from' => $range[0], 'to' => $range[1], 'chart' => null];
    }

    /** A value as shown on the page and in the PDF; spreadsheets get the raw value. */
    public static function format(mixed $value, string $format): string
    {
        return match (true) {
            $value === null => '—',
            $format === 'date' => Carbon::parse($value)->toFormattedDateString(),
            $format === 'number' => number_format($value),
            $format === 'decimal' => number_format($value, 1),
            $format === 'money' => money($value),
            $format === 'percent' => number_format($value, 1).'%',
            default => (string) $value,
        };
    }

    /** Requests per day, by booking time, and how they ended. */
    private function rides(array $range): array
    {
        $counts = Ride::query()
            ->selectRaw('DATE(created_at) as day, status, cancelled_by, COUNT(*) as total')
            ->whereBetween('created_at', $range)
            ->groupBy('day', 'status', 'cancelled_by')
            ->toBase()->get()->groupBy('day');

        $rows = [];
        foreach ($this->days($range) as $day) {
            $dayCounts = $counts->get($day, collect());
            $cancelled = $dayCounts->where('status', RideStatus::Cancelled->value);
            $rows[] = [
                'day' => $day,
                'requested' => (int) $dayCounts->sum('total'),
                'completed' => (int) $dayCounts->where('status', RideStatus::Completed->value)->sum('total'),
                'cancelled_by_rider' => (int) $cancelled->where('cancelled_by', CancelledBy::Rider->value)->sum('total'),
                'cancelled_by_driver' => (int) $cancelled->where('cancelled_by', CancelledBy::Driver->value)->sum('total'),
                'cancelled_other' => (int) $cancelled->whereNotIn('cancelled_by', [CancelledBy::Rider->value, CancelledBy::Driver->value])->sum('total'),
                'no_driver' => (int) $dayCounts->where('status', RideStatus::NoDriverFound->value)->sum('total'),
            ];
        }
        $rows = array_map(fn (array $row) => $row + ['completion_rate' => $this->rate($row['completed'], $row['requested'])], $rows);

        $columns = [
            'day' => [__('Date'), 'date'], 'requested' => [__('Requested'), 'number'], 'completed' => [__('Completed'), 'number'],
            'cancelled_by_rider' => [__('Cancelled by rider'), 'number'], 'cancelled_by_driver' => [__('Cancelled by driver'), 'number'],
            'cancelled_other' => [__('Cancelled by admin or system'), 'number'], 'no_driver' => [__('No driver found'), 'number'],
            'completion_rate' => [__('Completion rate'), 'percent'],
        ];
        $totals = $this->totals($rows, $columns);
        $totals['completion_rate'] = $this->rate($totals['completed'], $totals['requested']);
        $cancelledTotal = $totals['cancelled_by_rider'] + $totals['cancelled_by_driver'] + $totals['cancelled_other'];

        return [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'summary' => [
                [__('Requested'), $totals['requested'], 'number', 'map-pin', 'brand'],
                [__('Completed'), $totals['completed'], 'number', 'check-circle', 'brand'],
                [__('Completion rate'), $totals['completion_rate'], 'percent', 'chart-bar', 'blue'],
                [__('Cancelled'), $cancelledTotal, 'number', 'x-circle', 'amber'],
            ],
            'chart' => [
                'labels' => $this->chartLabels($rows),
                'datasets' => [
                    $this->dataset(__('Completed'), array_column($rows, 'completed'), brand_color()),
                    $this->dataset(__('Cancelled'), array_map(fn (array $row) => $row['cancelled_by_rider'] + $row['cancelled_by_driver'] + $row['cancelled_other'], $rows), self::CANCELLED_COLOR),
                    $this->dataset(__('No driver found'), array_column($rows, 'no_driver'), self::NO_DRIVER_COLOR),
                ],
            ],
        ];
    }

    /** Money from completed trips per day (by completion time), plus cancellation fees charged that day. */
    private function revenue(array $range): array
    {
        $trips = Ride::query()
            ->selectRaw('DATE(completed_at) as day, COUNT(*) as trips, SUM(total_fare) as payments, SUM(driver_earning) as driver_earnings,
                SUM(commission_amount) as commission, SUM(tax_amount) as tax, SUM(discount_amount) as discounts')
            ->where('status', RideStatus::Completed)
            ->whereBetween('completed_at', $range)
            ->groupBy('day')
            ->toBase()->get()->keyBy('day');
        $fees = Ride::query()
            ->selectRaw('DATE(cancelled_at) as day, SUM(cancellation_fee) as fees')
            ->where('status', RideStatus::Cancelled)
            ->whereBetween('cancelled_at', $range)
            ->groupBy('day')
            ->toBase()->pluck('fees', 'day');

        $rows = [];
        foreach ($this->days($range) as $day) {
            $trip = $trips->get($day);
            $payments = $this->money($trip?->payments);
            $earnings = $this->money($trip?->driver_earnings);
            $rows[] = [
                'day' => $day,
                'trips' => (int) $trip?->trips,
                'payments' => $payments,
                'driver_earnings' => $earnings,
                'platform_share' => $this->money($payments - $earnings),
                'commission' => $this->money($trip?->commission),
                'tax' => $this->money($trip?->tax),
                'discounts' => $this->money($trip?->discounts),
                'cancellation_fees' => $this->money($fees[$day] ?? 0),
            ];
        }

        $columns = [
            'day' => [__('Date'), 'date'], 'trips' => [__('Trips'), 'number'], 'payments' => [__('Rider payments'), 'money'],
            'driver_earnings' => [__('Driver earnings'), 'money'], 'platform_share' => [__('Platform share'), 'money'],
            'commission' => [__('Commission'), 'money'], 'tax' => [__('Tax'), 'money'], 'discounts' => [__('Promo discounts'), 'money'],
            'cancellation_fees' => [__('Cancellation fees'), 'money'],
        ];
        $totals = $this->totals($rows, $columns);

        return [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'summary' => [
                [__('Rider payments'), $totals['payments'], 'money', 'banknotes', 'brand'],
                [__('Platform share'), $totals['platform_share'], 'money', 'building-library', 'violet'],
                [__('Driver earnings'), $totals['driver_earnings'], 'money', 'wallet', 'blue'],
                [__('Trips'), $totals['trips'], 'number', 'map-pin', 'amber'],
            ],
            'chart' => [
                'labels' => $this->chartLabels($rows),
                'datasets' => [
                    $this->dataset(__('Platform share'), array_column($rows, 'platform_share'), brand_color()),
                    $this->dataset(__('Driver earnings'), array_column($rows, 'driver_earnings'), self::DRIVER_EARNINGS_COLOR),
                ],
            ],
        ];
    }

    /** Per driver: trips completed and cancelled by the driver in the range, busiest first. */
    private function drivers(array $range): array
    {
        $completed = RideStatus::Completed->value;
        $sumIfCompleted = fn (string $expression, string $alias) => "SUM(CASE WHEN rides.status = ? THEN {$expression} ELSE 0 END) as {$alias}";

        $rows = Ride::query()
            ->join('drivers', 'drivers.id', '=', 'rides.driver_id')
            ->join('users', 'users.id', '=', 'drivers.user_id')
            ->leftJoin('cities', 'cities.id', '=', 'drivers.city_id')
            ->where(fn ($query) => $query
                ->where(fn ($trip) => $trip->where('rides.status', RideStatus::Completed)->whereBetween('rides.completed_at', $range))
                ->orWhere(fn ($trip) => $trip->where('rides.status', RideStatus::Cancelled)->where('rides.cancelled_by', CancelledBy::Driver)->whereBetween('rides.cancelled_at', $range)))
            ->groupBy('rides.driver_id', 'users.name', 'users.country_code', 'users.phone', 'cities.name')
            ->select('users.name', 'users.country_code', 'users.phone', 'cities.name as city')
            ->selectRaw($sumIfCompleted('1', 'trips'), [$completed])
            ->selectRaw('SUM(CASE WHEN rides.status = ? THEN 0 ELSE 1 END) as cancelled', [$completed])
            ->selectRaw($sumIfCompleted('COALESCE(rides.actual_distance_km, 0)', 'distance'), [$completed])
            ->selectRaw($sumIfCompleted('rides.driver_earning', 'earnings'), [$completed])
            ->selectRaw($sumIfCompleted('rides.commission_amount', 'commission'), [$completed])
            ->orderByDesc('trips')->orderByDesc('earnings')
            ->toBase()->get()
            ->map(fn (object $row) => [
                'driver' => $row->name,
                'phone' => $row->phone ? full_phone((string) $row->country_code, $row->phone) : null,
                'city' => $row->city,
                'trips' => (int) $row->trips,
                'cancelled' => (int) $row->cancelled,
                'distance' => round((float) $row->distance, 1),
                'earnings' => $this->money($row->earnings),
                'commission' => $this->money($row->commission),
            ])->all();

        $columns = [
            'driver' => [__('Driver'), 'text'], 'phone' => [__('Phone'), 'text'], 'city' => [__('City'), 'text'],
            'trips' => [__('Trips'), 'number'], 'cancelled' => [__('Cancelled by driver'), 'number'], 'distance' => [__('Distance (km)'), 'decimal'],
            'earnings' => [__('Earnings'), 'money'], 'commission' => [__('Commission'), 'money'],
        ];
        $totals = $this->totals($rows, $columns);
        $totals['driver'] = trans_choice(':count driver|:count drivers', count($rows));

        return [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'summary' => [
                [__('Drivers with trips'), count(array_filter($rows, fn (array $row) => $row['trips'] > 0)), 'number', 'identification', 'brand'],
                [__('Trips'), $totals['trips'], 'number', 'map-pin', 'blue'],
                [__('Driver earnings'), $totals['earnings'], 'money', 'wallet', 'violet'],
                [__('Cancelled by drivers'), $totals['cancelled'], 'number', 'x-circle', 'amber'],
            ],
        ];
    }

    /** Every day in the range as "Y-m-d", so days without rides show as zero. */
    private function days(array $range): array
    {
        return array_map(fn (CarbonInterface $day) => $day->toDateString(), CarbonPeriod::create($range[0], $range[1]->copy()->startOfDay())->toArray());
    }

    /** Sums the countable columns; the first column is labelled "Total". */
    private function totals(array $rows, array $columns): array
    {
        $rows = collect($rows);
        $totals = [];
        foreach ($columns as $key => [, $format]) {
            $totals[$key] = match ($format) {
                'number' => (int) $rows->sum($key),
                'decimal' => round((float) $rows->sum($key), 1),
                'money' => $this->money($rows->sum($key)),
                default => null,
            };
        }

        return [array_key_first($columns) => __('Total')] + $totals;
    }

    /** $part as a percentage of $whole, to one decimal place; null when $whole is zero. */
    private function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /** A database sum (null, numeric string or number) as a float rounded to MONEY_DECIMALS places. */
    private function money(mixed $amount): float
    {
        return round((float) $amount, self::MONEY_DECIMALS);
    }

    /** Short translated day labels ("Oct 4") for the chart's x-axis, one per row. */
    private function chartLabels(array $rows): array
    {
        return array_map(fn (array $row) => Carbon::parse($row['day'])->translatedFormat('M j'), $rows);
    }

    /** One Chart.js bar dataset: label, values, fill colour and rounded corners. */
    private function dataset(string $label, array $data, string $color): array
    {
        return ['label' => $label, 'data' => $data, 'backgroundColor' => $color, 'borderRadius' => 4];
    }
}
