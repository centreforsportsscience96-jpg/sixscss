<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Ensure joining form tables exist
$conn->query("CREATE TABLE IF NOT EXISTS joining_form_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(64) NOT NULL UNIQUE,
  setting_value VARCHAR(255) NOT NULL DEFAULT '1',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$conn->query("INSERT IGNORE INTO joining_form_settings (setting_key, setting_value) VALUES ('section_1_enabled', '1'), ('section_2_enabled', '1')");
$conn->query("CREATE TABLE IF NOT EXISTS coach_form_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(64) NOT NULL UNIQUE,
  setting_value LONGTEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Ensure public registration fields table exists
$conn->query("CREATE TABLE IF NOT EXISTS public_registration_fields (
  id INT AUTO_INCREMENT PRIMARY KEY,
  field_key VARCHAR(64) NOT NULL UNIQUE,
  field_label VARCHAR(255) NOT NULL,
  field_type VARCHAR(32) NOT NULL DEFAULT 'text',
  field_options LONGTEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Seed if empty
$fields_count_res = $conn->query("SELECT COUNT(*) AS count FROM public_registration_fields");
$fields_count = ($fields_count_res) ? (int)$fields_count_res->fetch_assoc()['count'] : 0;
if ($fields_count === 0) {
    $default_fields = [
        ['fullName', 'Full Name', 'text', NULL],
        ['dob', 'Date of Birth', 'date', NULL],
        ['gender', 'Gender', 'select', ['Male', 'Female', 'Non-binary', 'Prefer not to say']],
        ['blood_group', 'Blood Group', 'select', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']],
        ['phone', 'Phone Number', 'tel', NULL],
        ['email', 'Email Address', 'email', NULL],
        ['aadhaarNumber', 'Aadhaar Number', 'text', NULL],
        ['address', 'Residential Address', 'textarea', NULL],
        ['postalCode', 'Postal Code', 'text', NULL],
        ['state', 'State', 'select', ["Andhra Pradesh", "Arunachal Pradesh", "Assam", "Bihar", "Chhattisgarh", "Goa", "Gujarat", "Haryana", "Himachal Pradesh", "Jharkhand", "Karnataka", "Kerala", "Madhya Pradesh", "Maharashtra", "Manipur", "Meghalaya", "Mizoram", "Nagaland", "Odisha", "Punjab", "Rajasthan", "Sikkim", "Tamil Nadu", "Telangana", "Tripura", "Uttar Pradesh", "Uttarakhand", "West Bengal", "Delhi", "Other"]],
        ['city', 'City', 'select', ["Bengaluru", "Chennai", "Hyderabad", "Mumbai", "Delhi", "Pune", "Kolkata", "Other"]],
        ['referredBy', 'Select the type of Organization', 'select', ["DYES", "GETHNAA", "Organization", "College", "Coach", "Government Employee", "Others"]],
        ['sportType', 'Type of Sport', 'select', ["Football (Soccer)", "Basketball", "Cricket", "Kabbadi", "Rugby (Union and Sevens)", "Field Hockey", "Ice Hockey", "Volleyball", "Baseball", "Softball", "Handball", "Water Polo", "Lacrosse", "Running (Sprints, Middle Distance, Long Distance, Marathon)", "Jumping (High Jump, Long Jump, Triple Jump, Pole Vault)", "Throwing (Shot Put, Discus, Hammer, Javelin)", "Combined (Decathlon, Heptathlon)", "Badminton", "Tennis", "Table Tennis", "Squash", "Pickleball", "Boxing", "Wrestling", "Judo", "Taekwondo", "Karate", "Mixed Martial Arts (MMA)", "Fencing", "Swimming", "Diving", "Artistic Swimming", "Rowing", "Canoeing and Kayaking", "Sailing", "Surfing", "Alpine Skiing", "Cross-Country Skiing", "Snowboarding", "Figure Skating", "Speed Skating", "Bobsleigh", "Skeleton", "Luge", "Curling", "Golf", "Archery", "Shooting", "Gymnastics", "Weightlifting", "Cycling (Road, Track, Mountain, BMX)", "Equestrian", "Other"]],
        ['currentRole', 'Current Role', 'select', ["Athlete", "Coach", "Support Staff", "Other"]],
        ['level', 'Level of Play', 'select', ["International", "National", "State", "District", "Institutional (School / College / Club)"]],
        ['dominantSide', 'Dominant Side', 'select', ["Right", "Left", "Ambidextrous"]],
        ['college', 'College / University Name', 'select', ["St. Joseph's College", "Christ University", "Mount Carmel College", "Jyoti Nivas College", "RV College of Engineering", "PES University", "MS Ramaiah Institute of Technology", "BMS College of Engineering", "Other"]],
        ['courseType', 'Course Type', 'select', ["B.Sc", "M.Sc", "B.P.Ed", "M.P.Ed", "Diploma", "Other"]],
        ['degreeYear', 'Year of Graduation', 'select', ["2024", "2025", "2026", "Other"]],
        ['preferred_time_slot', 'Preferred Time Slot', 'select', ["9:00 AM - 10:00 AM", "10:00 AM - 11:00 AM", "11:00 AM - 12:00 PM", "12:00 PM - 1:00 PM", "2:00 PM - 3:00 PM", "3:00 PM - 4:00 PM", "4:00 PM - 5:00 PM"]],
        ['purpose', 'Purpose of Visit', 'select', ["Physiotherapy", "Nutrition", "Strength and Conditioning", "Psychology", "Biomechanics", "Consultancy Performance", "Consultancy Injury", "Internship", "Other"]]
    ];
    $stmt = $conn->prepare("INSERT INTO public_registration_fields (field_key, field_label, field_type, field_options) VALUES (?, ?, ?, ?)");
    foreach ($default_fields as $df) {
        $opts_json = ($df[3] !== NULL) ? json_encode($df[3], JSON_UNESCAPED_UNICODE) : NULL;
        $stmt->bind_param("ssss", $df[0], $df[1], $df[2], $opts_json);
        $stmt->execute();
    }
    $stmt->close();
}
$conn->query("CREATE TABLE IF NOT EXISTS joining_form_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  joining_date DATE NULL,
  full_name VARCHAR(255) NOT NULL,
  dob DATE NULL,
  gender VARCHAR(20) NULL,
  contact_number VARCHAR(50) NULL,
  email VARCHAR(255) NULL,
  blood_group VARCHAR(20) NULL,
  permanent_address_line1 VARCHAR(500) NULL,
  permanent_address_line2 VARCHAR(500) NULL,
  permanent_postal_code VARCHAR(20) NULL,
  permanent_city VARCHAR(100) NULL,
  permanent_state VARCHAR(100) NULL,
  permanent_country VARCHAR(100) NULL,
  present_address_line1 VARCHAR(500) NULL,
  present_address_line2 VARCHAR(500) NULL,
  present_postal_code VARCHAR(20) NULL,
  present_city VARCHAR(100) NULL,
  present_state VARCHAR(100) NULL,
  present_country VARCHAR(100) NULL,
  position_job_title VARCHAR(255) NULL,
  employment_type VARCHAR(255) NULL,
  department VARCHAR(100) NULL,
  documents_submitted VARCHAR(500) NULL,
  bank_name VARCHAR(255) NULL,
  account_holder_name VARCHAR(255) NULL,
  account_number VARCHAR(100) NULL,
  ifsc_code VARCHAR(50) NULL,
  employee_signature_date DATE NULL,
  hr_representative_name VARCHAR(255) NULL,
  hr_signature_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$obcol = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'onboarded_at'");
if ($obcol && $obcol->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN onboarded_at DATETIME NULL DEFAULT NULL");
    $conn->query("UPDATE joining_form_submissions SET onboarded_at = COALESCE(created_at, NOW()) WHERE onboarded_at IS NULL");
}
$bgcol = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'blood_group'");
if ($bgcol && $bgcol->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN blood_group VARCHAR(20) NULL DEFAULT NULL AFTER email");
}

require_once __DIR__ . '/includes/intern_feedback_db.php';

$success_msg = '';
$error_msg = '';
$active_tab = trim((string)($_GET['tab'] ?? 'joining'));
if (!in_array($active_tab, ['registrations', 'joining', 'feedback', 'coach'], true)) {
    $active_tab = 'joining';
}
$active_sub = trim((string)($_GET['sub'] ?? 'submissions'));
if (!in_array($active_sub, ['submissions', 'editor'], true)) {
    $active_sub = 'submissions';
}

intern_feedback_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_registration_fields'])) {
    $active_tab = 'registrations';
    $active_sub = 'editor';
    
    $field_key = trim((string)($_POST['field_key'] ?? ''));
    $field_label = trim((string)($_POST['field_label'] ?? ''));
    $options_raw = $_POST['field_options'] ?? [];
    
    if ($field_key !== '' && $field_label !== '') {
        $options = [];
        if (is_array($options_raw)) {
            $options = array_values(array_filter(array_map('trim', $options_raw), function($val) {
                return $val !== '';
            }));
        }
        $options_json = json_encode($options, JSON_UNESCAPED_UNICODE);
        
        $stmt = $conn->prepare("UPDATE public_registration_fields SET field_label = ?, field_options = ? WHERE field_key = ?");
        if ($stmt) {
            $stmt->bind_param("sss", $field_label, $options_json, $field_key);
            if ($stmt->execute()) {
                $success_msg = 'Field updated successfully.';
            } else {
                $error_msg = 'Failed to update field: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            $error_msg = 'Failed to prepare statement.';
        }
    } else {
        $error_msg = 'Field key and label are required.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['intern_feedback_save'])) {
    $ftitle = trim((string)($_POST['intern_feedback_title'] ?? ''));
    $fdesc = trim((string)($_POST['intern_feedback_description'] ?? ''));
    $qraw = (string)($_POST['intern_feedback_questions_json'] ?? '[]');
    $questions = json_decode($qraw, true);
    if (!is_array($questions)) {
        $questions = [];
    }
    $clean = [];
    foreach ($questions as $q) {
        if (!is_array($q)) {
            continue;
        }
        $id = trim((string)($q['id'] ?? ''));
        $type = trim((string)($q['type'] ?? 'short'));
        if (!in_array($type, ['short', 'paragraph', 'multiple_choice', 'checkboxes', 'linear_scale'], true)) {
            $type = 'short';
        }
        if ($id === '') {
            continue;
        }
        $item = [
            'id' => $id,
            'type' => $type,
            'title' => trim((string)($q['title'] ?? '')),
            'required' => !empty($q['required']),
        ];
        if ($type === 'multiple_choice' || $type === 'checkboxes') {
            $opts = $q['options'] ?? [];
            if (!is_array($opts)) {
                $opts = [];
            }
            $opts = array_values(array_filter(array_map('trim', $opts), function ($o) { return $o !== ''; }));
            if (count($opts) === 0) {
                $opts = ['Option 1'];
            }
            $item['options'] = $opts;
        }
        $clean[] = $item;
    }
    if ($ftitle === '') {
        $error_msg = 'Feedback form title is required.';
    } elseif (count($clean) === 0) {
        $error_msg = 'Add at least one question.';
    } else {
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
        $fid = (int)($_POST['intern_feedback_id'] ?? 0);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($fid > 0) {
            $upd = $conn->prepare('UPDATE intern_feedback_forms SET title = ?, description = ?, questions_json = ?, created_by_user_id = COALESCE(created_by_user_id, ?) WHERE id = ?');
            if ($upd) {
                $upd->bind_param(str_repeat('s', 3) . 'ii', $ftitle, $fdesc, $json, $uid, $fid);
                if ($upd->execute()) {
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header('Location: it_joining_form.php?tab=feedback&feedback_edit=' . $fid, true, 303);
                    exit;
                }
                $error_msg = 'Could not update feedback form: ' . ($upd->error ?: $conn->error);
                $upd->close();
            } else {
                $error_msg = 'Could not prepare update for feedback form.';
            }
        } else {
            $ins = $conn->prepare('INSERT INTO intern_feedback_forms (title, description, questions_json, is_published, created_by_user_id) VALUES (?, ?, ?, 0, ?)');
            if ($ins) {
                $ins->bind_param('sssi', $ftitle, $fdesc, $json, $uid);
                if ($ins->execute()) {
                    $newId = (int)$conn->insert_id;
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header('Location: it_joining_form.php?tab=feedback&feedback_edit=' . $newId, true, 303);
                    exit;
                }
                $error_msg = 'Could not create feedback form: ' . ($ins->error ?: $conn->error);
                $ins->close();
            } else {
                $error_msg = 'Could not prepare insert for feedback form.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['intern_feedback_save'])) {
    $active_tab = 'feedback';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['coach_form_save'])) {
    $active_tab = 'coach';
    $json = (string)($_POST['coach_form_questions_json'] ?? '[]');
    $stmt = $conn->prepare("INSERT INTO coach_form_settings (setting_key, setting_value) VALUES ('questions_json', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    if ($stmt) {
        $stmt->bind_param("ss", $json, $json);
        if ($stmt->execute()) {
            $success_msg = 'Coach registration form schema saved.';
        } else {
            $error_msg = 'Failed to save coach form schema.';
        }
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['intern_feedback_publish_id'])) {
    $pid = (int)$_POST['intern_feedback_publish_id'];
    if ($pid > 0) {
        $conn->query('UPDATE intern_feedback_forms SET is_published = 0');
        $pub = $conn->prepare('UPDATE intern_feedback_forms SET is_published = 1 WHERE id = ?');
        if ($pub) {
            $pub->bind_param('i', $pid);
            if ($pub->execute()) {
                $success_msg = 'Feedback form published for interns.';
            }
            $pub->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['intern_feedback_delete_id'])) {
    $did = (int)$_POST['intern_feedback_delete_id'];
    if ($did > 0) {
        $delS = $conn->prepare('DELETE FROM intern_feedback_submissions WHERE form_id = ?');
        if ($delS) {
            $delS->bind_param('i', $did);
            $delS->execute();
            $delS->close();
        }
        $delF = $conn->prepare('DELETE FROM intern_feedback_forms WHERE id = ?');
        if ($delF) {
            $delF->bind_param('i', $did);
            if ($delF->execute()) {
                $success_msg = 'Feedback form deleted.';
            }
            $delF->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sections'])) {
    $s1 = isset($_POST['section_1_enabled']) ? '1' : '0';
    $s2 = isset($_POST['section_2_enabled']) ? '1' : '0';
    $st1 = $conn->prepare("UPDATE joining_form_settings SET setting_value = ? WHERE setting_key = 'section_1_enabled'");
    $st2 = $conn->prepare("UPDATE joining_form_settings SET setting_value = ? WHERE setting_key = 'section_2_enabled'");
    if ($st1) { $st1->bind_param("s", $s1); $st1->execute(); $st1->close(); }
    if ($st2) { $st2->bind_param("s", $s2); $st2->execute(); $st2->close(); }
    $success_msg = 'Form section visibility saved.';
}

$section_1_enabled = true;
$section_2_enabled = true;
$sr = $conn->query("SELECT setting_key, setting_value FROM joining_form_settings WHERE setting_key IN ('section_1_enabled','section_2_enabled')");
if ($sr && $sr->num_rows > 0) {
    while ($r = $sr->fetch_assoc()) {
        if ($r['setting_key'] === 'section_1_enabled') $section_1_enabled = (int)$r['setting_value'] === 1;
        if ($r['setting_key'] === 'section_2_enabled') $section_2_enabled = (int)$r['setting_value'] === 1;
    }
}

$submissions_list = $conn->query("SELECT id, full_name, joining_date, position_job_title, department, created_at, onboarded_at FROM joining_form_submissions ORDER BY created_at DESC");
$submission_count = ($submissions_list && $submissions_list->num_rows > 0) ? (int) $submissions_list->num_rows : 0;

$registration_type_rows = $conn->query("SELECT DISTINCT LOWER(TRIM(COALESCE(category, ''))) AS category_key FROM registrations WHERE COALESCE(TRIM(category), '') != '' AND (project_id IS NULL OR project_id = 0) ORDER BY category_key ASC");
$registration_type_options = [];
if ($registration_type_rows && $registration_type_rows->num_rows > 0) {
    while ($r = $registration_type_rows->fetch_assoc()) {
        $k = trim((string)($r['category_key'] ?? ''));
        if ($k !== '') {
            $registration_type_options[] = $k;
        }
    }
}

$registration_type_raw = strtolower(trim((string)($_GET['registration_type'] ?? '')));
$registration_filter_selected = ($registration_type_raw !== '' && in_array($registration_type_raw, $registration_type_options, true));

$registration_submissions = null;
$registration_submission_count = 0;
if ($registration_filter_selected) {
    $registration_submissions_stmt = $conn->prepare("SELECT id, full_name, email, category, reg_date, sport_type, visit_purpose FROM registrations WHERE LOWER(TRIM(COALESCE(category, ''))) = ? AND (project_id IS NULL OR project_id = 0) ORDER BY reg_date DESC, id DESC");
    if ($registration_submissions_stmt) {
        $registration_submissions_stmt->bind_param("s", $registration_type_raw);
        $registration_submissions_stmt->execute();
        $registration_submissions = $registration_submissions_stmt->get_result();
        $registration_submission_count = ($registration_submissions && $registration_submissions->num_rows > 0) ? (int)$registration_submissions->num_rows : 0;
        $registration_submissions_stmt->close();
    }
}

$feedback_edit_row = null;
$feedback_edit_id = (int)($_GET['feedback_edit'] ?? 0);
$feedback_forms_list = null;
if ($active_tab === 'feedback') {
    if ($feedback_edit_id > 0) {
        $ef = $conn->prepare('SELECT * FROM intern_feedback_forms WHERE id = ? LIMIT 1');
        if ($ef) {
            $ef->bind_param('i', $feedback_edit_id);
            $ef->execute();
            $er = $ef->get_result();
            $feedback_edit_row = $er ? $er->fetch_assoc() : null;
            $ef->close();
        }
        if (!$feedback_edit_row) {
            $feedback_edit_id = 0;
        }
    }
    $feedback_forms_list = $conn->query('SELECT id, title, is_published, updated_at FROM intern_feedback_forms ORDER BY id DESC');
}

$registration_fields = [];
if ($active_tab === 'registrations' && $active_sub === 'editor') {
    $res = $conn->query("SELECT * FROM public_registration_fields ORDER BY id ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $registration_fields[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Forms Control - IT Admin | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .animate-in { animation: slide-up 0.4s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php $it_nav_active = 'joining_form'; include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Forms Hub';
        $it_header_subtitle = 'Joining gateway calibration, registration form registry, and candidate submissions.';
        $it_header_extra = '<a href="it_dashboard.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="mb-6">
                <div class="inline-flex bg-white/80 border border-slate-200 rounded-2xl p-1 shadow-sm">
                    <a href="it_joining_form.php?tab=registrations" class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all <?php echo $active_tab === 'registrations' ? 'bg-[#0a192f] text-white shadow' : 'text-slate-500 hover:bg-slate-100'; ?>">Registrations Form</a>
                    <a href="it_joining_form.php?tab=joining" class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all <?php echo $active_tab === 'joining' ? 'bg-[#0a192f] text-white shadow' : 'text-slate-500 hover:bg-slate-100'; ?>">Joining Form</a>
                    <a href="it_joining_form.php?tab=feedback" class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all <?php echo $active_tab === 'feedback' ? 'bg-[#0a192f] text-white shadow' : 'text-slate-500 hover:bg-slate-100'; ?>">Feedback form</a>
                    <a href="it_joining_form.php?tab=coach" class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all <?php echo $active_tab === 'coach' ? 'bg-[#0a192f] text-white shadow' : 'text-slate-500 hover:bg-slate-100'; ?>">Coach form</a>
                </div>
            </div>
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 rounded-2xl text-sm font-bold animate-in">
                    <?php echo htmlspecialchars($success_msg); ?>
                </div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">
                    <?php echo htmlspecialchars($error_msg); ?>
                </div>
            <?php endif; ?>

            <?php if ($active_tab === 'registrations'): ?>
                <div class="max-w-6xl mx-auto">
                    <!-- Sub-tabs for Registrations Form -->
                    <div class="mb-6 flex gap-2">
                        <a href="it_joining_form.php?tab=registrations&sub=submissions" class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all <?php echo $active_sub === 'submissions' ? 'bg-[#0a192f] text-white shadow' : 'bg-white border border-slate-200 text-slate-500 hover:bg-slate-100'; ?>">Submissions</a>
                        <a href="it_joining_form.php?tab=registrations&sub=editor" class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all <?php echo $active_sub === 'editor' ? 'bg-[#0a192f] text-white shadow' : 'text-slate-500 hover:bg-slate-100'; ?>">Edit Form Fields</a>
                    </div>

                    <?php if ($active_sub === 'submissions'): ?>
                        <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                            <div class="p-8 border-b border-slate-100">
                                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                                    <div>
                                        <h2 class="text-lg font-black text-[#0a192f]">Registration Submissions</h2>
                                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Public registration logs • choose a type to load</p>
                                    </div>
                                    <form method="get" class="w-full sm:max-w-xs shrink-0">
                                        <input type="hidden" name="tab" value="registrations">
                                        <label class="block">
                                            <span class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Type of registration</span>
                                            <select name="registration_type" onchange="this.form.submit()" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white">
                                                <option value="" <?php echo !$registration_filter_selected ? 'selected' : ''; ?>>Select a type…</option>
                                                <?php foreach ($registration_type_options as $opt): ?>
                                                    <option value="<?php echo htmlspecialchars($opt); ?>" <?php echo $registration_filter_selected && $registration_type_raw === $opt ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $opt))); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </form>
                                </div>
                            </div>
                            <?php if (!$registration_filter_selected): ?>
                                <div class="p-20 text-center">
                                    <p class="text-sm font-bold text-slate-400">Select a registration type above to view submissions.</p>
                                </div>
                            <?php else: ?>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left">
                                        <thead>
                                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                                <th class="p-5">Registrant</th>
                                                <th class="p-5">Type</th>
                                                <th class="p-5">Profile Context</th>
                                                <th class="p-5 text-center">Registered</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if ($registration_submissions && $registration_submission_count > 0): ?>
                                                <?php while ($row = $registration_submissions->fetch_assoc()): ?>
                                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                                        <td class="p-5">
                                                            <div class="flex flex-col">
                                                                <span class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars((string)($row['full_name'] ?? '')); ?></span>
                                                                <span class="text-[10px] text-slate-400 font-bold mt-0.5"><?php echo htmlspecialchars((string)($row['email'] ?? 'No email')); ?></span>
                                                            </div>
                                                        </td>
                                                        <td class="p-5">
                                                            <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', (string)($row['category'] ?? 'unknown')))); ?>
                                                            </span>
                                                        </td>
                                                        <td class="p-5">
                                                            <div class="text-xs text-slate-500 font-bold">
                                                                <?php echo htmlspecialchars((string)($row['sport_type'] ?: ($row['visit_purpose'] ?: 'N/A'))); ?>
                                                            </div>
                                                        </td>
                                                        <td class="p-5 text-center text-xs font-bold text-slate-500">
                                                            <?php echo !empty($row['reg_date']) ? htmlspecialchars(date('M j, Y', strtotime((string)$row['reg_date']))) : 'N/A'; ?>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="4" class="p-20 text-center">
                                                        <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-200 border border-slate-100">
                                                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                        </div>
                                                        <p class="text-sm font-bold text-slate-400">No registration submissions found for this type.</p>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($active_sub === 'editor'): ?>
                        <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                            <div class="p-8 border-b border-slate-100">
                                <div>
                                    <h2 class="text-lg font-black text-[#0a192f]">Registration Form Customizer</h2>
                                    <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Configure field labels and dropdown choices for the public registration form</p>
                                </div>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left">
                                    <thead>
                                        <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                            <th class="p-5">Field Display Name (Label)</th>
                                            <th class="p-5">Database Key</th>
                                            <th class="p-5">Type</th>
                                            <th class="p-5">Options</th>
                                            <th class="p-5 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 text-sm font-bold text-[#0a192f]">
                                        <?php foreach ($registration_fields as $field): 
                                            $opts = json_decode($field['field_options'] ?? '[]');
                                            $opts_count = is_array($opts) ? count($opts) : 0;
                                        ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors">
                                                <td class="p-5">
                                                    <span class="font-bold"><?php echo htmlspecialchars($field['field_label']); ?></span>
                                                </td>
                                                <td class="p-5">
                                                    <code class="px-2 py-1 bg-slate-100 text-slate-600 rounded text-xs"><?php echo htmlspecialchars($field['field_key']); ?></code>
                                                </td>
                                                <td class="p-5">
                                                    <span class="capitalize text-xs px-2 py-1 bg-blue-50 text-blue-700 border border-blue-100 rounded-lg"><?php echo htmlspecialchars($field['field_type']); ?></span>
                                                </td>
                                                <td class="p-5">
                                                    <?php if ($field['field_type'] === 'select'): ?>
                                                        <span class="text-xs text-slate-500"><?php echo $opts_count; ?> options</span>
                                                    <?php else: ?>
                                                        <span class="text-xs text-slate-300">—</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-5 text-right">
                                                    <button type="button" 
                                                            onclick='openFieldEditor(<?php echo json_encode($field, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>)' 
                                                            class="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-[#005af5] rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">
                                                        Edit
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($active_tab === 'joining'): ?>
                <div class="space-y-8">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                        <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 animate-in flex flex-col h-full">
                            <h2 class="text-lg font-black text-[#0a192f] mb-4">Form Calibration</h2>
                            <p class="text-slate-500 text-xs font-bold uppercase tracking-widest mb-6 leading-relaxed">Toggle visible sections on the public-facing joining gateway.</p>
                            
                            <form method="POST" class="space-y-6 flex-1 flex flex-col">
                                <input type="hidden" name="save_sections" value="1">
                                
                                <label class="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition-all group">
                                    <span class="text-sm font-bold text-slate-700 group-hover:text-[#0a192f]">Section 1: Global Identity</span>
                                    <input type="checkbox" name="section_1_enabled" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20" <?php echo $section_1_enabled ? 'checked' : ''; ?>>
                                </label>
                                
                                <label class="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition-all group">
                                    <span class="text-sm font-bold text-slate-700 group-hover:text-[#0a192f]">Section 2: Banking & Payroll</span>
                                    <input type="checkbox" name="section_2_enabled" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20" <?php echo $section_2_enabled ? 'checked' : ''; ?>>
                                </label>

                                <button type="submit" class="w-full mt-auto px-6 py-4 bg-[#0a192f] hover:bg-slate-800 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-slate-200 transition-all active:scale-95">Update Schema</button>
                            </form>
                        </div>

                        <div class="bg-blue-600 rounded-3xl p-8 text-white shadow-xl shadow-blue-200/50 animate-in flex flex-col h-full" style="animation-delay: 0.1s">
                            <div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center text-xl mb-4">🔗</div>
                            <h3 class="font-black text-sm uppercase tracking-widest mb-2">Public Gateway</h3>
                            <p class="text-xs text-blue-100 leading-relaxed mb-6 font-bold flex-1">Candidates can access the self-service joining form via the public portal link.</p>
                            <a href="joining_information_form.php" target="_blank" class="inline-block w-full sm:w-auto text-center px-5 py-2.5 bg-white text-blue-600 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all hover:bg-blue-50 mt-auto">View Gateway &rarr;</a>
                        </div>
                    </div>

                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in w-full" style="animation-delay: 0.2s">
                        <div class="p-8 border-b border-slate-100">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <h2 class="text-lg font-black text-[#0a192f]">Registry Submissions</h2>
                                    <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Full-service lifecycle logs • Managed entries</p>
                                </div>
                                <?php if ($submission_count > 0): ?>
                                    <label class="w-full sm:max-w-xs shrink-0">
                                        <span class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Search</span>
                                        <input type="search" id="registry-submissions-search" autocomplete="off" placeholder="Name, role, department…" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] placeholder:text-slate-400 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white">
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                        <th class="p-5">Candidate Manifest</th>
                                        <th class="p-5">Unit / Division</th>
                                        <th class="p-5 text-center">Dispatch Stamp</th>
                                        <th class="p-5 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if ($submissions_list && $submissions_list->num_rows > 0): ?>
                                        <?php while ($row = $submissions_list->fetch_assoc()): ?>
                                            <tr class="submission-registry-row hover:bg-slate-50/50 transition-colors">
                                                <td class="p-5">
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars($row['full_name']); ?></span>
                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['position_job_title'] ?? 'N/A'); ?></span>
                                                    </div>
                                                </td>
                                                <td class="p-5">
                                                    <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                        <?php echo htmlspecialchars($row['department'] ?: 'SYSTEMS'); ?>
                                                    </span>
                                                </td>
                                                <td class="p-5 text-center">
                                                    <div class="flex flex-col items-center">
                                                        <span class="text-xs font-bold text-slate-600"><?php echo date('M j, Y', strtotime($row['created_at'])); ?></span>
                                                        <span class="text-[9px] text-slate-400 font-bold mt-0.5">Joined: <?php echo $row['joining_date'] ? date('M j', strtotime($row['joining_date'])) : 'Pending'; ?></span>
                                                    </div>
                                                </td>
                                                <td class="p-5 text-right">
                                                    <div class="flex flex-col items-end gap-2">
                                                        <?php if (!empty($row['onboarded_at'])): ?>
                                                            <span class="inline-flex px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-widest bg-emerald-100 text-emerald-800 border border-emerald-200">Onboarded</span>
                                                        <?php else: ?>
                                                            <button type="button" class="onboard-open-btn px-4 py-2 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm"
                                                                data-onboard-id="<?php echo (int)$row['id']; ?>"
                                                                data-candidate-name="<?php echo htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                                Onboard
                                                            </button>
                                                        <?php endif; ?>
                                                        <a href="it_joining_form_view.php?id=<?php echo (int)$row['id']; ?>" target="_blank" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm">Audit View</a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                        <tr id="registry-submissions-no-match" class="hidden">
                                            <td colspan="4" class="p-10 text-center text-sm font-bold text-slate-400">No submissions match your search.</td>
                                        </tr>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="p-20 text-center">
                                                <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-200 border border-slate-100">
                                                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                </div>
                                                <p class="text-sm font-bold text-slate-400">Registry is currently empty.</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php elseif ($active_tab === 'feedback'): ?>
                <?php include __DIR__ . '/includes/it_feedback_tab.php'; ?>
            <?php elseif ($active_tab === 'coach'): ?>
                <?php include __DIR__ . '/includes/it_coach_form_tab.php'; ?>
            <?php endif; ?>
        </div>
    </main>

    <!-- Onboard candidate: send credentials email (info@) -->
    <div id="onboard-modal" class="fixed inset-0 z-[60] hidden" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" data-onboard-dismiss></div>
        <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
            <div class="pointer-events-auto w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-100 overflow-hidden animate-in">
                <div class="p-6 border-b border-slate-100 bg-slate-50/80">
                    <h3 class="text-lg font-black text-[#0a192f]">Onboard candidate</h3>
                    <p id="onboard-modal-subtitle" class="text-xs text-slate-500 mt-1 font-semibold"></p>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-2">Credentials email is sent from info@ilitmysport.com</p>
                </div>
                <form id="onboard-form" class="p-6 space-y-4">
                    <input type="hidden" name="id" id="onboard_submission_id" value="">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Username</label>
                        <input type="text" name="username" id="onboard_username" required autocomplete="username" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Password</label>
                        <input type="password" name="password" id="onboard_password" required autocomplete="new-password" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Role</label>
                        <select name="role" id="onboard_role" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white"
                            title="Must match a role on the login page (Admin/Frontdesk covers Admin, Staff, Frontdesk, Department Head)">
                            <option value="Staff">Staff → Admin/Frontdesk login</option>
                            <option value="IT Support">IT Support</option>
                            <option value="Admin">Admin</option>
                            <option value="Specialist">Specialist</option>
                            <option value="Frontdesk">Frontdesk → Admin/Frontdesk login</option>
                            <option value="Department Head">Department Head → Admin/Frontdesk login</option>
                            <option value="Athlete">Athlete</option>
                            <option value="Visitor">Visitor</option>
                        </select>
                    </div>
                    <p id="onboard-form-error" class="text-sm font-bold text-red-600 hidden"></p>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" id="onboard-send-btn" class="flex-1 px-4 py-3 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Send</button>
                        <button type="button" class="px-4 py-3 bg-white border border-slate-200 text-slate-600 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-slate-50" data-onboard-dismiss>Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var modal = document.getElementById('onboard-modal');
        var form = document.getElementById('onboard-form');
        var subtitle = document.getElementById('onboard-modal-subtitle');
        var sid = document.getElementById('onboard_submission_id');
        var errEl = document.getElementById('onboard-form-error');
        var sendBtn = document.getElementById('onboard-send-btn');

        function openModal(id, name) {
            form.reset();
            sid.value = String(id);
            subtitle.textContent = name ? name : 'Submission #' + id;
            errEl.classList.add('hidden');
            errEl.textContent = '';
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeModal() {
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        document.querySelectorAll('.onboard-open-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(parseInt(btn.getAttribute('data-onboard-id'), 10), btn.getAttribute('data-candidate-name') || '');
            });
        });

        var dismissers = modal.querySelectorAll('[data-onboard-dismiss]');
        dismissers.forEach(function (el) { el.addEventListener('click', closeModal); });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            errEl.classList.add('hidden');
            errEl.textContent = '';
            var fd = new FormData(form);
            sendBtn.disabled = true;
            fetch('api_send_staff_credentials_email.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    sendBtn.disabled = false;
                    if (data.ok) {
                        if (data.warning && data.message) {
                            window.alert(data.message);
                        }
                        window.location.reload();
                        return;
                    }
                    errEl.textContent = data.error || 'Could not send email.';
                    errEl.classList.remove('hidden');
                })
                .catch(function () {
                    sendBtn.disabled = false;
                    errEl.textContent = 'Network error. Please try again.';
                    errEl.classList.remove('hidden');
                });
        });
    })();

    (function () {
        var input = document.getElementById('registry-submissions-search');
        if (!input) return;
        var rows = document.querySelectorAll('tr.submission-registry-row');
        var noMatch = document.getElementById('registry-submissions-no-match');
        function filterRegistry() {
            var q = (input.value || '').toLowerCase().trim();
            var visible = 0;
            rows.forEach(function (tr) {
                var text = (tr.textContent || '').toLowerCase();
                var show = !q || text.indexOf(q) !== -1;
                tr.classList.toggle('hidden', !show);
                if (show) visible++;
            });
            if (noMatch) {
                noMatch.classList.toggle('hidden', !(visible === 0 && q !== ''));
            }
        }
        input.addEventListener('input', filterRegistry);
    })();
    
    // Form Customizer Drawer Logic
    (function () {
        window.openFieldEditor = function (field) {
            document.getElementById('drawer_field_key').value = field.field_key;
            document.getElementById('drawer_field_key_display').value = field.field_key;
            document.getElementById('drawer_field_label').value = field.field_label;
            
            const optionsSection = document.getElementById('drawer_options_section');
            const optionsList = document.getElementById('drawer_options_list');
            optionsList.innerHTML = '';
            
            if (field.field_type === 'select') {
                optionsSection.classList.remove('hidden');
                let opts = [];
                try {
                    opts = JSON.parse(field.field_options) || [];
                } catch(e) {
                    opts = [];
                }
                if (opts.length === 0) {
                    addDrawerOption('');
                } else {
                    opts.forEach(opt => addDrawerOption(opt));
                }
            } else {
                optionsSection.classList.add('hidden');
            }
            
            document.getElementById('field-editor-drawer').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        };
        
        window.closeFieldEditor = function () {
            document.getElementById('field-editor-drawer').classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        };
        
        window.addDrawerOption = function (val) {
            const container = document.getElementById('drawer_options_list');
            const div = document.createElement('div');
            div.className = 'flex gap-2 items-center';
            div.innerHTML = `
                <input type="text" name="field_options[]" value="${val.replace(/"/g, '&quot;')}" required class="flex-1 px-3 py-2 rounded-lg border border-slate-200 text-xs font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                <button type="button" onclick="this.parentElement.remove()" class="p-2 text-red-500 hover:text-red-700 font-bold text-xs" title="Delete Option">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                    </svg>
                </button>
            `;
            container.appendChild(div);
        };
    })();
    </script>

    <!-- Edit Registration Field Side Drawer -->
    <div id="field-editor-drawer" class="fixed inset-0 z-[60] hidden" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="closeFieldEditor()"></div>
        <div class="absolute inset-y-0 right-0 w-full max-w-lg bg-white shadow-2xl border-l border-slate-100 flex flex-col animate-in">
            <div class="p-6 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-black text-[#0a192f]">Edit Form Field</h3>
                    <p class="text-xs text-slate-500 mt-1 font-semibold">Change display name and customize select dropdown values</p>
                </div>
                <button type="button" onclick="closeFieldEditor()" class="text-slate-400 hover:text-slate-600 font-bold text-lg">&times;</button>
            </div>
            
            <form method="POST" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="save_registration_fields" value="1">
                <input type="hidden" name="field_key" id="drawer_field_key">
                
                <div class="flex-1 overflow-y-auto p-6 space-y-6">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Field Label / Name</label>
                        <input type="text" name="field_label" id="drawer_field_label" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                    </div>
                    
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Database Key (Readonly)</label>
                        <input type="text" id="drawer_field_key_display" readonly disabled class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold text-slate-400 outline-none">
                    </div>
                    
                    <div id="drawer_options_section" class="hidden">
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400">Dropdown Options</label>
                            <button type="button" onclick="addDrawerOption('')" class="px-3 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-600 rounded-lg text-[9px] font-black uppercase tracking-widest transition-all">+ Add Option</button>
                        </div>
                        
                        <div id="drawer_options_list" class="space-y-2 max-h-80 overflow-y-auto pr-1">
                            <!-- Dynamic inputs populated via JS -->
                        </div>
                    </div>
                </div>
                
                <div class="p-6 border-t border-slate-100 bg-slate-50/80 flex gap-2">
                    <button type="submit" class="flex-1 px-4 py-3 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Save Changes</button>
                    <button type="button" onclick="closeFieldEditor()" class="px-4 py-3 bg-white border border-slate-200 text-slate-600 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-slate-50">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
<?php $conn->close(); ?>
