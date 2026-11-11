<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!rbac_session_has_it_console_access()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once __DIR__ . '/billing_calculator.php';

try {
    $conn = billing_db_connect();
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');
ensure_billing_schema($conn);

function pm_table_exists(mysqli $conn, string $table): bool
{
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return (bool) ($res && $res->num_rows > 0);
}

function pm_column_exists(mysqli $conn, string $table, string $column): bool
{
    $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "` LIKE '" . $conn->real_escape_string($column) . "'");
    return (bool) ($res && $res->num_rows > 0);
}

function pm_map_client_type(mysqli $conn, int $registration_id): string
{
    try {
        $cat = strtoupper((string) detect_billing_category($conn, $registration_id));
    } catch (Exception $e) {
        return 'Paid';
    }
    if ($cat === 'DYES') {
        return 'DYES';
    }
    if ($cat === 'VIP') {
        return 'VIP';
    }
    return 'Paid';
}

function pm_valid_date(?string $d): ?string
{
    return ($d !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) ? $d : null;
}

// SQL AND-clause fragments scoping a query to [from, to] (inclusive), per table's date column.
function pm_date_clause(string $dateExpr, ?string $from, ?string $to): string
{
    $clause = '';
    if ($from !== null) {
        $clause .= " AND $dateExpr >= '$from'";
    }
    if ($to !== null) {
        $clause .= " AND $dateExpr <= '$to'";
    }
    return $clause;
}

$action = $_GET['action'] ?? '';

if ($action === 'get_specialist_patients') {
    $user_id = (int) ($_GET['user_id'] ?? 0);
    $department_id = (int) ($_GET['department_id'] ?? 0);

    if ($user_id <= 0 || $department_id <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Missing user_id or department_id']);
        $conn->close();
        exit;
    }

    // Resolve the specialist's staff_id (appointments/session_allocations/registrations key off staff.staff_id, not users.id).
    $staff_id = 0;
    $st = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row) {
            $staff_id = (int) $row['staff_id'];
        }
    }

    if ($staff_id <= 0) {
        echo json_encode(['ok' => true, 'patients' => [], 'message' => 'No staff record found for this specialist yet.']);
        $conn->close();
        exit;
    }

    // list_type=assigned (default): roster + completed/billing counts are scoped to sessions within [date_from, date_to].
    // list_type=registered: roster is all-time ("ever seen by this specialist"), but the patient list is then
    // narrowed to only those whose registrations.reg_date falls within [date_from, date_to]; completed/billing
    // counts stay all-time since the date range here describes registration date, not session date.
    $list_type = (($_GET['list_type'] ?? 'assigned') === 'registered') ? 'registered' : 'assigned';
    $scopeSessionsByDate = ($list_type === 'assigned');

    $date_from = pm_valid_date($_GET['date_from'] ?? null);
    $date_to = pm_valid_date($_GET['date_to'] ?? null);
    $apptDateClause = $scopeSessionsByDate ? pm_date_clause('DATE(start_time)', $date_from, $date_to) : '';
    $allocDateClause = $scopeSessionsByDate ? pm_date_clause('scheduled_date', $date_from, $date_to) : '';
    $regDateClause = $scopeSessionsByDate ? pm_date_clause('appointment_date', $date_from, $date_to) : '';

    $hasSessionAllocations = pm_table_exists($conn, 'session_allocations');
    // session_allocations was created by several different code paths over time; not all of them
    // included a department_id column, so guard before filtering on it.
    $sessionAllocHasDept = $hasSessionAllocations && pm_column_exists($conn, 'session_allocations', 'department_id');
    $hasPatientPackages = pm_table_exists($conn, 'patient_packages');

    // 1. Roster: every registration this specialist has ever touched within this department (and, if set, within the date range).
    $regIds = [];
    $unionParts = ["SELECT DISTINCT registration_id AS rid FROM appointments WHERE staff_id = $staff_id AND department_id = $department_id" . $apptDateClause];
    if ($hasSessionAllocations) {
        $saDeptFilter = $sessionAllocHasDept ? " AND department_id = $department_id" : "";
        $unionParts[] = "SELECT DISTINCT registration_id AS rid FROM session_allocations WHERE staff_id = $staff_id" . $saDeptFilter . $allocDateClause;
    }
    // The "currently assigned" fallback only has one date (its latest booked appointment_date), so when a
    // date range is active, only include it if that date actually falls inside the range.
    $unionParts[] = "SELECT DISTINCT id AS rid FROM registrations WHERE allotted_staff_id = $staff_id AND allotted_department_id = $department_id" . $regDateClause;
    $rosterSql = implode(' UNION ', $unionParts);
    $rosterRes = $conn->query($rosterSql);
    if ($rosterRes) {
        while ($r = $rosterRes->fetch_assoc()) {
            $rid = (int) $r['rid'];
            if ($rid > 0) {
                $regIds[] = $rid;
            }
        }
    }

    // For the "Patients Registered" list, narrow the all-time roster down to whoever's registration
    // date actually falls inside the selected range.
    if ($list_type === 'registered' && !empty($regIds) && ($date_from !== null || $date_to !== null)) {
        $rosterIdList = implode(',', array_map('intval', $regIds));
        $regDateFilterClause = pm_date_clause('reg_date', $date_from, $date_to);
        $filteredRes = $conn->query("SELECT id FROM registrations WHERE id IN ($rosterIdList)" . $regDateFilterClause);
        $regIds = [];
        if ($filteredRes) {
            while ($r = $filteredRes->fetch_assoc()) {
                $regIds[] = (int) $r['id'];
            }
        }
    }

    if (empty($regIds)) {
        echo json_encode(['ok' => true, 'patients' => []]);
        $conn->close();
        exit;
    }

    $idList = implode(',', array_map('intval', $regIds));

    // 2. Patient identity.
    $names = [];
    $nameRes = $conn->query("SELECT id, full_name FROM registrations WHERE id IN ($idList)");
    if ($nameRes) {
        while ($r = $nameRes->fetch_assoc()) {
            $names[(int) $r['id']] = $r['full_name'];
        }
    }

    // 3. Completed sessions: prefer appointments; fall back to session_allocations if an id has zero appointment rows.
    $completedFromAppointments = [];
    $apptRes = $conn->query("SELECT registration_id, COUNT(*) AS cnt FROM appointments WHERE staff_id = $staff_id AND department_id = $department_id AND registration_id IN ($idList) AND status = 'Completed'" . $apptDateClause . " GROUP BY registration_id");
    if ($apptRes) {
        while ($r = $apptRes->fetch_assoc()) {
            $completedFromAppointments[(int) $r['registration_id']] = (int) $r['cnt'];
        }
    }
    $completedFromAllocations = [];
    if ($hasSessionAllocations) {
        $saDeptFilter = $sessionAllocHasDept ? " AND department_id = $department_id" : "";
        $allocRes = $conn->query("SELECT registration_id, COUNT(*) AS cnt FROM session_allocations WHERE staff_id = $staff_id" . $saDeptFilter . " AND registration_id IN ($idList) AND LOWER(status) = 'completed'" . $allocDateClause . " GROUP BY registration_id");
        if ($allocRes) {
            while ($r = $allocRes->fetch_assoc()) {
                $completedFromAllocations[(int) $r['registration_id']] = (int) $r['cnt'];
            }
        }
    }

    // 4. Per-session billing status (only appointments carry billing_status).
    $billing = [];
    $billRes = $conn->query("SELECT registration_id,
            SUM(CASE WHEN LOWER(COALESCE(billing_status,'unbilled')) IN ('invoiced','paid') THEN 1 ELSE 0 END) AS billed,
            SUM(CASE WHEN LOWER(COALESCE(billing_status,'unbilled')) = 'unbilled' THEN 1 ELSE 0 END) AS unbilled
        FROM appointments
        WHERE staff_id = $staff_id AND department_id = $department_id AND registration_id IN ($idList) AND status = 'Completed'" . $apptDateClause . "
        GROUP BY registration_id");
    if ($billRes) {
        while ($r = $billRes->fetch_assoc()) {
            $billing[(int) $r['registration_id']] = [
                'billed' => (int) $r['billed'],
                'remaining' => (int) $r['unbilled'],
            ];
        }
    }

    // 5. Package info: latest active package per patient (aggregate across physio/S&C/psych buckets).
    $packages = [];
    if ($hasPatientPackages) {
        $today = date('Y-m-d');
        $pkgRes = $conn->query("SELECT registration_id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date
            FROM patient_packages
            WHERE registration_id IN ($idList) AND status = 'Active' AND validity_end_date >= '$today'
            ORDER BY id DESC");
        if ($pkgRes) {
            while ($r = $pkgRes->fetch_assoc()) {
                $rid = (int) $r['registration_id'];
                if (isset($packages[$rid])) {
                    continue; // already have the latest (rows ordered DESC by id)
                }
                $total = (int) $r['physio_total'] + (int) $r['snc_total'] + (int) $r['psych_total'];
                $used = (int) $r['physio_used'] + (int) $r['snc_used'] + (int) $r['psych_used'];
                $packages[$rid] = [
                    'package_name' => $r['package_name'],
                    'total_sessions' => $total,
                    'used_sessions' => $used,
                    'remaining_sessions' => max(0, $total - $used),
                    'validity_end_date' => $r['validity_end_date'],
                ];
            }
        }
    }

    // 6. Assemble.
    $patients = [];
    foreach ($regIds as $rid) {
        $completed = $completedFromAppointments[$rid] ?? 0;
        if ($completed === 0 && isset($completedFromAllocations[$rid])) {
            $completed = $completedFromAllocations[$rid];
        }
        $patients[] = [
            'registration_id' => $rid,
            'name' => $names[$rid] ?? ('Registration #' . $rid),
            'completed_sessions' => $completed,
            'client_type' => pm_map_client_type($conn, $rid),
            'billing' => [
                'billed' => $billing[$rid]['billed'] ?? 0,
                'remaining' => $billing[$rid]['remaining'] ?? 0,
            ],
            'package' => $packages[$rid] ?? null,
        ];
    }

    usort($patients, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    echo json_encode(['ok' => true, 'patients' => $patients]);
    $conn->close();
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Unsupported action']);
$conn->close();
