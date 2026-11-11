<?php
declare(strict_types=1);

function revenue_today_local(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
}

function revenue_format_date(DateTimeImmutable $date): string
{
    return $date->format('Y-m-d');
}

function revenue_available_time_filters(): array
{
    return [
        'all_time' => 'No Filter',
        'today' => 'Today',
        'this_week' => 'This Week',
        'this_month' => 'This Month',
        'this_quarter' => 'This Quarter',
        'half_year' => 'Half Year',
        'financial_year' => 'Financial Year',
        'custom_range' => 'Custom Range',
    ];
}

function revenue_default_time_filter(): string
{
    return 'all_time';
}

function revenue_normalize_time_filter(?string $value): string
{
    $value = strtolower(trim((string) $value));
    $allowed = revenue_available_time_filters();
    return isset($allowed[$value]) ? $value : revenue_default_time_filter();
}

function revenue_resolve_date_range(string $timeFilter, ?string $customStart = null, ?string $customEnd = null, ?DateTimeImmutable $today = null): array
{
    $today = $today ?: revenue_today_local();
    $timeFilter = revenue_normalize_time_filter($timeFilter);

    if ($timeFilter === 'all_time') {
        return [
            'time_filter' => $timeFilter,
            'start_date' => '',
            'end_date' => '',
        ];
    }

    if ($timeFilter === 'custom_range') {
        $start = revenue_parse_input_date($customStart) ?: $today;
        $end = revenue_parse_input_date($customEnd) ?: $today;
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }
        return [
            'time_filter' => $timeFilter,
            'start_date' => revenue_format_date($start),
            'end_date' => revenue_format_date($end),
        ];
    }

    $start = $today;
    $end = $today;

    if ($timeFilter === 'this_week') {
        $weekday = (int) $today->format('N');
        $start = $today->modify('-' . ($weekday - 1) . ' days');
        $end = $start->modify('+6 days');
    } elseif ($timeFilter === 'this_month') {
        $start = $today->modify('first day of this month');
        $end = $today->modify('last day of this month');
    } elseif ($timeFilter === 'this_quarter') {
        $month = (int) $today->format('n');
        $quarterStartMonth = ((int) floor(($month - 1) / 3) * 3) + 1;
        $start = new DateTimeImmutable($today->format('Y') . '-' . str_pad((string) $quarterStartMonth, 2, '0', STR_PAD_LEFT) . '-01', $today->getTimezone());
        $end = $start->modify('+2 months')->modify('last day of this month');
    } elseif ($timeFilter === 'half_year') {
        $month = (int) $today->format('n');
        $halfStartMonth = $month <= 6 ? 1 : 7;
        $start = new DateTimeImmutable($today->format('Y') . '-' . str_pad((string) $halfStartMonth, 2, '0', STR_PAD_LEFT) . '-01', $today->getTimezone());
        $end = $start->modify('+5 months')->modify('last day of this month');
    } elseif ($timeFilter === 'financial_year') {
        $year = (int) $today->format('Y');
        $month = (int) $today->format('n');
        $fyStartYear = $month >= 4 ? $year : ($year - 1);
        $start = new DateTimeImmutable($fyStartYear . '-04-01', $today->getTimezone());
        $end = $start->modify('+11 months')->modify('last day of this month');
    }

    return [
        'time_filter' => $timeFilter,
        'start_date' => revenue_format_date($start),
        'end_date' => revenue_format_date($end),
    ];
}

function revenue_parse_input_date(?string $value): ?DateTimeImmutable
{
    $value = trim((string) $value);
    if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $value, new DateTimeZone('Asia/Kolkata'));
    return $date instanceof DateTimeImmutable ? $date : null;
}

function revenue_previous_period_range(string $startDate, string $endDate): array
{
    if (trim($startDate) === '' || trim($endDate) === '') {
        return [
            'start_date' => '',
            'end_date' => '',
        ];
    }

    $start = revenue_parse_input_date($startDate) ?: revenue_today_local();
    $end = revenue_parse_input_date($endDate) ?: revenue_today_local();
    if ($start > $end) {
        [$start, $end] = [$end, $start];
    }
    $days = (int) $start->diff($end)->days + 1;
    $prevEnd = $start->modify('-1 day');
    $prevStart = $prevEnd->modify('-' . ($days - 1) . ' days');
    return [
        'start_date' => revenue_format_date($prevStart),
        'end_date' => revenue_format_date($prevEnd),
    ];
}

function revenue_date_range_label(string $timeFilter, string $startDate, string $endDate): string
{
    if ($timeFilter === 'all_time') {
        return 'No Filter: All records';
    }

    $start = revenue_parse_input_date($startDate) ?: revenue_today_local();
    $end = revenue_parse_input_date($endDate) ?: revenue_today_local();
    $label = revenue_available_time_filters()[revenue_normalize_time_filter($timeFilter)] ?? 'Date Range';

    if ($timeFilter === 'financial_year') {
        return $label . ': FY ' . $start->format('Y') . '-' . $end->format('y');
    }

    return $label . ': ' . $start->format('M j, Y') . ' - ' . $end->format('M j, Y');
}

function revenue_growth_percentage(float $currentValue, float $previousValue): ?float
{
    if (abs($previousValue) < 0.00001) {
        return null;
    }
    return (($currentValue - $previousValue) / $previousValue) * 100;
}
