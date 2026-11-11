<?php
/**
 * Monthly cohort helpers: active batch follows "1st Monday" visibility rule.
 */

/**
 * Active batch month (YYYY-MM): current month only after its 1st Monday; otherwise previous month.
 */
function getActiveBatchMonth(): string
{
    $ts = time();
    $firstMonday = strtotime('first monday of ' . date('F Y', $ts));
    if ($firstMonday === false) {
        return date('Y-m', $ts);
    }
    $today = strtotime(date('Y-m-d', $ts));
    $mondayDay = strtotime(date('Y-m-d', $firstMonday));
    if ($today < $mondayDay) {
        $prevMonth = strtotime('first day of last month', strtotime(date('Y-m-01', $ts)));

        return date('Y-m', $prevMonth);
    }

    return date('Y-m', $ts);
}

/**
 * Normalize ?batch= to YYYY-MM or fall back to default (typically getActiveBatchMonth()).
 */
function resolveInternCohortBatch(?string $getBatch, string $defaultYm): string
{
    $t = trim((string) $getBatch);
    if (preg_match('/^\d{4}-\d{2}$/', $t)) {
        return $t;
    }

    return $defaultYm;
}

/**
 * Whether calendar month YYYY-MM is strictly after the current calendar month.
 */
function isFutureCohortMonth(string $ym): bool
{
    return $ym > date('Y-m');
}

/**
 * Whether this cohort month is "visible" (on/after the 1st Monday of that month).
 */
function isCohortMonthPubliclyVisible(string $ym): bool
{
    if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
        return false;
    }
    $ts = strtotime($ym . '-01');
    if ($ts === false) {
        return false;
    }
    $firstMonday = strtotime('first monday of ' . date('F Y', $ts));
    if ($firstMonday === false) {
        return false;
    }
    $today = strtotime(date('Y-m-d'));

    return $today >= strtotime(date('Y-m-d', $firstMonday));
}

/**
 * Human label e.g. "March 2026" for YYYY-MM.
 */
function formatInternCohortMonthLabel(string $ym): string
{
    $ts = strtotime($ym . '-01');

    return $ts ? date('F Y', $ts) : $ym;
}

/**
 * First Monday of the given YYYY-MM, formatted for UI.
 */
function formatFirstMondayOfCohortMonth(string $ym): string
{
    $ts = strtotime($ym . '-01');
    if ($ts === false) {
        return '';
    }
    $firstMonday = strtotime('first monday of ' . date('F Y', $ts));

    return $firstMonday ? date('F j, Y', $firstMonday) : '';
}

/**
 * Distinct registration cohort months for interns, newest first. [ 'YYYY-MM' => 'March 2026', ... ]
 *
 * @return array<string, string>
 */
function fetchInternCohortMonthOptions(mysqli $conn): array
{
    $out = [];
    $q = $conn->query("SELECT DISTINCT DATE_FORMAT(reg_date, '%Y-%m') AS ym
        FROM registrations
        WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern'
          AND reg_date IS NOT NULL
        ORDER BY ym DESC");
    if ($q && $q->num_rows > 0) {
        while ($row = $q->fetch_assoc()) {
            $ym = trim((string) ($row['ym'] ?? ''));
            if (preg_match('/^\d{4}-\d{2}$/', $ym)) {
                $out[$ym] = formatInternCohortMonthLabel($ym);
            }
        }
    }

    return $out;
}

/**
 * Whether to show the "visible starting 1st Monday" empty state.
 */
function shouldShowCohortVisibilityEmptyMessage(string $selectedYm, int $rowCount): bool
{
    if ($rowCount > 0) {
        return false;
    }
    if (isFutureCohortMonth($selectedYm)) {
        return true;
    }
    if (!isCohortMonthPubliclyVisible($selectedYm)) {
        return true;
    }

    return false;
}
