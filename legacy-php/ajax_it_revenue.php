<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';

date_default_timezone_set('Asia/Kolkata');

$role_norm = strtolower(trim((string)rbac_session_effective_role()));
$is_it_user = isset($_SESSION['is_logged_in']) && in_array($role_norm, ['it support', 'super admin', 'admin', 'director'], true);

if (!$is_it_user) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Unauthorized. IT access required.']);
    exit;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Database connection failed.']);
    exit;
}
$conn->set_charset('utf8mb4');

ensure_user_packages_installment_columns($conn);

$inputData = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($inputData)) {
    $inputData = [];
}
$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ($inputData['action'] ?? '')));

function compute_monthly_revenue_data(mysqli $conn, string $month, int $dept_filter = 0): array
{
    // Fetch all specialists + departments
    $specialists_map = [];
    $spec_query = $conn->query("
        SELECT DISTINCT s.staff_id, s.full_name, s.user_id,
               COALESCE(d.id, 0) AS department_id,
               COALESCE(d.name, 'General / Other') AS department_name,
               COALESCE(u.role, 'Specialist') AS role,
               COALESCE(u.suspended, 0) AS suspended
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
        LEFT JOIN departments d ON (d.id = udm.department_id OR d.id = u.department_id)
        WHERE LOWER(TRIM(u.role)) NOT IN ('super admin', 'director', 'admin', 'it support', 'centre head', 'super user', 'accountant')
        ORDER BY s.full_name ASC
    ");

    if ($spec_query) {
        while ($srow = $spec_query->fetch_assoc()) {
            $sid = (int)$srow['staff_id'];
            if (!isset($specialists_map[$sid])) {
                $specialists_map[$sid] = [
                    'staff_id' => $sid,
                    'full_name' => $srow['full_name'],
                    'department_id' => (int)$srow['department_id'],
                    'department_name' => $srow['department_name'],
                    'dept_names' => $srow['department_name'],
                    'suspended' => (int)$srow['suspended'],
                    'package_revenue' => 0.0,
                    'direct_revenue' => 0.0,
                    'total_revenue' => 0.0,
                    'package_count' => 0,
                    'direct_count' => 0,
                    'total_count' => 0,
                ];
            }
        }
    }

    $unassigned_entry = [
        'staff_id' => 0,
        'full_name' => 'Unassigned / Clinic General',
        'department_id' => 0,
        'department_name' => 'General',
        'suspended' => 0,
        'package_revenue' => 0.0,
        'direct_revenue' => 0.0,
        'total_revenue' => 0.0,
        'package_count' => 0,
        'direct_count' => 0,
        'total_count' => 0,
    ];

    // 1. Package Revenue
    $pkg_where = "1=1";
    if ($month !== 'all_time') {
        $safe_m = $conn->real_escape_string($month);
        $pkg_where .= " AND (
            (ph.id IS NOT NULL AND DATE_FORMAT(ph.payment_date, '%Y-%m') = '{$safe_m}')
            OR
            (ph.id IS NULL AND NOT EXISTS (SELECT 1 FROM payment_history ph_sub WHERE ph_sub.user_package_id = up.id)
             AND DATE_FORMAT(COALESCE(up.package_start_date, DATE(up.assigned_at), DATE(r.reg_date)), '%Y-%m') = '{$safe_m}')
        )";
    }

    $pkg_sql = "
        SELECT up.id AS user_package_id,
               COALESCE(up.staff_id, 0) AS staff_id,
               s.full_name AS specialist_name,
               COALESCE(d.id, 0) AS department_id,
               COALESCE(d.name, 'General / Other') AS department_name,
               COALESCE(ph.amount_paid, NULLIF(CAST(REPLACE(r.amount_paid, ',', '') AS DECIMAL(12,2)), 0), up.package_amount) AS amount
        FROM user_packages up
        LEFT JOIN registrations r ON r.id = up.registration_id
        LEFT JOIN payment_history ph ON ph.user_package_id = up.id
        LEFT JOIN staff s ON s.staff_id = up.staff_id
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE {$pkg_where}
          AND (COALESCE(ph.amount_paid, NULLIF(CAST(REPLACE(r.amount_paid, ',', '') AS DECIMAL(12,2)), 0), up.package_amount) > 0)
    ";

    $pres = $conn->query($pkg_sql);
    if ($pres) {
        while ($p = $pres->fetch_assoc()) {
            $sid = (int)$p['staff_id'];
            $amt = (float)$p['amount'];
            if ($sid > 0 && isset($specialists_map[$sid])) {
                $specialists_map[$sid]['package_revenue'] += $amt;
                $specialists_map[$sid]['package_count']++;
            } elseif ($sid > 0) {
                $specialists_map[$sid] = [
                    'staff_id' => $sid,
                    'full_name' => $p['specialist_name'] ?: ('Specialist #' . $sid),
                    'department_id' => (int)$p['department_id'],
                    'department_name' => $p['department_name'],
                    'suspended' => 1,
                    'package_revenue' => $amt,
                    'direct_revenue' => 0.0,
                    'total_revenue' => 0.0,
                    'package_count' => 1,
                    'direct_count' => 0,
                    'total_count' => 0,
                ];
            } else {
                $unassigned_entry['package_revenue'] += $amt;
                $unassigned_entry['package_count']++;
            }
        }
    }

    // 2. Direct Revenue from payment_history
    $dir_where = "(ph.user_package_id IS NULL OR ph.user_package_id = 0) AND LOWER(TRIM(COALESCE(r.category,''))) <> 'intern'";
    if ($month !== 'all_time') {
        $safe_m = $conn->real_escape_string($month);
        $dir_where .= " AND DATE_FORMAT(ph.payment_date, '%Y-%m') = '{$safe_m}'";
    }

    $dir_sql = "
        SELECT COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0), 0) AS staff_id,
               s.full_name AS specialist_name,
               COALESCE(d.id, 0) AS department_id,
               COALESCE(d.name, 'General / Other') AS department_name,
               ph.amount_paid AS amount
        FROM payment_history ph
        INNER JOIN registrations r ON r.id = ph.registration_id
        LEFT JOIN staff s ON s.staff_id = COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0))
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE {$dir_where}
    ";

    $dres = $conn->query($dir_sql);
    if ($dres) {
        while ($d = $dres->fetch_assoc()) {
            $sid = (int)$d['staff_id'];
            $amt = (float)$d['amount'];
            if ($sid > 0 && isset($specialists_map[$sid])) {
                $specialists_map[$sid]['direct_revenue'] += $amt;
                $specialists_map[$sid]['direct_count']++;
            } elseif ($sid > 0) {
                $specialists_map[$sid] = [
                    'staff_id' => $sid,
                    'full_name' => $d['specialist_name'] ?: ('Specialist #' . $sid),
                    'department_id' => (int)$d['department_id'],
                    'department_name' => $d['department_name'],
                    'suspended' => 1,
                    'package_revenue' => 0.0,
                    'direct_revenue' => $amt,
                    'total_revenue' => 0.0,
                    'package_count' => 0,
                    'direct_count' => 1,
                    'total_count' => 0,
                ];
            } else {
                $unassigned_entry['direct_revenue'] += $amt;
                $unassigned_entry['direct_count']++;
            }
        }
    }

    // Direct payments in registrations not captured in payment_history
    $reg_where = "NOT EXISTS (SELECT 1 FROM payment_history ph2 WHERE ph2.registration_id = r.id)
                  AND NOT EXISTS (SELECT 1 FROM user_packages up2 WHERE up2.registration_id = r.id)
                  AND LOWER(TRIM(COALESCE(r.category,''))) <> 'intern'
                  AND TRIM(COALESCE(r.amount_paid,'')) <> ''
                  AND CAST(REPLACE(r.amount_paid, ',', '') AS DECIMAL(12,2)) > 0";
    if ($month !== 'all_time') {
        $safe_m = $conn->real_escape_string($month);
        $reg_where .= " AND DATE_FORMAT(r.reg_date, '%Y-%m') = '{$safe_m}'";
    }

    $reg_sql = "
        SELECT COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0), 0) AS staff_id,
               s.full_name AS specialist_name,
               COALESCE(d.id, 0) AS department_id,
               COALESCE(d.name, 'General / Other') AS department_name,
               CAST(REPLACE(r.amount_paid, ',', '') AS DECIMAL(12,2)) AS amount
        FROM registrations r
        LEFT JOIN staff s ON s.staff_id = COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0))
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE {$reg_where}
    ";

    $rres = $conn->query($reg_sql);
    if ($rres) {
        while ($r = $rres->fetch_assoc()) {
            $sid = (int)$r['staff_id'];
            $amt = (float)$r['amount'];
            if ($sid > 0 && isset($specialists_map[$sid])) {
                $specialists_map[$sid]['direct_revenue'] += $amt;
                $specialists_map[$sid]['direct_count']++;
            } elseif ($sid > 0) {
                $specialists_map[$sid] = [
                    'staff_id' => $sid,
                    'full_name' => $r['specialist_name'] ?: ('Specialist #' . $sid),
                    'department_id' => (int)$r['department_id'],
                    'department_name' => $r['department_name'],
                    'suspended' => 1,
                    'package_revenue' => 0.0,
                    'direct_revenue' => $amt,
                    'total_revenue' => 0.0,
                    'package_count' => 0,
                    'direct_count' => 1,
                    'total_count' => 0,
                ];
            } else {
                $unassigned_entry['direct_revenue'] += $amt;
                $unassigned_entry['direct_count']++;
            }
        }
    }

    $grand_total = 0.0;
    $total_package_rev = 0.0;
    $total_direct_rev = 0.0;
    $specialists_list = [];

    foreach ($specialists_map as $sid => &$spec) {
        $spec['total_revenue'] = $spec['package_revenue'] + $spec['direct_revenue'];
        $spec['total_count'] = $spec['package_count'] + $spec['direct_count'];
        $grand_total += $spec['total_revenue'];
        $total_package_rev += $spec['package_revenue'];
        $total_direct_rev += $spec['direct_revenue'];
    }
    unset($spec);

    $unassigned_entry['total_revenue'] = $unassigned_entry['package_revenue'] + $unassigned_entry['direct_revenue'];
    $unassigned_entry['total_count'] = $unassigned_entry['package_count'] + $unassigned_entry['direct_count'];
    $grand_total += $unassigned_entry['total_revenue'];
    $total_package_rev += $unassigned_entry['package_revenue'];
    $total_direct_rev += $unassigned_entry['direct_revenue'];

    foreach ($specialists_map as $sid => $spec) {
        if ($dept_filter > 0 && $spec['department_id'] !== $dept_filter) {
            continue;
        }
        $spec['percentage'] = ($grand_total > 0) ? round(($spec['total_revenue'] / $grand_total) * 100, 1) : 0;
        $specialists_list[] = $spec;
    }

    usort($specialists_list, function($a, $b) {
        if ($b['total_revenue'] == $a['total_revenue']) {
            return strcmp($a['full_name'], $b['full_name']);
        }
        return ($b['total_revenue'] > $a['total_revenue']) ? 1 : -1;
    });

    if ($unassigned_entry['total_revenue'] > 0 && ($dept_filter === 0)) {
        $unassigned_entry['percentage'] = ($grand_total > 0) ? round(($unassigned_entry['total_revenue'] / $grand_total) * 100, 1) : 0;
        $specialists_list[] = $unassigned_entry;
    }

    $top_specialist = null;
    foreach ($specialists_list as $s) {
        if ($s['staff_id'] > 0 && $s['total_revenue'] > 0) {
            $top_specialist = $s;
            break;
        }
    }

    $dept_totals = [];
    foreach ($specialists_list as $s) {
        if ($s['staff_id'] > 0) {
            $dname = $s['department_name'] ?: 'General';
            if (!isset($dept_totals[$dname])) {
                $dept_totals[$dname] = 0.0;
            }
            $dept_totals[$dname] += $s['total_revenue'];
        }
    }

    return [
        'month' => $month,
        'grand_total' => $grand_total,
        'package_revenue' => $total_package_rev,
        'direct_revenue' => $total_direct_rev,
        'active_specialists_with_rev' => count(array_filter($specialists_list, fn($x) => $x['staff_id'] > 0 && $x['total_revenue'] > 0)),
        'top_specialist' => $top_specialist,
        'specialists' => $specialists_list,
        'department_breakdown' => $dept_totals,
    ];
}

switch ($action) {

    // ─────────────────────────────────────────────────────────────────
    // 1. GET REVENUE DATA (Month-wise specialist breakdown + summary)
    // ─────────────────────────────────────────────────────────────────
    case 'get_revenue_data':
        header('Content-Type: application/json; charset=utf-8');
        $month = trim((string)($_GET['month'] ?? $inputData['month'] ?? date('Y-m')));
        if ($month !== 'all_time' && !preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $dept_filter = (int)($_GET['department_id'] ?? $inputData['department_id'] ?? 0);

        $data = compute_monthly_revenue_data($conn, $month, $dept_filter);

        // Historical months list
        $month_options = [];
        $mres = $conn->query("
            SELECT DISTINCT DATE_FORMAT(COALESCE(ph.payment_date, r.reg_date), '%Y-%m') AS ym
            FROM registrations r
            LEFT JOIN payment_history ph ON ph.registration_id = r.id
            WHERE (ph.payment_date IS NOT NULL OR r.reg_date IS NOT NULL)
            ORDER BY ym DESC
            LIMIT 24
        ");
        if ($mres) {
            while ($mr = $mres->fetch_assoc()) {
                $ym = (string)($mr['ym'] ?? '');
                if (preg_match('/^\d{4}-\d{2}$/', $ym)) {
                    $month_options[] = $ym;
                }
            }
        }
        $curr_ym = date('Y-m');
        if (!in_array($curr_ym, $month_options, true)) {
            array_unshift($month_options, $curr_ym);
        }
        $month_options = array_values(array_unique($month_options));

        echo json_encode([
            'ok' => true,
            'month' => $month,
            'month_label' => ($month === 'all_time') ? 'All Time' : date('F Y', strtotime($month . '-01')),
            'available_months' => $month_options,
            'summary' => [
                'total_revenue' => $data['grand_total'],
                'package_revenue' => $data['package_revenue'],
                'direct_revenue' => $data['direct_revenue'],
                'active_specialists_with_rev' => $data['active_specialists_with_rev'],
                'top_specialist' => $data['top_specialist'],
            ],
            'specialists' => $data['specialists'],
            'department_breakdown' => $data['department_breakdown'],
        ]);
        break;

    // ─────────────────────────────────────────────────────────────────
    // 2. LIST PACKAGE TRANSACTIONS (For viewing & assigning specialists)
    // ─────────────────────────────────────────────────────────────────
    case 'list_package_transactions':
        header('Content-Type: application/json; charset=utf-8');
        $month = trim((string)($_GET['month'] ?? ''));
        $search = trim((string)($_GET['search'] ?? ''));
        $filter_assigned = trim((string)($_GET['status'] ?? 'all'));

        $where = "1=1";
        if ($month !== '' && $month !== 'all_time' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $safe_m = $conn->real_escape_string($month);
            $where .= " AND (
                EXISTS (SELECT 1 FROM payment_history ph WHERE ph.user_package_id = up.id AND DATE_FORMAT(ph.payment_date, '%Y-%m') = '{$safe_m}')
                OR
                DATE_FORMAT(COALESCE(up.package_start_date, DATE(up.assigned_at), DATE(r.reg_date)), '%Y-%m') = '{$safe_m}'
            )";
        }

        if ($filter_assigned === 'assigned') {
            $where .= " AND up.staff_id IS NOT NULL AND up.staff_id > 0";
        } elseif ($filter_assigned === 'unassigned') {
            $where .= " AND (up.staff_id IS NULL OR up.staff_id = 0)";
        }

        if ($search !== '') {
            $s_esc = $conn->real_escape_string($search);
            $where .= " AND (r.full_name LIKE '%{$s_esc}%' OR r.phone LIKE '%{$s_esc}%' OR p.name LIKE '%{$s_esc}%' OR p.display_name LIKE '%{$s_esc}%' OR up.custom_package_name LIKE '%{$s_esc}%')";
        }

        $sql = "
            SELECT up.id AS user_package_id,
                   up.registration_id,
                   up.package_id,
                   up.staff_id,
                   COALESCE(NULLIF(TRIM(s.full_name),''), 'Unassigned') AS specialist_name,
                   COALESCE(d.name, '') AS department_name,
                   r.full_name AS athlete_name,
                   r.phone,
                   r.amount_paid AS reg_amount_paid,
                   COALESCE(p.display_name, p.name, up.custom_package_name, 'Package') AS package_name,
                   up.total_sessions,
                   up.completed_sessions,
                   up.remaining_sessions,
                   up.package_amount,
                   up.is_installment,
                   up.total_installments,
                   up.completed_installments,
                   up.package_start_date,
                   up.package_end_date,
                   up.assigned_at,
                   (SELECT COUNT(*) FROM payment_history ph WHERE ph.user_package_id = up.id) AS ph_count,
                   (SELECT COALESCE(SUM(ph.amount_paid), 0) FROM payment_history ph WHERE ph.user_package_id = up.id) AS ph_total,
                   (SELECT MAX(ph.payment_date) FROM payment_history ph WHERE ph.user_package_id = up.id) AS last_payment_date
            FROM user_packages up
            INNER JOIN registrations r ON r.id = up.registration_id
            LEFT JOIN packages p ON p.id = up.package_id
            LEFT JOIN staff s ON s.staff_id = up.staff_id
            LEFT JOIN users u ON u.id = s.user_id
            LEFT JOIN departments d ON d.id = u.department_id
            WHERE {$where}
            ORDER BY up.id DESC
            LIMIT 200
        ";

        $res = $conn->query($sql);
        $packages = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $ph_count = (int)$r['ph_count'];
                $ph_total = (float)$r['ph_total'];
                $pkg_amount = (float)$r['package_amount'];
                $reg_paid = (float)preg_replace('/[^0-9.]/', '', (string)$r['reg_amount_paid']);

                $paid_amount = ($ph_count > 0) ? $ph_total : ($reg_paid > 0 ? $reg_paid : $pkg_amount);

                $packages[] = [
                    'user_package_id' => (int)$r['user_package_id'],
                    'registration_id' => (int)$r['registration_id'],
                    'athlete_name' => $r['athlete_name'],
                    'phone' => $r['phone'],
                    'package_name' => $r['package_name'],
                    'total_sessions' => (int)$r['total_sessions'],
                    'completed_sessions' => (int)$r['completed_sessions'],
                    'remaining_sessions' => (int)$r['remaining_sessions'],
                    'package_amount' => $pkg_amount,
                    'paid_amount' => $paid_amount,
                    'staff_id' => (int)($r['staff_id'] ?? 0),
                    'specialist_name' => $r['specialist_name'],
                    'department_name' => $r['department_name'],
                    'is_installment' => (int)$r['is_installment'],
                    'total_installments' => (int)$r['total_installments'],
                    'completed_installments' => (int)$r['completed_installments'],
                    'package_start_date' => $r['package_start_date'] ?: date('Y-m-d', strtotime($r['assigned_at'])),
                    'package_end_date' => $r['package_end_date'],
                    'last_payment_date' => $r['last_payment_date'] ?: $r['assigned_at'],
                ];
            }
        }

        echo json_encode(['ok' => true, 'packages' => $packages]);
        break;

    // ─────────────────────────────────────────────────────────────────
    // 3. ASSIGN SPECIALIST TO PACKAGE
    // ─────────────────────────────────────────────────────────────────
    case 'assign_package_specialist':
        header('Content-Type: application/json; charset=utf-8');
        $user_package_id = (int)($inputData['user_package_id'] ?? $_POST['user_package_id'] ?? 0);
        $staff_id = (int)($inputData['staff_id'] ?? $_POST['staff_id'] ?? 0);

        if ($user_package_id <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Invalid package ID.']);
            exit;
        }

        $staff_param = ($staff_id > 0) ? $staff_id : null;
        $stmt = $conn->prepare("UPDATE user_packages SET staff_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        if (!$stmt) {
            echo json_encode(['ok' => false, 'message' => 'Database error preparing assignment.']);
            exit;
        }

        $stmt->bind_param("ii", $staff_param, $user_package_id);
        if ($stmt->execute()) {
            $stmt->close();
            $spec_name = 'Unassigned';
            $dept_name = '';
            if ($staff_id > 0) {
                $sq = $conn->query("
                    SELECT s.full_name, COALESCE(d.name, '') AS dept_name
                    FROM staff s
                    LEFT JOIN users u ON u.id = s.user_id
                    LEFT JOIN departments d ON d.id = u.department_id
                    WHERE s.staff_id = {$staff_id}
                    LIMIT 1
                ");
                if ($sq && ($sr = $sq->fetch_assoc())) {
                    $spec_name = $sr['full_name'];
                    $dept_name = $sr['dept_name'];
                }
                // Also sync to registrations.allotted_staff_id if empty
                $conn->query("UPDATE registrations r INNER JOIN user_packages up ON up.registration_id = r.id SET r.allotted_staff_id = {$staff_id} WHERE up.id = {$user_package_id} AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0)");
            }

            echo json_encode([
                'ok' => true,
                'message' => "Package successfully assigned to {$spec_name}. Revenue credited immediately.",
                'user_package_id' => $user_package_id,
                'staff_id' => $staff_id,
                'specialist_name' => $spec_name,
                'department_name' => $dept_name,
            ]);
        } else {
            $stmt->close();
            echo json_encode(['ok' => false, 'message' => 'Failed to update package specialist.']);
        }
        break;

    // ─────────────────────────────────────────────────────────────────
    // 4. DRILL-DOWN: SPECIALIST TRANSACTIONS IN MONTH
    // ─────────────────────────────────────────────────────────────────
    case 'get_specialist_transactions':
        header('Content-Type: application/json; charset=utf-8');
        $staff_id = (int)($_GET['staff_id'] ?? $inputData['staff_id'] ?? 0);
        $month = trim((string)($_GET['month'] ?? $inputData['month'] ?? date('Y-m')));
        if ($month !== 'all_time' && !preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        $transactions = [];

        // 1. Packages credited to this specialist
        $pkg_where = ($staff_id > 0) ? "up.staff_id = {$staff_id}" : "(up.staff_id IS NULL OR up.staff_id = 0)";
        if ($month !== 'all_time') {
            $safe_m = $conn->real_escape_string($month);
            $pkg_where .= " AND (
                (ph.id IS NOT NULL AND DATE_FORMAT(ph.payment_date, '%Y-%m') = '{$safe_m}')
                OR
                (ph.id IS NULL AND NOT EXISTS (SELECT 1 FROM payment_history ph_sub WHERE ph_sub.user_package_id = up.id)
                 AND DATE_FORMAT(COALESCE(up.package_start_date, DATE(up.assigned_at), DATE(r.reg_date)), '%Y-%m') = '{$safe_m}')
            )";
        }

        $psql = "
            SELECT 'Package' AS tx_type,
                   r.id AS registration_id,
                   r.full_name AS athlete_name,
                   r.category,
                   COALESCE(p.display_name, p.name, up.custom_package_name, 'Package') AS description,
                   COALESCE(ph.amount_paid, NULLIF(CAST(REPLACE(r.amount_paid, ',', '') AS DECIMAL(12,2)), 0), up.package_amount) AS amount,
                   COALESCE(ph.payment_mode, r.payment_mode, 'Paid') AS payment_mode,
                   COALESCE(ph.utr_no, r.utr_no, '—') AS utr_no,
                   COALESCE(ph.payment_date, up.package_start_date, up.assigned_at, r.reg_date) AS tx_date
            FROM user_packages up
            INNER JOIN registrations r ON r.id = up.registration_id
            LEFT JOIN packages p ON p.id = up.package_id
            LEFT JOIN payment_history ph ON ph.user_package_id = up.id
            WHERE {$pkg_where}
              AND (COALESCE(ph.amount_paid, NULLIF(CAST(REPLACE(r.amount_paid, ',', '') AS DECIMAL(12,2)), 0), up.package_amount) > 0)
        ";
        $pq = $conn->query($psql);
        if ($pq) {
            while ($pr = $pq->fetch_assoc()) {
                $transactions[] = [
                    'tx_type' => '📦 Package',
                    'athlete_name' => $pr['athlete_name'],
                    'category' => ucfirst($pr['category'] ?: 'Athlete'),
                    'description' => $pr['description'],
                    'amount' => (float)$pr['amount'],
                    'payment_mode' => $pr['payment_mode'],
                    'utr_no' => $pr['utr_no'] ?: '—',
                    'tx_date' => date('d M Y, h:i A', strtotime($pr['tx_date'])),
                ];
            }
        }

        // 2. Direct / Consultation sessions
        $dir_where = ($staff_id > 0)
            ? "COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0), 0) = {$staff_id}"
            : "COALESCE(NULLIF(r.allotted_staff_id, 0), NULLIF(r.counsellor_staff_id, 0), 0) = 0";
        $dir_where .= " AND (ph.user_package_id IS NULL OR ph.user_package_id = 0) AND LOWER(TRIM(COALESCE(r.category,''))) <> 'intern'";
        if ($month !== 'all_time') {
            $safe_m = $conn->real_escape_string($month);
            $dir_where .= " AND DATE_FORMAT(ph.payment_date, '%Y-%m') = '{$safe_m}'";
        }

        $dsql = "
            SELECT 'Direct Session' AS tx_type,
                   r.id AS registration_id,
                   r.full_name AS athlete_name,
                   r.category,
                   COALESCE(NULLIF(TRIM(ph.description),''), NULLIF(TRIM(r.billing_description),''), 'Sports Science Session') AS description,
                   ph.amount_paid AS amount,
                   ph.payment_mode,
                   COALESCE(ph.utr_no, '—') AS utr_no,
                   ph.payment_date AS tx_date
            FROM payment_history ph
            INNER JOIN registrations r ON r.id = ph.registration_id
            WHERE {$dir_where}
        ";
        $dq = $conn->query($dsql);
        if ($dq) {
            while ($dr = $dq->fetch_assoc()) {
                $transactions[] = [
                    'tx_type' => '🩺 Direct Session',
                    'athlete_name' => $dr['athlete_name'],
                    'category' => ucfirst($dr['category'] ?: 'Athlete'),
                    'description' => $dr['description'],
                    'amount' => (float)$dr['amount'],
                    'payment_mode' => $dr['payment_mode'],
                    'utr_no' => $dr['utr_no'] ?: '—',
                    'tx_date' => date('d M Y, h:i A', strtotime($dr['tx_date'])),
                ];
            }
        }

        usort($transactions, fn($a, $b) => strtotime($b['tx_date']) <=> strtotime($a['tx_date']));

        $spec_name = 'Unassigned';
        if ($staff_id > 0) {
            $stq = $conn->query("SELECT full_name FROM staff WHERE staff_id = {$staff_id} LIMIT 1");
            if ($stq && ($str = $stq->fetch_assoc())) {
                $spec_name = $str['full_name'];
            }
        }

        echo json_encode([
            'ok' => true,
            'specialist_name' => $spec_name,
            'month' => $month,
            'month_label' => ($month === 'all_time') ? 'All Time' : date('F Y', strtotime($month . '-01')),
            'total_amount' => array_sum(array_column($transactions, 'amount')),
            'count' => count($transactions),
            'transactions' => $transactions,
        ]);
        break;

    // ─────────────────────────────────────────────────────────────────
    // 5. EXPORT CSV REPORT
    // ─────────────────────────────────────────────────────────────────
    case 'export_csv':
        $month = trim((string)($_GET['month'] ?? date('Y-m')));
        $dept_filter = (int)($_GET['department_id'] ?? 0);
        $data = compute_monthly_revenue_data($conn, $month, $dept_filter);

        $filename = "Specialist_Revenue_Report_{$month}.csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Specialist ID', 'Specialist Name', 'Department', 'Status', 'Package Revenue (INR)', 'Direct Revenue (INR)', 'Total Revenue (INR)', 'Package Count', 'Direct Count', 'Total Transactions', '% Share'], ',', '"', "\\");

        foreach ($data['specialists'] as $s) {
            fputcsv($out, [
                $s['staff_id'] > 0 ? (string)$s['staff_id'] : '—',
                $s['full_name'],
                $s['department_name'],
                $s['staff_id'] > 0 ? ($s['suspended'] ? 'Suspended' : 'Active') : 'General',
                number_format($s['package_revenue'], 2, '.', ''),
                number_format($s['direct_revenue'], 2, '.', ''),
                number_format($s['total_revenue'], 2, '.', ''),
                (string)$s['package_count'],
                (string)$s['direct_count'],
                (string)$s['total_count'],
                $s['percentage'] . '%',
            ], ',', '"', "\\");
        }
        fclose($out);
        exit;

    default:
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Invalid action.']);
        break;
}

$conn->close();
