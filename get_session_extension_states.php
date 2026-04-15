<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = trim((string) ($_GET['registration_ids'] ?? ''));
if ($raw === '') {
    echo json_encode(['ok' => true, 'states' => [], 'end_times' => []]);
    exit;
}
$raw_keys = trim((string) ($_GET['session_keys'] ?? ''));
$parts = array_filter(array_map('trim', explode(',', $raw)));
$ids = [];
foreach ($parts as $p) {
    $v = (int) $p;
    if ($v > 0)
        $ids[] = $v;
}
$ids = array_values(array_unique($ids));
if (empty($ids)) {
    echo json_encode(['ok' => true, 'states' => [], 'end_times' => []]);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}
$conn->set_charset('utf8mb4');

$states = [];
$end_times = [];
foreach ($ids as $id) {
    $states[(string) $id] = false;
    $end_times[(string) $id] = 0;
}
$session_starts = [];
if ($raw_keys !== '') {
    $key_parts = array_filter(array_map('trim', explode(',', $raw_keys)));
    foreach ($key_parts as $kp) {
        $pair = explode('|', $kp, 2);
        if (count($pair) !== 2)
            continue;
        $rid = (int) $pair[0];
        $start = trim((string) $pair[1]);
        if ($rid > 0 && $start !== '') {
            $session_starts[$rid] = $start;
        }
    }
}
$ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
if ($ext_tbl && $ext_tbl->num_rows > 0) {
    if (!empty($session_starts)) {
        $in = implode(',', $ids);
        $q = $conn->query("
            SELECT registration_id, original_start
            FROM session_extensions
            WHERE registration_id IN (" . $in . ")
              AND COALESCE(extension_status,'pending') IN ('pending','approved')
              AND active_block = 1
        ");
        if ($q) {
            while ($r = $q->fetch_assoc()) {
                $rid_i = (int) ($r['registration_id'] ?? 0);
                if ($rid_i <= 0 || empty($session_starts[$rid_i]))
                    continue;
                $orig_start = trim((string) ($r['original_start'] ?? ''));
                if ($orig_start !== '' && $orig_start === $session_starts[$rid_i]) {
                    $states[(string) $rid_i] = true;
                }
            }
        }
    }

    if (!empty($session_starts)) {
        $in = implode(',', $ids);
        $q2 = $conn->query("
            SELECT registration_id, original_start, MAX(UNIX_TIMESTAMP(extended_end)) AS extended_end_ts
            FROM session_extensions
            WHERE registration_id IN (" . $in . ")
              AND COALESCE(extension_status,'pending') IN ('pending','approved')
              AND active_block = 1
            GROUP BY registration_id, original_start
        ");
        if ($q2) {
            while ($r2 = $q2->fetch_assoc()) {
                $rid_i = (int) ($r2['registration_id'] ?? 0);
                if ($rid_i <= 0 || empty($session_starts[$rid_i]))
                    continue;
                $orig_start = trim((string) ($r2['original_start'] ?? ''));
                $extended_end_ts = (int) ($r2['extended_end_ts'] ?? 0);
                if ($orig_start !== '' && $orig_start === $session_starts[$rid_i] && $extended_end_ts > 0) {
                    $end_times[(string) $rid_i] = $extended_end_ts * 1000;
                }
            }
        }
    }
}
$conn->close();

echo json_encode(['ok' => true, 'states' => $states, 'end_times' => $end_times]);

