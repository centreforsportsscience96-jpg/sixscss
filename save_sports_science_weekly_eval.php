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
CREATE TABLE IF NOT EXISTS specialist_sports_science_weekly_eval (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_id INT NOT NULL,
    week_number VARCHAR(20) NOT NULL DEFAULT '',
    mentor_name VARCHAR(255) NOT NULL DEFAULT '',
    eval_date DATE NULL,
    professionalism TINYINT NULL,
    communication_athletes_staff TINYINT NULL,
    proactiveness_learning TINYINT NULL,
    responsibility_tasks TINYINT NULL,
    accountability_data TINYINT NULL,
    understanding_testing_protocols TINYINT NULL,
    accuracy_data_collection TINYINT NULL,
    familiarity_equipment TINYINT NULL,
    attention_measurement_detail TINYINT NULL,
    ability_assist_testing TINYINT NULL,
    interpretation_collected_data TINYINT NULL,
    analytical_thinking TINYINT NULL,
    follow_scientific_procedures TINYINT NULL,
    curiosity_performance_metrics TINYINT NULL,
    responsiveness_mentor_feedback TINYINT NULL,
    strengths_demonstrated TEXT NULL,
    areas_needing_development TEXT NULL,
    learning_recommendation TEXT NULL,
    final_score DECIMAL(5,2) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_by_user_id INT NULL,
    INDEX (registration_id)
)
");
$fc = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'specialist_sports_science_weekly_eval' AND COLUMN_NAME = 'final_score'");
if (!$fc || $fc->num_rows === 0) $conn->query("ALTER TABLE specialist_sports_science_weekly_eval ADD COLUMN final_score DECIMAL(5,2) NULL");

$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

$rating_fields = [
    'professionalism', 'communication_athletes_staff', 'proactiveness_learning', 'responsibility_tasks', 'accountability_data',
    'understanding_testing_protocols', 'accuracy_data_collection', 'familiarity_equipment', 'attention_measurement_detail',
    'ability_assist_testing', 'interpretation_collected_data', 'analytical_thinking', 'follow_scientific_procedures',
    'curiosity_performance_metrics', 'responsiveness_mentor_feedback'
];

$week_number = isset($_POST['week_number']) ? trim($_POST['week_number']) : '';
$mentor_name = isset($_POST['mentor_name']) ? trim($_POST['mentor_name']) : '';
$eval_date = isset($_POST['eval_date']) ? trim($_POST['eval_date']) : '';
if ($eval_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eval_date)) $eval_date = '';

// Rule: once a weekly assessment for this intern and week is completed, it cannot be edited
if ($week_number !== '') {
    $week_alt = preg_match('/^\d+$/', $week_number) ? ('Week ' . $week_number) : preg_replace('/^Week\s*/i', '', $week_number);
    $ex = $conn->prepare("SELECT 1 FROM specialist_sports_science_weekly_eval WHERE registration_id = ? AND (week_number = ? OR week_number = ?) LIMIT 1");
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

$strengths = isset($_POST['strengths_demonstrated']) ? trim($_POST['strengths_demonstrated']) : '';
$areas_dev = isset($_POST['areas_needing_development']) ? trim($_POST['areas_needing_development']) : '';
$learning_rec = isset($_POST['learning_recommendation']) ? trim($_POST['learning_recommendation']) : '';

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
$vals[] = $strengths;
$vals[] = $areas_dev;
$vals[] = $learning_rec;
$types .= 'sss';
$vals[] = $final_score === null ? null : (string)$final_score;
$types .= 'si';
$vals[] = $user_id;

$cols = 'registration_id, week_number, mentor_name, eval_date, ' . implode(', ', $rating_fields) . ', strengths_demonstrated, areas_needing_development, learning_recommendation, final_score, created_by_user_id';
$placeholders = implode(', ', array_fill(0, count($vals), '?'));
$sql = "INSERT INTO specialist_sports_science_weekly_eval ($cols) VALUES ($placeholders)";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Failed to save.']);
    exit;
}
$stmt->bind_param($types, ...$vals);

if ($stmt->execute()) {
    $eval_id = $conn->insert_id;
    $stmt->close();
    $conn->query("CREATE TABLE IF NOT EXISTS specialist_intern_assessments (id INT AUTO_INCREMENT PRIMARY KEY, registration_id INT NOT NULL, assessment_type VARCHAR(32) NOT NULL, basis TEXT NOT NULL, created_by_user_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, completed_at DATETIME NULL, INDEX (registration_id), INDEX (assessment_type))");
    $col = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'specialist_intern_assessments' AND COLUMN_NAME = 'completed_at'");
    if (!$col || $col->num_rows === 0) $conn->query("ALTER TABLE specialist_intern_assessments ADD COLUMN completed_at DATETIME NULL");
    $chk = $conn->prepare("SELECT id FROM specialist_intern_assessments WHERE registration_id = ? AND assessment_type = 'weekly_1' ORDER BY created_at DESC LIMIT 1");
    $chk->bind_param("i", $registration_id);
    $chk->execute();
    $r = $chk->get_result();
    $chk->close();
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
        $uid = (int)$row['id'];
        $conn->query("UPDATE specialist_intern_assessments SET completed_at = NOW() WHERE id = $uid");
    } else {
        $ins = $conn->prepare("INSERT INTO specialist_intern_assessments (registration_id, assessment_type, basis, created_by_user_id, completed_at) VALUES (?, 'weekly_1', '', ?, NOW())");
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
