<?php
/**
 * CSV export (opens in Excel): active cohort interns with mentor display names per week (same data as Mentor Management).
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

$conn->query("CREATE TABLE IF NOT EXISTS intern_mentor_assignments (
    registration_id INT NOT NULL PRIMARY KEY,
    week_1_mentor_id INT NULL,
    week_2_mentor_id INT NULL,
    week_3_mentor_id INT NULL,
    week_4_mentor_id INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_week1 (week_1_mentor_id),
    KEY idx_week2 (week_2_mentor_id),
    KEY idx_week3 (week_3_mentor_id),
    KEY idx_week4 (week_4_mentor_id)
)");

$mentor_names = [];
$sr = $conn->query("
    SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name),''), NULLIF(TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(u.username,'@',1),'.',' '),'_',' ')),''), u.username) AS display_name
    FROM users u
    INNER JOIN user_permissions up ON up.user_id = u.id
    INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
    WHERE u.role = 'Specialist'
");
if ($sr && $sr->num_rows > 0) {
    while ($row = $sr->fetch_assoc()) {
        $mentor_names[(int)$row['id']] = (string)$row['display_name'];
    }
}

$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
$has_cert_col = ($cr_cert && $cr_cert->num_rows > 0);

$rows = [];
if ($has_cert_col) {
    $sql = "SELECT r.id, r.full_name, r.email,
            m.week_1_mentor_id, m.week_2_mentor_id, m.week_3_mentor_id, m.week_4_mentor_id
            FROM registrations r
            LEFT JOIN intern_mentor_assignments m ON m.registration_id = r.id
            WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
            AND DATE_FORMAT(r.reg_date, '%Y-%m') = ?
            AND COALESCE(r.certificate_issued, 0) = 0
            ORDER BY r.batch_number ASC, r.full_name";
} else {
    $sql = "SELECT r.id, r.full_name, r.email,
            m.week_1_mentor_id, m.week_2_mentor_id, m.week_3_mentor_id, m.week_4_mentor_id
            FROM registrations r
            LEFT JOIN intern_mentor_assignments m ON m.registration_id = r.id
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
            $rows[] = $row;
        }
    }
    $st->close();
}
$conn->close();

$batch_safe = preg_replace('/[^0-9-]/', '', $selected_batch);
if ($batch_safe === '') {
    $batch_safe = 'cohort';
}
$filename = 'mentor_schedule_' . $batch_safe . '_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

fputcsv($out, [
    'Intern Name',
    'Email',
    'Week 1 (Days 1-6)',
    'Week 2 (Days 7-12)',
    'Week 3 (Days 13-18)',
    'Week 4 (Days 19-24)',
]);

$resolve = function ($mid) use ($mentor_names) {
    $mid = (int)$mid;
    if ($mid <= 0) {
        return '';
    }
    return $mentor_names[$mid] ?? '';
};

foreach ($rows as $r) {
    fputcsv($out, [
        (string)($r['full_name'] ?? ''),
        (string)($r['email'] ?? ''),
        $resolve($r['week_1_mentor_id'] ?? 0),
        $resolve($r['week_2_mentor_id'] ?? 0),
        $resolve($r['week_3_mentor_id'] ?? 0),
        $resolve($r['week_4_mentor_id'] ?? 0),
    ]);
}
fclose($out);
exit;
