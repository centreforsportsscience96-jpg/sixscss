<?php
/**
 * Public booking rules: specialists are treated as available on any day except
 * Sundays, IT-declared holidays (staff_holidays), and approved consultant leave
 * (handled separately via consultant_leave_helper).
 */
declare(strict_types=1);

require_once __DIR__ . '/national_holidays.php';

/**
 * @return string|null Error message if $ymd cannot be used for booking; null if the calendar date is allowed
 */
function scheduling_calendar_date_blocks_booking(mysqli $conn, string $ymd): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
        return 'Invalid date.';
    }
    $ts = strtotime($ymd);
    if (!$ts || date('Y-m-d', $ts) !== $ymd) {
        return 'Invalid date.';
    }
    if ((int) date('w', $ts) === 0) {
        return 'Appointments cannot be booked on Sundays.';
    }

    $nationalHolidayLabel = national_holidays_resolve_label($conn, $ymd);
    if ($nationalHolidayLabel !== '') {
        return $nationalHolidayLabel . ' is a mandatory holiday. Booking is not available.';
    }

    $tbl = $conn->query("SHOW TABLES LIKE 'staff_holidays'");
    if ($tbl && $tbl->num_rows > 0) {
        $h = $conn->prepare('SELECT holiday_name FROM staff_holidays WHERE holiday_date = ? LIMIT 1');
        if ($h) {
            $h->bind_param('s', $ymd);
            $h->execute();
            $hr = $h->get_result();
            if ($hr && ($row = $hr->fetch_assoc())) {
                $h->close();
                $label = trim((string)($row['holiday_name'] ?? ''));
                if ($label !== '') return $label . ' is a declared holiday. Booking is not available.';
                return 'This date is a declared holiday. Booking is not available.';
            }
            $h->close();
        }
    }

    return null;
}
