<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$registration_id = isset($_POST['registration_id']) ? (int)$_POST['registration_id'] : 0;
if ($registration_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid request.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error.']);
    exit;
}

$conn->query("
CREATE TABLE IF NOT EXISTS specialist_snc_weekly_eval (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    week_number VARCHAR(20) NOT NULL DEFAULT '',
    mentor_name VARCHAR(255) NOT NULL DEFAULT '',
    eval_date DATE NULL,
    professionalism_punctuality_attire TINYINT NULL,
    rapport_athletes_clients TINYINT NULL,
    proactiveness_learning TINYINT NULL,
    responsibility_reliability TINYINT NULL,
    accountability_assigned_tasks TINYINT NULL,
    understanding_exercise_techniques TINYINT NULL,
    ability_demonstrate_exercises TINYINT NULL,
    coaching_cues_communication_training TINYINT NULL,
    awareness_safety_training_sessions TINYINT NULL,
    ability_assist_session_setup TINYINT NULL,
    understanding_basic_program_structure TINYINT NULL,
    initiative_ask_questions TINYINT NULL,
    attention_detail_sessions TINYINT NULL,
    willingness_help_team_members TINYINT NULL,
    ability_receive_apply_feedback TINYINT NULL,
    key_strengths_observed_this_week TEXT NULL,
    areas_needing_improvement TEXT NULL,
    recommended_focus_next_week TEXT NULL,
    final_score DECIMAL(5,2) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT NULL,
    INDEX (registration_id)
)
");
$fc = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'specialist_snc_weekly_eval' AND COLUMN_NAME = 'final_score'");
if (!$fc || $fc->num_rows === 0) $conn->query("ALTER TABLE specialist_snc_weekly_eval ADD COLUMN final_score DECIMAL(5,2) NULL");

$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

$rating_fields = [
    'professionalism_punctuality_attire', 'rapport_athletes_clients', 'proactiveness_learning', 'responsibility_reliability', 'accountability_assigned_tasks',
    'understanding_exercise_techniques', 'ability_demonstrate_exercises', 'coaching_cues_communication_training', 'awareness_safety_training_sessions',
    'ability_assist_session_setup', 'understanding_basic_program_structure', 'initiative_ask_questions', 'attention_detail_sessions',
    'willingness_help_team_members', 'ability_receive_apply_feedback'
];

$week_number = isset($_POST['week_number']) ? trim($_POST['week_number']) : '';
$mentor_name = isset($_POST['mentor_name']) ? trim($_POST['mentor_name']) : '';
$eval_date = isset($_POST['eval_date']) ? trim($_POST['eval_date']) : '';
if ($eval_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eval_date)) $eval_date = '';

// Rule: once a weekly assessment for this intern and week is completed, it cannot be edited
if ($week_number !== '') {
    $week_alt = preg_match('/^\d+$/', $week_number) ? ('Week ' . $week_number) : preg_replace('/^Week\s*/i', '', $week_number);
    $ex = $conn->prepare("SELECT 1 FROM specialist_snc_weekly_eval WHERE registration_id = ? AND (week_number = ? OR week_number = ?) LIMIT 1");
    if ($ex) {
        $ex->bind_param("iss", $registration_id, $week_number, $week_alt);
        $ex->execute();
        if ($ex->get_result()->num_rows > 0) {
            $ex->close();
            $conn->close();
            echo json_encode(['ok' => false, 'message' => 'This weekly assessment for this week is already completed and cannot be edited.']);
            exit;
        }
        $ex->close();
    }
}

$key_strengths = isset($_POST['key_strengths_observed_this_week']) ? trim($_POST['key_strengths_observed_this_week']) : '';
$areas_improvement = isset($_POST['areas_needing_improvement']) ? trim($_POST['areas_needing_improvement']) : '';
$focus_next = isset($_POST['recommended_focus_next_week']) ? trim($_POST['recommended_focus_next_week']) : '';

$vals = [];
$types = 'isss';
$vals[] = $registration_id;
$vals[] = $week_number;
$vals[] = $mentor_name;
$vals[] = $eval_date === '' ? null : $eval_date;

$rating_sum = 0;
$rating_count = 0;
foreach ($rating_fields as $f) {
    $v = isset($_POST[$f]) ? (int)$_POST[$f] : null;
    if ($v < 1 || $v > 5) $v = null;
    $vals[] = $v;
    $types .= 'i';
    if ($v !== null) { $rating_sum += $v; $rating_count++; }
}
$final_score = ($rating_count > 0) ? (float)$rating_sum : null;
$vals[] = $key_strengths;
$vals[] = $areas_improvement;
$vals[] = $focus_next;
$types .= 'sss';
$vals[] = $final_score === null ? null : (string)$final_score;
$types .= 'si';
$vals[] = $user_id;

$cols = 'registration_id, week_number, mentor_name, eval_date, ' . implode(', ', $rating_fields) . ', key_strengths_observed_this_week, areas_needing_improvement, recommended_focus_next_week, final_score, created_by_user_id';
$placeholders = implode(', ', array_fill(0, count($vals), '?'));
$sql = "INSERT INTO specialist_snc_weekly_eval ($cols) VALUES ($placeholders)";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to save.']);
    exit;
}
$stmt->bind_param($types, ...$vals);

if ($stmt->execute()) {
    $stmt->close();
    $conn->query("CREATE TABLE IF NOT EXISTS specialist_intern_assessments (id INT AUTO_INCREMENT PRIMARY KEY, registration_id INT NOT NULL, assessment_type VARCHAR(32) NOT NULL, basis TEXT NOT NULL, created_by_user_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, completed_at DATETIME NULL, INDEX (registration_id), INDEX (assessment_type))");
    $col = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'specialist_intern_assessments' AND COLUMN_NAME = 'completed_at'");
    if (!$col || $col->num_rows === 0) $conn->query("ALTER TABLE specialist_intern_assessments ADD COLUMN completed_at DATETIME NULL");
    $chk = $conn->prepare("SELECT id FROM specialist_intern_assessments WHERE registration_id = ? AND assessment_type = 'weekly_4' ORDER BY created_at DESC LIMIT 1");
    $chk->bind_param("i", $registration_id);
    $chk->execute();
    $r = $chk->get_result();
    $chk->close();
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
        $uid = (int)$row['id'];
        $conn->query("UPDATE specialist_intern_assessments SET completed_at = NOW() WHERE id = $uid");
    } else {
        $ins = $conn->prepare("INSERT INTO specialist_intern_assessments (registration_id, assessment_type, basis, created_by_user_id, completed_at) VALUES (?, 'weekly_4', '', ?, NOW())");
        $ins->bind_param("ii", $registration_id, $user_id);
        $ins->execute();
        $ins->close();
    }
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Evaluation saved and marked complete.']);
} else {
    $stmt->close();
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to save.']);
}
