<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/department_session_helpers.php';

/**
 * One-time backfill runner for missing appointments rows.
 *
 * Safe defaults:
 * - dry-run by default (no writes)
 * - requires explicit apply flag
 *
 * CLI examples:
 * - php backfill_missing_appointments_history.php
 * - php backfill_missing_appointments_history.php --apply
 * - php backfill_missing_appointments_history.php --apply --limit=2000
 *
 * Web examples (admin-only):
 * - /backfill_missing_appointments_history.php
 * - /backfill_missing_appointments_history.php?apply=1&limit=2000
 */

function backfill_arg_value(string $name, ?array $argv = null): ?string
{
    if (!is_array($argv)) {
        return null;
    }
    foreach ($argv as $arg) {
        if (strpos($arg, $name . '=') === 0) {
            return (string)substr($arg, strlen($name) + 1);
        }
    }
    return null;
}

function backfill_count_missing_appointments(mysqli $conn, int $limitPerSource): array
{
    $limitPerSource = max(1, (int)$limitPerSource);
    $fromAlloc = 0;
    $fromReq = 0;

    $saTable = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($saTable && $saTable->num_rows > 0) {
        dept_session_ensure_session_allocations_department_column($conn);
        $sql = "
            SELECT COUNT(*) AS c
            FROM (
                SELECT sa.registration_id, sa.staff_id, sa.department_id, sa.scheduled_date, sa.scheduled_time
                FROM session_allocations sa
                WHERE COALESCE(sa.session_type, 'regular') = 'regular'
                  AND LOWER(COALESCE(sa.status,'')) != 'cancelled'
                  AND sa.registration_id > 0
                  AND sa.staff_id > 0
                ORDER BY sa.scheduled_date DESC, sa.scheduled_time DESC, sa.id DESC
                LIMIT " . (int)$limitPerSource . "
            ) x
            WHERE NOT EXISTS (
                SELECT 1
                FROM appointments a
                WHERE a.registration_id = x.registration_id
                  AND a.staff_id = x.staff_id
                  AND COALESCE(a.status, '') != 'Cancelled'
                  AND DATE(a.start_time) = x.scheduled_date
                  AND TIME(a.start_time) = TIME(x.scheduled_time)
            )
        ";
        $r = $conn->query($sql);
        $fromAlloc = $r ? (int)($r->fetch_assoc()['c'] ?? 0) : 0;
    }

    $arTable = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($arTable && $arTable->num_rows > 0) {
        $sql = "
            SELECT COUNT(*) AS c
            FROM (
                SELECT ar.registration_id, ar.assigned_staff_id AS staff_id, ar.requested_date, ar.slot_start_time
                FROM appointment_requests ar
                WHERE ar.registration_id > 0
                  AND COALESCE(ar.assigned_staff_id, 0) > 0
                  AND LOWER(COALESCE(ar.status,'')) NOT IN ('cancelled', 'rejected')
                ORDER BY ar.requested_date DESC, ar.slot_start_time DESC, ar.id DESC
                LIMIT " . (int)$limitPerSource . "
            ) x
            WHERE NOT EXISTS (
                SELECT 1
                FROM appointments a
                WHERE a.registration_id = x.registration_id
                  AND a.staff_id = x.staff_id
                  AND COALESCE(a.status, '') != 'Cancelled'
                  AND DATE(a.start_time) = x.requested_date
                  AND TIME(a.start_time) = TIME(x.slot_start_time)
            )
        ";
        $r = $conn->query($sql);
        $fromReq = $r ? (int)($r->fetch_assoc()['c'] ?? 0) : 0;
    }

    return [
        'from_allocations' => $fromAlloc,
        'from_requests' => $fromReq,
        'total' => $fromAlloc + $fromReq,
    ];
}

$isCli = (PHP_SAPI === 'cli');
$argvSafe = $isCli ? ($argv ?? []) : null;

$apply = false;
$limit = 5000;

if ($isCli) {
    $apply = in_array('--apply', $argvSafe, true);
    $limitArg = backfill_arg_value('--limit', $argvSafe);
    if ($limitArg !== null && ctype_digit($limitArg)) {
        $limit = (int)$limitArg;
    }
} else {
    require_once __DIR__ . '/includes/session_init.php';
    $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
    $allowed = ['super admin', 'admin', 'director', 'it support'];
    if (!isset($_SESSION['is_logged_in']) || !in_array($role, $allowed, true)) {
        http_response_code(403);
        echo "Unauthorized";
        exit;
    }
    $apply = (string)($_GET['apply'] ?? '') === '1';
    $limitRaw = (string)($_GET['limit'] ?? '');
    if ($limitRaw !== '' && ctype_digit($limitRaw)) {
        $limit = (int)$limitRaw;
    }
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    $msg = "Database connection failed.";
    if ($isCli) {
        fwrite(STDERR, $msg . PHP_EOL);
    } else {
        echo $msg;
    }
    exit(1);
}
$conn->set_charset('utf8mb4');

$preview = backfill_count_missing_appointments($conn, $limit);

if (!$apply) {
    $out = [
        'mode' => 'dry_run',
        'limit_per_source' => $limit,
        'missing_candidates' => $preview,
        'next_step' => $isCli
            ? 'Re-run with --apply to insert missing appointments.'
            : 'Call with ?apply=1 to insert missing appointments.',
    ];
    if ($isCli) {
        echo json_encode($out, JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($out);
    }
    $conn->close();
    exit(0);
}

$conn->begin_transaction();
try {
    $result = dept_session_backfill_missing_appointments_from_history($conn, $limit);
    $conn->commit();
} catch (Throwable $t) {
    $conn->rollback();
    $conn->close();
    $msg = ['mode' => 'apply', 'ok' => false, 'error' => $t->getMessage()];
    if ($isCli) {
        echo json_encode($msg, JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($msg);
    }
    exit(1);
}

$response = [
    'mode' => 'apply',
    'ok' => true,
    'limit_per_source' => $limit,
    'preview_before_apply' => $preview,
    'result' => $result,
];

if ($isCli) {
    echo json_encode($response, JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response);
}

$conn->close();
