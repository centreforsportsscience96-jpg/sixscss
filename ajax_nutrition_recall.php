<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (function_exists('mysqli_report')) {
    mysqli_report(defined('MYSQLI_REPORT_OFF') ? MYSQLI_REPORT_OFF : 0);
}

function nrc_json(array $payload): void
{
    echo json_encode($payload);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    nrc_json(['ok' => false, 'message' => 'Database error.']);
}
$conn->set_charset('utf8mb4');

$conn->query("CREATE TABLE IF NOT EXISTS nutrition_dietary_recalls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    specialist_id INT NULL,
    token VARCHAR(80) NOT NULL,
    status ENUM('Sent','Submitted','Invalidated') NOT NULL DEFAULT 'Sent',
    recall_date DATE NULL,
    client_name VARCHAR(255) NULL,
    height_cm VARCHAR(50) NULL,
    weight_kg VARCHAR(50) NULL,
    sport_reason VARCHAR(255) NULL,
    age_gender VARCHAR(100) NULL,
    meal_time_early_morning VARCHAR(20) NULL,
    meal_early_morning TEXT NULL,
    meal_time_breakfast VARCHAR(20) NULL,
    meal_breakfast TEXT NULL,
    meal_time_mid_morning_snack VARCHAR(20) NULL,
    meal_mid_morning_snack TEXT NULL,
    meal_time_lunch VARCHAR(20) NULL,
    meal_lunch TEXT NULL,
    meal_time_evening_snack VARCHAR(20) NULL,
    meal_evening_snack TEXT NULL,
    meal_time_dinner VARCHAR(20) NULL,
    meal_dinner TEXT NULL,
    meal_time_total_fluid_intake VARCHAR(20) NULL,
    meal_total_fluid_intake TEXT NULL,
    meal_time_training_sessions VARCHAR(20) NULL,
    meal_training_sessions TEXT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    invalidated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nutrition_recall_token (token),
    INDEX idx_nutrition_recall_registration (registration_id),
    INDEX idx_nutrition_recall_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_time_total_fluid_intake VARCHAR(20) NULL");
@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_total_fluid_intake TEXT NULL");
@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_time_training_sessions VARCHAR(20) NULL");
@$conn->query("ALTER TABLE nutrition_dietary_recalls ADD COLUMN meal_training_sessions TEXT NULL");

$conn->query("CREATE TABLE IF NOT EXISTS nutrition_dietary_recall_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recall_id INT NOT NULL,
    field_key VARCHAR(80) NOT NULL,
    comment_text TEXT NOT NULL,
    commented_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_recall_field (recall_id, field_key),
    INDEX idx_recall_comments_recall (recall_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

function nrc_current_specialist_staff_id(mysqli $conn): int
{
    if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
        return 0;
    }
    $user_id = (int)($_SESSION['user_id'] ?? 0);
    if ($user_id <= 0) {
        return 0;
    }
    $st = $conn->prepare("
        SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ? AND u.role IN ('Specialist','Centre Head')
        LIMIT 1
    ");
    if (!$st) {
        return 0;
    }
    $st->bind_param("i", $user_id);
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    if (!$row) {
        return 0;
    }
    $staff_id = (int)$row['staff_id'];
    require_once __DIR__ . '/includes/department_session_helpers.php';
    $is_nutrition = dept_session_kind_matches_name('nutrition', (string)$row['dept_name']);
    if (!$is_nutrition) {
        foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped) {
            if (dept_session_kind_matches_name('nutrition', (string)($mapped['name'] ?? ''))) {
                $is_nutrition = true;
                break;
            }
        }
    }
    return $is_nutrition ? $staff_id : 0;
}

// ---- Specialist action: generate a unique token + QR link for a patient ----
if ($action === 'generate_token') {
    $staff_id = nrc_current_specialist_staff_id($conn);
    if ($staff_id <= 0) {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Only Nutrition specialists can generate a dietary recall link.']);
    }
    $registration_id = (int)($_POST['registration_id'] ?? 0);
    if ($registration_id <= 0) {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Invalid patient.']);
    }
    $rq = $conn->prepare("SELECT id FROM registrations WHERE id = ? LIMIT 1");
    $rq->bind_param("i", $registration_id);
    $rq->execute();
    if (!$rq->get_result()->fetch_assoc()) {
        $rq->close();
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Patient not found.']);
    }
    $rq->close();

    $token = date('YmdHis') . '-' . bin2hex(random_bytes(6));
    $ins = $conn->prepare("INSERT INTO nutrition_dietary_recalls (registration_id, specialist_id, token, status) VALUES (?, ?, ?, 'Sent')");
    $ins->bind_param("iis", $registration_id, $staff_id, $token);
    $ok = $ins->execute();
    $ins->close();
    if (!$ok) {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Could not create link.']);
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = $scheme . '://' . $host . dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $base = rtrim(str_replace('\\', '/', $base), '/');
    $url = $base . '/nutrition_dietary_recall_form.php?token=' . urlencode($token);

    $conn->close();
    nrc_json(['ok' => true, 'token' => $token, 'url' => $url]);
}

// ---- Public action: client submits the 24-hour dietary recall form (no login) ----
if ($action === 'submit') {
    $token = trim((string)($_POST['token'] ?? ''));
    if ($token === '') {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Invalid link.']);
    }

    $check = $conn->prepare("SELECT id FROM nutrition_dietary_recalls WHERE token = ? AND status = 'Sent' LIMIT 1");
    $check->bind_param("s", $token);
    $check->execute();
    $row = $check->get_result()->fetch_assoc();
    $check->close();
    if (!$row) {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'This form link is no longer active.']);
    }

    $client_name = trim((string)($_POST['client_name'] ?? ''));
    $recall_date = trim((string)($_POST['recall_date'] ?? ''));
    $height_cm = trim((string)($_POST['height_cm'] ?? ''));
    $weight_kg = trim((string)($_POST['weight_kg'] ?? ''));
    $sport_reason = trim((string)($_POST['sport_reason'] ?? ''));
    $age_gender = trim((string)($_POST['age_gender'] ?? ''));
    $meals = ['early_morning', 'breakfast', 'mid_morning_snack', 'lunch', 'evening_snack', 'dinner', 'total_fluid_intake', 'training_sessions'];
    $meal_times = [];
    $meal_texts = [];
    foreach ($meals as $m) {
        $meal_times[$m] = trim((string)($_POST['meal_time_' . $m] ?? ''));
        $meal_texts[$m] = trim((string)($_POST['meal_' . $m] ?? ''));
    }
    $recall_date_db = preg_match('/^\d{4}-\d{2}-\d{2}$/', $recall_date) ? $recall_date : null;

    $up = $conn->prepare("UPDATE nutrition_dietary_recalls SET
        status = 'Submitted', submitted_at = NOW(),
        client_name = ?, recall_date = ?, height_cm = ?, weight_kg = ?, sport_reason = ?, age_gender = ?,
        meal_time_early_morning = ?, meal_early_morning = ?,
        meal_time_breakfast = ?, meal_breakfast = ?,
        meal_time_mid_morning_snack = ?, meal_mid_morning_snack = ?,
        meal_time_lunch = ?, meal_lunch = ?,
        meal_time_evening_snack = ?, meal_evening_snack = ?,
        meal_time_dinner = ?, meal_dinner = ?,
        meal_time_total_fluid_intake = ?, meal_total_fluid_intake = ?,
        meal_time_training_sessions = ?, meal_training_sessions = ?
        WHERE token = ? AND status = 'Sent'");
    $up->bind_param(
        "ssssss" . "ssssssssssssssss" . "s",
        $client_name, $recall_date_db, $height_cm, $weight_kg, $sport_reason, $age_gender,
        $meal_times['early_morning'], $meal_texts['early_morning'],
        $meal_times['breakfast'], $meal_texts['breakfast'],
        $meal_times['mid_morning_snack'], $meal_texts['mid_morning_snack'],
        $meal_times['lunch'], $meal_texts['lunch'],
        $meal_times['evening_snack'], $meal_texts['evening_snack'],
        $meal_times['dinner'], $meal_texts['dinner'],
        $meal_times['total_fluid_intake'], $meal_texts['total_fluid_intake'],
        $meal_times['training_sessions'], $meal_texts['training_sessions'],
        $token
    );
    $ok = $up->execute();
    $affected = $conn->affected_rows;
    $up->close();
    $conn->close();

    if (!$ok || $affected <= 0) {
        nrc_json(['ok' => false, 'message' => 'This form has already been submitted or is no longer active.']);
    }
    nrc_json(['ok' => true, 'message' => 'Thank you — your dietary recall has been submitted.']);
}

// ---- Specialist action: add/update a per-field comment on a submitted recall ----
if ($action === 'save_comment') {
    if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Unauthorized']);
    }
    $user_id = (int)($_SESSION['user_id'] ?? 0);
    $recall_id = (int)($_POST['recall_id'] ?? 0);
    $field_key = trim((string)($_POST['field_key'] ?? ''));
    $comment_text = trim((string)($_POST['comment_text'] ?? ''));
    if ($recall_id <= 0 || $field_key === '') {
        $conn->close();
        nrc_json(['ok' => false, 'message' => 'Missing field.']);
    }

    if ($comment_text === '') {
        $del = $conn->prepare("DELETE FROM nutrition_dietary_recall_comments WHERE recall_id = ? AND field_key = ?");
        $del->bind_param("is", $recall_id, $field_key);
        $del->execute();
        $del->close();
        $conn->close();
        nrc_json(['ok' => true, 'message' => 'Comment removed.']);
    }

    $up = $conn->prepare("INSERT INTO nutrition_dietary_recall_comments (recall_id, field_key, comment_text, commented_by)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE comment_text = VALUES(comment_text), commented_by = VALUES(commented_by), updated_at = NOW()");
    $up->bind_param("issi", $recall_id, $field_key, $comment_text, $user_id);
    $ok = $up->execute();
    $up->close();
    $conn->close();
    nrc_json(['ok' => $ok, 'message' => $ok ? 'Comment saved.' : 'Could not save comment.']);
}

$conn->close();
nrc_json(['ok' => false, 'message' => 'Unsupported action.']);
