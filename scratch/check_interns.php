s<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

require_once __DIR__ . '/../includes/internship_holidays_helper.php';
require_once __DIR__ . '/../includes/intern_batch_month_helper.php';

echo "=== MENTOR MANAGEMENT SETTING ===\n";
$mentor_management_enabled = 1;
$ar = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'mentor_management_enabled' LIMIT 1");
if ($ar && $ar->num_rows > 0) {
    $mentor_management_enabled = (int)($ar->fetch_assoc()['setting_value'] ?? 1);
}
echo "mentor_management_enabled: " . $mentor_management_enabled . "\n\n";

echo "=== SELECTED BATCH & CURRENT COHORT ===\n";
$active_batch_default = getActiveBatchMonth();
$selected_batch = resolveInternCohortBatch(null, $active_batch_default);
echo "active_batch_default: " . $active_batch_default . "\n";
echo "selected_batch: " . $selected_batch . "\n\n";

echo "=== ALL INTERNS FOR SELECTED BATCH ($selected_batch) ===\n";
$intern_list = [];
$sql = "SELECT id, full_name, batch_code, batch_number, college, photo_path, reg_date FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND DATE_FORMAT(reg_date, '%Y-%m') = ? ORDER BY batch_number ASC, full_name";
$st_il = $conn->prepare($sql);
if ($st_il) {
    $st_il->bind_param('s', $selected_batch);
    $st_il->execute();
    $res = $st_il->get_result();
    while ($r = $res->fetch_assoc()) {
        $intern_list[] = $r;
        echo "ID: {$r['id']} | Name: {$r['full_name']} | RegDate: {$r['reg_date']} | Batch: {$r['batch_code']} | BatchNum: {$r['batch_number']}\n";
    }
    $st_il->close();
}

echo "\n=== MENTOR ASSIGNMENTS ===\n";
$mentor_assignments = [];
$mar = $conn->query("SELECT * FROM intern_mentor_assignments");
while ($row = $mar->fetch_assoc()) {
    $mentor_assignments[(int)$row['registration_id']] = $row;
    echo "RegID: {$row['registration_id']} | W1: {$row['week_1_mentor_id']} | W2: {$row['week_2_mentor_id']} | W3: {$row['week_3_mentor_id']} | W4: {$row['week_4_mentor_id']}\n";
}

echo "\n=== SPECIALISTS/MENTORS IN THE SYSTEM ===\n";
$sr = $conn->query("
    SELECT u.id, u.username, COALESCE(NULLIF(TRIM(u.full_name),''), NULLIF(TRIM(REPLACE(REPLACE(SUBSTRING_INDEX(u.username,'@',1),'.',' '),'_',' ')),''), u.username) AS display_name
    FROM users u
    INNER JOIN user_permissions up ON up.user_id = u.id
    INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
    WHERE u.role = 'Specialist'
");
while ($row = $sr->fetch_assoc()) {
    echo "ID: {$row['id']} | Name: {$row['display_name']} | Username: {$row['username']}\n";
}

echo "\n=== WEEK INFO FOR CURRENT INTERNS ===\n";
foreach ($intern_list as $i) {
    $rid = (int)$i['id'];
    $program_start = get_intern_program_start_date($conn, $i['batch_code'] ?? null, $i['reg_date'] ?? date('Y-m-d'));
    $batch_num = isset($i['batch_number']) && $i['batch_number'] !== null && $i['batch_number'] !== '' ? (int)$i['batch_number'] : null;
    $week_info = getCurrentInternWeek($conn, $program_start, $batch_num);
    $ma = $mentor_assignments[$rid] ?? null;
    $week = $week_info['week'];
    $col = 'week_' . $week . '_mentor_id';
    $assigned_mentor_id = $ma ? (int)($ma[$col] ?? 0) : 0;
    echo "Name: {$i['full_name']} | Week: $week (Days {$week_info['day_start']}-{$week_info['day_end']}) | Assigned Mentor ID for this week: $assigned_mentor_id\n";
}

$conn->close();
