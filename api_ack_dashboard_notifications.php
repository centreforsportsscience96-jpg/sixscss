<?php
declare(strict_types=1);
/**
 * Saves the current notification snapshot as "seen" so dashboard notification badges stay cleared
 * until new activity (higher counts / ids) appears.
 */
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in']) || empty($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Invalid user']);
    exit;
}

$context = isset($_POST['context']) ? trim((string) $_POST['context']) : (isset($_GET['context']) ? trim((string) $_GET['context']) : '');
if ($context === '') {
    echo json_encode(['ok' => false, 'error' => 'Missing context']);
    exit;
}

$servername = 'localhost';
$username = 'ilitmysport_admin';
$password = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

if ($context === 'athlete') {
    if (!rbac_session_is_athlete_or_visitor()) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
    require_once __DIR__ . '/includes/athlete_notification_ack_logic.php';

    $has_users_registration_id = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'")->num_rows > 0;
    $user_select_cols = 'id, username, role';
    if ($has_users_registration_id) {
        $user_select_cols .= ', registration_id';
    }
    $reg_id = 0;
    $st = $conn->prepare('SELECT ' . $user_select_cols . ' FROM users WHERE id = ? AND role IN (\'Athlete\', \'Visitor\') LIMIT 1');
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $res = $st->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            if ($has_users_registration_id && !empty($row['registration_id'])) {
                $reg_id = (int) $row['registration_id'];
            }
            if ($reg_id <= 0) {
                $login_email = trim((string) ($row['username'] ?? ''));
                if ($login_email !== '') {
                    $email_lower = strtolower($login_email);
                    $stmt_reg = $conn->prepare("SELECT id FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') AND (project_id IS NULL OR project_id = 0) ORDER BY reg_date DESC, id DESC LIMIT 1");
                    if ($stmt_reg) {
                        $stmt_reg->bind_param('s', $email_lower);
                        $stmt_reg->execute();
                        $reg_res = $stmt_reg->get_result();
                        if ($reg_res && ($rr = $reg_res->fetch_assoc())) {
                            $reg_id = (int) ($rr['id'] ?? 0);
                        }
                        $stmt_reg->close();
                    }
                }
            }
        }
        $st->close();
    }
    if ($reg_id <= 0) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'No registration']);
        exit;
    }
    $ext = athlete_notification_load_extension_prompts($conn, $reg_id);
    $snap = athlete_notification_ack_snapshot($conn, $reg_id, $ext, $user_id);
    dashboard_notification_ack_save($conn, $user_id, 'athlete', $snap);
    
    // Mark workspace notifications as read
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notifications_ensure_tables($conn);
    $conn->query("INSERT IGNORE INTO workspace_notification_reads (notification_id, user_id)
                  SELECT id, " . (int)$user_id . " FROM workspace_notifications
                  WHERE recipient_user_id = " . (int)$user_id);
                  
    $conn->close();
    echo json_encode(['ok' => true]);
    exit;
}

if ($context === 'centre_head') {
    if (!rbac_has_centre_head_dashboard()) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
    require_once __DIR__ . '/includes/centre_head_notification_ack_logic.php';
    $snap = centre_head_notification_ack_snapshot($conn);
    dashboard_notification_ack_save($conn, $user_id, 'centre_head', $snap);
    $conn->close();
    echo json_encode(['ok' => true]);
    exit;
}

if ($context === 'centre_head_leave') {
    if (!rbac_has_centre_head_dashboard()) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
    require_once __DIR__ . '/includes/dashboard_notification_ack.php';
    $n = 0;
    $q = $conn->query("SELECT COUNT(*) AS c FROM consultant_leave_applications WHERE LOWER(TRIM(status)) = 'pending'");
    if ($q && ($row = $q->fetch_assoc())) {
        $n = (int) ($row['c'] ?? 0);
    }
    dashboard_notification_ack_save($conn, $user_id, 'centre_head_leave', ['n' => $n]);
    $conn->close();
    echo json_encode(['ok' => true]);
    exit;
}

if ($context === 'centre_head_promo') {
    if (!rbac_has_centre_head_dashboard()) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
    require_once __DIR__ . '/includes/dashboard_notification_ack.php';
    $n = 0;
    $q = $conn->query("SELECT COUNT(*) AS c FROM promotions WHERE LOWER(TRIM(status)) IN ('pending management approval','draft')");
    if ($q && ($row = $q->fetch_assoc())) {
        $n = (int) ($row['c'] ?? 0);
    }
    dashboard_notification_ack_save($conn, $user_id, 'centre_head_promo', ['n' => $n]);
    $conn->close();
    echo json_encode(['ok' => true]);
    exit;
}

if ($context === 'specialist_today_queue') {
    if (!function_exists('rbac_user_is_specialist_equivalent') || !rbac_user_is_specialist_equivalent()) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
    require_once __DIR__ . '/includes/dashboard_notification_ack.php';
    $sig = isset($_POST['sig']) ? trim((string) $_POST['sig']) : '';
    if (!preg_match('/^[a-f0-9]{32}$/i', $sig)) {
        $conn->close();
        echo json_encode(['ok' => false, 'error' => 'Invalid sig']);
        exit;
    }
    dashboard_notification_ack_save($conn, $user_id, 'specialist_today_queue', ['sig' => $sig]);
    $conn->close();
    echo json_encode(['ok' => true]);
    exit;
}

$conn->close();
echo json_encode(['ok' => false, 'error' => 'Unknown context']);
