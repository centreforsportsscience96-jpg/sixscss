<?php
/**
 * CSV export (opens in Excel) of intern names + email + degree year + college
 * for the All Interns cohort (active interns only), same filter as internship_coordinator.php.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_batch_month_helper.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $conn_check = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$conn_check->connect_error) {
        $p = $conn_check->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $has_coordinator_permission = true;
        }
        $conn_check->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

$active_batch_default = getActiveBatchMonth();
$selected_batch = resolveInternCohortBatch(isset($_GET['batch']) ? (string)$_GET['batch'] : null, $active_batch_default);

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('Database error');
}
$conn->set_charset('utf8mb4');

$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
$has_cert_col = ($cr_cert && $cr_cert->num_rows > 0);

$rows = [];
if ($has_cert_col) {
    $sql = "SELECT r.full_name, r.email, r.degree_year, r.college
            FROM registrations r
            WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
            AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
            AND COALESCE(r.certificate_issued, 0) = 0
            ORDER BY r.batch_number ASC, r.full_name";
} else {
    $sql = "SELECT r.full_name, r.email, r.degree_year, r.college
            FROM registrations r
            WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
            AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
            ORDER BY r.batch_number ASC, r.full_name";
}
$st = $conn->prepare($sql);
if ($st) {
    $st->bind_param('s', $selected_batch);
    $st->execute();
    $res = $st->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'full_name' => (string)($row['full_name'] ?? ''),
                'email' => (string)($row['email'] ?? ''),
                'degree_year' => (string)($row['degree_year'] ?? ''),
                'college' => (string)($row['college'] ?? ''),
            ];
        }
    }
    $st->close();
}
$conn->close();

$batch_safe = preg_replace('/[^0-9-]/', '', $selected_batch);
if ($batch_safe === '') {
    $batch_safe = 'cohort';
}
$filename = 'intern_names_' . $batch_safe . '_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

fputcsv($out, ['Intern Name', 'Email', 'Degree Year', 'College']);
foreach ($rows as $row) {
    fputcsv($out, [
        $row['full_name'],
        $row['email'],
        $row['degree_year'],
        $row['college'],
    ]);
}
fclose($out);
exit;
