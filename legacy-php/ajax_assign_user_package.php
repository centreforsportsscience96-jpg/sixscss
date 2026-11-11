<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=utf-8');

// Ensure user has necessary management/admin access
$has_access = isset($_SESSION['is_logged_in']) && (
    (function_exists('rbac_session_has_it_console_access') && rbac_session_has_it_console_access()) ||
    (function_exists('rbac_user_is_admin_equivalent') && rbac_user_is_admin_equivalent()) ||
    (function_exists('rbac_session_effective_role') && in_array(rbac_session_effective_role(), ['Super Admin', 'Director', 'Centre Head', 'Admin', 'IT Support', 'Front Desk', 'Frontdesk'], true))
);

if (!$has_access) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+05:30'");

require_once __DIR__ . '/includes/patient_package_helpers.php';
require_once __DIR__ . '/billing_calculator.php';
if (function_exists('ensure_user_packages_installment_columns')) { ensure_user_packages_installment_columns($conn); }

/**
 * Safely compute package expiration date without PHP DateTime month overflow bugs.
 */
function compute_safe_package_end_date(string $startDateStr, int $months = 1, int $weeks = 0, int $days = 0): string
{
    try {
        $start = new DateTime($startDateStr);
    } catch (Throwable $e) {
        $start = new DateTime();
    }

    if ($weeks > 0) {
        $start->modify("+{$weeks} week");
        return $start->format('Y-m-d');
    }
    if ($days > 0) {
        $start->modify("+{$days} day");
        return $start->format('Y-m-d');
    }

    $months = max(1, $months);
    $day = (int)$start->format('d');
    $month = (int)$start->format('m');
    $year = (int)$start->format('Y');

    $targetMonth = $month + $months;
    $targetYear = $year + (int)floor(($targetMonth - 1) / 12);
    $targetMonth = (($targetMonth - 1) % 12) + 1;

    $daysInTargetMonth = (int)date('t', strtotime(sprintf('%04d-%02d-01', $targetYear, $targetMonth)));
    $clampedDay = min($day, $daysInTargetMonth);

    return sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $clampedDay);
}

/**
 * Synchronizes package state across patient_packages and registrations
 */
function sync_assigned_package_to_patient_and_registration(
    mysqli $conn,
    int $registrationId,
    string $packageName,
    int $totalSessions,
    string $startDate,
    string $endDate
): void {
    if ($registrationId <= 0) {
        return;
    }

    // Determine department quota distribution
    $catTotals = patient_package_catalog_session_totals($packageName, $conn);
    $scaled = patient_package_scale_catalog_to_total($catTotals, $totalSessions);
    $physioTotal = (int)($scaled['physio'] ?? 0);
    $sncTotal = (int)($scaled['snc'] ?? 0);
    $psychTotal = (int)($scaled['psych'] ?? 0);

    // 1. Sync to patient_packages if table exists
    $chk_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($chk_pp && $chk_pp->num_rows > 0) {
        $p_used = patient_package_count_dept_active_allocations($conn, $registrationId, 'physio', $startDate . ' 00:00:00');
        $s_used = patient_package_count_dept_active_allocations($conn, $registrationId, 'snc', $startDate . ' 00:00:00');
        $y_used = patient_package_count_dept_active_allocations($conn, $registrationId, 'psych', $startDate . ' 00:00:00');

        $p_used = min($p_used, $physioTotal);
        $s_used = min($s_used, $sncTotal);
        $y_used = min($y_used, $psychTotal);

        $status = ($p_used >= $physioTotal && $s_used >= $sncTotal && $y_used >= $psychTotal && $totalSessions > 0) ? 'Completed' : 'Active';

        $stmt_find = $conn->prepare("SELECT id FROM patient_packages WHERE registration_id = ? AND LOWER(TRIM(COALESCE(status,''))) = 'active' ORDER BY id DESC LIMIT 1");
        if ($stmt_find) {
            $stmt_find->bind_param("i", $registrationId);
            $stmt_find->execute();
            $res = $stmt_find->get_result();
            $existing_pp = $res ? $res->fetch_assoc() : null;
            $stmt_find->close();

            if ($existing_pp) {
                $pp_id = (int)$existing_pp['id'];
                $u_pp = $conn->prepare("UPDATE patient_packages SET package_name = ?, physio_total = ?, physio_used = ?, snc_total = ?, snc_used = ?, psych_total = ?, psych_used = ?, validity_end_date = ?, status = ? WHERE id = ?");
                if ($u_pp) {
                    $u_pp->bind_param("siiiiisssi", $packageName, $physioTotal, $p_used, $sncTotal, $s_used, $psychTotal, $y_used, $endDate, $status, $pp_id);
                    $u_pp->execute();
                    $u_pp->close();
                }
            } else {
                $i_pp = $conn->prepare("INSERT INTO patient_packages (registration_id, package_name, physio_total, physio_used, snc_total, snc_used, psych_total, psych_used, validity_end_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if ($i_pp) {
                    $i_pp->bind_param("isiiiiisss", $registrationId, $packageName, $physioTotal, $p_used, $sncTotal, $s_used, $psychTotal, $y_used, $endDate, $status);
                    $i_pp->execute();
                    $i_pp->close();
                }
            }
        }
    }

    // 2. Sync to registrations
    $u_reg = $conn->prepare("UPDATE registrations SET package_selected = ?, package_physio_sessions = ?, package_snc_sessions = ?, package_psych_sessions = ? WHERE id = ?");
    if ($u_reg) {
        $u_reg->bind_param("siiii", $packageName, $physioTotal, $sncTotal, $psychTotal, $registrationId);
        $u_reg->execute();
        $u_reg->close();
    }
}

$inputData = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($inputData)) {
    $inputData = [];
}
$action = $_GET['action'] ?? $_POST['action'] ?? ($inputData['action'] ?? '');

// ── ASSIGN SPECIALIST TO PACKAGE ACTION ─────────────────────────────
if ($action === 'assign_specialist') {
    $user_package_id = isset($_POST['user_package_id']) ? (int)$_POST['user_package_id'] : (int)($inputData['user_package_id'] ?? 0);
    $staff_id = isset($_POST['staff_id']) ? (int)$_POST['staff_id'] : (int)($inputData['staff_id'] ?? 0);

    if ($user_package_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid or missing package ID.']);
        exit;
    }

    $staff_param = ($staff_id > 0) ? $staff_id : null;
    $stmt = $conn->prepare("UPDATE user_packages SET staff_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("ii", $staff_param, $user_package_id);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            $spec_name = 'Unassigned';
            if ($staff_id > 0) {
                $st_name = $conn->query("SELECT full_name FROM staff WHERE staff_id = {$staff_id} LIMIT 1");
                if ($st_name && ($r_n = $st_name->fetch_assoc())) {
                    $spec_name = $r_n['full_name'];
                }
                // Also sync to registrations.allotted_staff_id if currently empty
                $conn->query("UPDATE registrations r INNER JOIN user_packages up ON up.registration_id = r.id SET r.allotted_staff_id = {$staff_id} WHERE up.id = {$user_package_id} AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0)");
            }
            echo json_encode([
                'success' => true,
                'message' => 'Specialist assigned successfully.',
                'staff_id' => $staff_id,
                'specialist_name' => $spec_name
            ]);
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Failed to assign specialist to package.']);
    exit;
}

// ── GET ACTION ────────────────────────────────────────────────────────
if ($action === 'get') {
    $registration_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : (int)($inputData['registration_id'] ?? 0);
    if ($registration_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid or missing registration ID.']);
        exit;
    }

    // Synchronize package session counts with current booked appointments
    patient_package_sync_user_package($conn, $registration_id);

    $stmt = $conn->prepare("
        SELECT up.id AS user_package_id, up.package_id, up.staff_id, up.total_sessions, up.completed_sessions, up.remaining_sessions,
               up.custom_package_name, up.custom_total_months, up.package_start_date, up.package_end_date, up.package_amount,
               p.name AS package_name, p.display_name AS package_display_name,
               s.full_name AS specialist_name
        FROM user_packages up
        LEFT JOIN packages p ON p.id = up.package_id
        LEFT JOIN staff s ON s.staff_id = up.staff_id
        WHERE up.registration_id = ?
        ORDER BY up.id DESC
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("i", $registration_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            echo json_encode([
                'success' => true,
                'has_package' => true,
                'user_package_id' => (int)$row['user_package_id'],
                'package_id' => (int)$row['package_id'],
                'package_name' => $row['package_name'] ?? '',
                'package_display_name' => $row['package_display_name'] ?? ($row['package_name'] ?? ''),
                'custom_package_name' => $row['custom_package_name'],
                'total_sessions' => (int)$row['total_sessions'],
                'staff_id' => (int)($row['staff_id'] ?? 0),
                'specialist_name' => $row['specialist_name'] ?? '',
                'completed_sessions' => (int)$row['completed_sessions'],
                'remaining_sessions' => (int)$row['remaining_sessions'],
                'custom_total_months' => (int)($row['custom_total_months'] ?? 1),
                'package_start_date' => $row['package_start_date'] ?? '',
                'package_end_date' => $row['package_end_date'] ?? '',
                'package_amount' => (float)($row['package_amount'] ?? 0.00)
            ]);
        } else {
            echo json_encode([
                'success' => true,
                'has_package' => false,
                'package_id' => null,
                'total_sessions' => 0,
                'completed_sessions' => 0,
                'remaining_sessions' => 0
            ]);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }

// ── ASSIGN ACTION ─────────────────────────────────────────────────────
} elseif ($action === 'assign') {
    $data = $inputData;

    $registration_id = isset($data['registration_id']) ? (int)$data['registration_id'] : 0;
    $package_id = isset($data['package_id']) ? (int)$data['package_id'] : 0;
    $total_sessions = isset($data['total_sessions']) ? (int)$data['total_sessions'] : 0;

    if ($registration_id <= 0 || $package_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Missing registration ID or package selection.']);
        exit;
    }

    // Verify package exists
    $stmt = $conn->prepare("SELECT id, name, display_name, duration_info, price FROM packages WHERE id = ?");
    $stmt->bind_param("i", $package_id);
    $stmt->execute();
    $pkg_res = $stmt->get_result();

    if (!$pkg_res || $pkg_res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Selected package does not exist in catalog.']);
        $stmt->close();
        exit;
    }

    $pkg_data = $pkg_res->fetch_assoc();
    $stmt->close();

    $is_custom = strtolower(trim((string)($pkg_data['name'] ?? ''))) === 'custom_package';

    $package_start_date = date('Y-m-d');
    $package_end_date = null;
    $custom_package_name = null;
    $custom_total_months = 1;
    $package_amount = 0.00;
    $total_packages_sessions = 0;

    if ($is_custom) {
        $total_packages_sessions = max(1, $total_sessions);
        $custom_package_name = isset($data['custom_package_name']) ? trim((string)$data['custom_package_name']) : 'Custom Package';
        $custom_total_months = isset($data['custom_total_months']) ? max(1, (int)$data['custom_total_months']) : 1;
        $package_start_date = !empty($data['package_start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($data['package_start_date']))
            ? trim($data['package_start_date'])
            : date('Y-m-d');
        $package_amount = isset($data['package_amount']) ? max(0.0, (float)$data['package_amount']) : 0.00;
        $package_end_date = compute_safe_package_end_date($package_start_date, $custom_total_months);
    } else {
        $total_packages_sessions = patient_package_extract_sessions($pkg_data['duration_info'] ?? '');
        $package_amount = (float)($pkg_data['price'] ?? 0.00);

        if (!empty($data['package_start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($data['package_start_date']))) {
            $package_start_date = trim($data['package_start_date']);
        }
        if (isset($data['total_sessions']) && (int)$data['total_sessions'] > 0) {
            $total_packages_sessions = (int)$data['total_sessions'];
        }
        if (isset($data['package_amount']) && is_numeric($data['package_amount'])) {
            $package_amount = max(0.0, (float)$data['package_amount']);
        }
        if (isset($data['custom_total_months']) && (int)$data['custom_total_months'] > 0) {
            $custom_total_months = (int)$data['custom_total_months'];
        }

        $pkg_name_lower = strtolower($pkg_data['name'] ?? '');
        $dur_info_lower = strtolower($pkg_data['duration_info'] ?? '');

        $months = $custom_total_months;
        $weeks = 0;
        $days = 0;

        if (!isset($data['custom_total_months']) || (int)$data['custom_total_months'] <= 0) {
            $months = 1;
            if (preg_match('/(\d+)\s*month/', $pkg_name_lower, $m) || preg_match('/(\d+)\s*month/', $dur_info_lower, $m)) {
                $months = (int)$m[1];
            } elseif (preg_match('/(\d+)\s*week/', $pkg_name_lower, $m) || preg_match('/(\d+)\s*week/', $dur_info_lower, $m)) {
                $weeks = (int)$m[1];
                $months = 0;
            } elseif (preg_match('/(\d+)\s*day/', $pkg_name_lower, $m) || preg_match('/(\d+)\s*day/', $dur_info_lower, $m)) {
                $days = (int)$m[1];
                $months = 0;
            } else {
                if (strpos($pkg_name_lower, '1week') !== false) { $weeks = 1; $months = 0; }
                elseif (strpos($pkg_name_lower, '15day') !== false) { $days = 15; $months = 0; }
                elseif (strpos($pkg_name_lower, '3month') !== false) { $months = 3; }
                elseif (strpos($pkg_name_lower, '6month') !== false) { $months = 6; }
                elseif (strpos($pkg_name_lower, '1month') !== false) { $months = 1; }
            }
        }

        $package_end_date = compute_safe_package_end_date($package_start_date, $months, $weeks, $days);
        $custom_package_name = null;
    }

    // Subtract booked (non-cancelled) appointments since package start date
    $completed_sessions = patient_package_count_booked_appointments($conn, $registration_id, $package_start_date . ' 00:00:00');
    if ($completed_sessions > $total_packages_sessions && $total_packages_sessions > 0) {
        $completed_sessions = $total_packages_sessions;
    }
    $remaining_sessions = max(0, $total_packages_sessions - $completed_sessions);

    // Resolve user_package_id: if 0, check if an existing record exists for this registration
    $user_package_id = isset($data['user_package_id']) ? (int)$data['user_package_id'] : 0;
    if ($user_package_id <= 0) {
        $chk_exist = $conn->prepare("SELECT id FROM user_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1");
        if ($chk_exist) {
            $chk_exist->bind_param("i", $registration_id);
            $chk_exist->execute();
            $chk_res = $chk_exist->get_result();
            if ($ex_row = $chk_res->fetch_assoc()) {
                $user_package_id = (int)$ex_row['id'];
            }
            $chk_exist->close();
        }
    }

    $is_installment = !empty($data['is_installment']) ? 1 : 0;
    $total_installments = max(1, (int)($data['total_installments'] ?? 1));

    $staff_id = isset($data['staff_id']) ? (int)$data['staff_id'] : 0;
    if ($staff_id <= 0) {
        $st_reg = $conn->prepare("SELECT allotted_staff_id, counsellor_staff_id FROM registrations WHERE id = ? LIMIT 1");
        if ($st_reg) {
            $st_reg->bind_param("i", $registration_id);
            $st_reg->execute();
            $r_st = $st_reg->get_result()->fetch_assoc();
            $st_reg->close();
            $staff_id = (int)($r_st['allotted_staff_id'] ?? $r_st['counsellor_staff_id'] ?? 0);
        }
    }
    $staff_id_param = ($staff_id > 0) ? $staff_id : null;

    $saved = false;
    if ($user_package_id > 0) {
        $stmt = $conn->prepare("UPDATE user_packages SET package_id = ?, staff_id = ?, total_sessions = ?, completed_sessions = ?, remaining_sessions = ?, custom_package_name = ?, custom_total_months = ?, package_start_date = ?, package_end_date = ?, package_amount = ?, is_installment = ?, total_installments = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("iiiiisissdiii", $package_id, $staff_id_param, $total_packages_sessions, $completed_sessions, $remaining_sessions, $custom_package_name, $custom_total_months, $package_start_date, $package_end_date, $package_amount, $is_installment, $total_installments, $user_package_id);
            $saved = $stmt->execute();
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare("INSERT INTO user_packages (registration_id, package_id, staff_id, total_sessions, completed_sessions, remaining_sessions, custom_package_name, custom_total_months, package_start_date, package_end_date, package_amount, is_installment, total_installments, completed_installments) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
        if ($stmt) {
            $stmt->bind_param("iiiiiisissdii", $registration_id, $package_id, $staff_id_param, $total_packages_sessions, $completed_sessions, $remaining_sessions, $custom_package_name, $custom_total_months, $package_start_date, $package_end_date, $package_amount, $is_installment, $total_installments);
            $saved = $stmt->execute();
            if ($saved) {
                $user_package_id = (int)$conn->insert_id;
            }
            $stmt->close();
        }
    }

    if ($saved) {
        $effective_pkg_name = $is_custom
            ? (!empty($custom_package_name) ? $custom_package_name : 'Custom Package')
            : ($pkg_data['name'] ?? 'Package');

        sync_assigned_package_to_patient_and_registration(
            $conn,
            $registration_id,
            $effective_pkg_name,
            $total_packages_sessions,
            $package_start_date,
            $package_end_date
        );

        echo json_encode([
            'success' => true,
            'message' => 'Package assigned and synchronized successfully.',
            'user_package_id' => $user_package_id,
            'total_sessions' => $total_packages_sessions,
            'completed_sessions' => $completed_sessions,
            'remaining_sessions' => $remaining_sessions
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save package mapping.']);
    }

// ── DELETE ACTION ─────────────────────────────────────────────────────
} elseif ($action === 'delete') {
    $user_package_id = isset($inputData['user_package_id']) ? (int)$inputData['user_package_id'] : (isset($_GET['user_package_id']) ? (int)$_GET['user_package_id'] : 0);
    if ($user_package_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Missing package mapping ID.']);
        exit;
    }

    $registration_id = 0;
    $chk_q = $conn->prepare("SELECT registration_id FROM user_packages WHERE id = ? LIMIT 1");
    if ($chk_q) {
        $chk_q->bind_param("i", $user_package_id);
        $chk_q->execute();
        $c_res = $chk_q->get_result();
        if ($c_row = $c_res->fetch_assoc()) {
            $registration_id = (int)$c_row['registration_id'];
        }
        $chk_q->close();
    }

    $stmt = $conn->prepare("DELETE FROM user_packages WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_package_id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            // Clean up corresponding patient_packages and registrations if no other package exists
            if ($registration_id > 0) {
                $chk_rem = $conn->prepare("SELECT id FROM user_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1");
                $chk_rem->bind_param("i", $registration_id);
                $chk_rem->execute();
                $rem_res = $chk_rem->get_result();
                $has_remaining = ($rem_res && $rem_res->num_rows > 0);
                $chk_rem->close();

                if (!$has_remaining) {
                    $chk_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
                    if ($chk_pp && $chk_pp->num_rows > 0) {
                        $upd_pp = $conn->prepare("UPDATE patient_packages SET status = 'Cancelled' WHERE registration_id = ? AND LOWER(TRIM(COALESCE(status,''))) = 'active'");
                        if ($upd_pp) {
                            $upd_pp->bind_param("i", $registration_id);
                            $upd_pp->execute();
                            $upd_pp->close();
                        }
                    }
                    $u_reg = $conn->prepare("UPDATE registrations SET package_selected = NULL, package_physio_sessions = 0, package_snc_sessions = 0, package_psych_sessions = 0 WHERE id = ?");
                    if ($u_reg) {
                        $u_reg->bind_param("i", $registration_id);
                        $u_reg->execute();
                        $u_reg->close();
                    }
                }
            }

            echo json_encode(['success' => true, 'message' => 'Package removed successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to remove package.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }

} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action specified.']);
}

$conn->close();
