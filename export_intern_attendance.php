<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header('Location: login.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: specialist_interns.php?error=1');
    exit;
}

$check = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
if (!$check || $check->num_rows === 0) {
    $conn->close();
    header('Location: specialist_interns.php?error=2');
    exit;
}

$type = isset($_GET['type']) ? trim($_GET['type']) : 'today';
if (!in_array($type, ['today', 'overall'], true)) {
    $type = 'today';
}

if ($type === 'today') {
    $date = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($_GET['date'])) ? trim($_GET['date']) : date('Y-m-d');
    // Resolved status: intern_attendance override else Present if intern marked start of day (intern_self_attendance), else Absent
    $official = [];
    $stmt_a = $conn->prepare("SELECT registration_id, status, marked_at FROM intern_attendance WHERE attendance_date = ?");
    $stmt_a->bind_param("s", $date);
    $stmt_a->execute();
    $res_a = $stmt_a->get_result();
    while ($r = $res_a->fetch_assoc()) {
        $official[(int)$r['registration_id']] = ['status' => $r['status'], 'marked_at' => $r['marked_at']];
    }
    $stmt_a->close();
    $self_marked = [];
    $tbl_self = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
    if ($tbl_self && $tbl_self->num_rows > 0) {
        $stmt_s = $conn->prepare("SELECT registration_id FROM intern_self_attendance WHERE attendance_date = ?");
        $stmt_s->bind_param("s", $date);
        $stmt_s->execute();
        $res_s = $stmt_s->get_result();
        while ($r = $res_s->fetch_assoc()) {
            $self_marked[(int)$r['registration_id']] = true;
        }
        $stmt_s->close();
    }
    $interns_today = $conn->query("SELECT id, full_name, batch_code, college FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY full_name");
    $filename = 'intern_attendance_' . $date . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Intern Name', 'Batch Code', 'College', 'Status', 'Marked At']);
    if ($interns_today && $interns_today->num_rows > 0) {
        while ($row = $interns_today->fetch_assoc()) {
            $rid = (int)$row['id'];
            if (isset($official[$rid])) {
                $status = $official[$rid]['status'];
                $marked_at = $official[$rid]['marked_at'] ?? '';
            } else {
                $status = isset($self_marked[$rid]) ? 'present' : 'absent';
                $marked_at = '';
            }
            fputcsv($out, [
                $date,
                $row['full_name'] ?? '',
                $row['batch_code'] ?? '',
                $row['college'] ?? '',
                $status,
                $marked_at
            ]);
        }
    }
    fclose($out);
    $conn->close();
    exit;
}

// type === 'overall': pivot — Name, then one column per date; value = resolved status (intern_attendance else intern_self_attendance)
$dates = [];
$t_self = $conn->query("SHOW TABLES LIKE 'intern_self_attendance'");
$has_self = $t_self && $t_self->num_rows > 0;
if ($has_self) {
    $dr = $conn->query("SELECT DISTINCT attendance_date AS d FROM intern_attendance UNION SELECT DISTINCT attendance_date AS d FROM intern_self_attendance ORDER BY d");
} else {
    $dr = $conn->query("SELECT DISTINCT attendance_date AS d FROM intern_attendance ORDER BY d");
}
if ($dr && $dr->num_rows > 0) {
    while ($r = $dr->fetch_assoc()) {
        $dates[] = $r['d'];
    }
}

$interns_result = $conn->query("SELECT id, full_name FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY batch_number ASC, full_name");
$interns = [];
if ($interns_result && $interns_result->num_rows > 0) {
    while ($r = $interns_result->fetch_assoc()) {
        $interns[] = ['id' => (int)$r['id'], 'full_name' => $r['full_name']];
    }
}

$attendance_map = [];
if (count($interns) > 0) {
    $ids = array_map(function ($i) { return $i['id']; }, $interns);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT registration_id, attendance_date, COALESCE(status,'present') AS status FROM intern_attendance WHERE registration_id IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rid = (int)$row['registration_id'];
        $d = $row['attendance_date'];
        if (!isset($attendance_map[$rid])) $attendance_map[$rid] = [];
        $attendance_map[$rid][$d] = $row['status'];
    }
    $stmt->close();
    if ($has_self) {
        $sql_self = "SELECT registration_id, attendance_date FROM intern_self_attendance WHERE registration_id IN ($placeholders)";
        $stmt_s = $conn->prepare($sql_self);
        $stmt_s->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt_s->execute();
        $res_s = $stmt_s->get_result();
        while ($row = $res_s->fetch_assoc()) {
            $rid = (int)$row['registration_id'];
            $d = $row['attendance_date'];
            if (!isset($attendance_map[$rid][$d])) {
                if (!isset($attendance_map[$rid])) $attendance_map[$rid] = [];
                $attendance_map[$rid][$d] = 'present';
            }
        }
        $stmt_s->close();
    }
}

$conn->close();

$filename = 'intern_attendance_overall_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$out = fopen('php://output', 'w');

$header = ['Name'];
foreach ($dates as $d) {
    $header[] = date('d/m/Y', strtotime($d));
}
fputcsv($out, $header);

foreach ($interns as $intern) {
    $row = [$intern['full_name']];
    $rid = $intern['id'];
    foreach ($dates as $d) {
        $row[] = isset($attendance_map[$rid][$d]) ? $attendance_map[$rid][$d] : 'absent';
    }
    fputcsv($out, $row);
}

fclose($out);
exit;
