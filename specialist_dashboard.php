<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Specialist';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_hod = false;
$hod_department_id = 0;
$hod_department_name = '';

// Specialists can always access the dashboard; attendance is not required for access.
// My Attendance page still shows status (including "marked absent" if they failed to mark in time).

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Resolve staff_id and HOD status for this Specialist
$staff_id = null;
if ($user_id > 0) {
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role = 'Specialist'");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && ($row = $r->fetch_assoc()) && isset($row['staff_id']) && $row['staff_id'] !== null && $row['staff_id'] !== '') {
            $staff_id = (int)$row['staff_id'];
        }
        $stmt->close();
    }
    // If no users.staff_id, get staff_id from staff table (staff.user_id = this user)
    if ($staff_id === null) {
        $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $staff_id = (int)$row['staff_id'];
            }
            $stmt->close();
        }
    }
    // Resolve HOD status and department (users.is_hod, users.department_id → departments.name)
    $hod_col = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
    $dept_col = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
    if ($hod_col && $hod_col->num_rows > 0 && $dept_col && $dept_col->num_rows > 0) {
        $stmt = $conn->prepare("SELECT is_hod, department_id FROM users WHERE id = ? AND role = 'Specialist' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $user_is_hod = (isset($row['is_hod']) && ($row['is_hod'] == 1 || $row['is_hod'] === '1' || $row['is_hod'] === true));
                $user_dept_id = isset($row['department_id']) ? (int)$row['department_id'] : 0;
                if ($user_is_hod && $user_dept_id > 0) {
                    $is_hod = true;
                    $hod_department_id = $user_dept_id;
                    $d = $conn->query("SELECT name FROM departments WHERE id = " . $hod_department_id . " LIMIT 1");
                    if ($d && $d->num_rows > 0) {
                        $drow = $d->fetch_assoc();
                        $hod_department_name = trim($drow['name'] ?? '');
                    }
                }
            }
            $stmt->close();
        }
    }
}

// Logged-in user display name and photo for header
$current_user_name = trim($_SESSION['login_username'] ?? '');
$current_user_photo = '';
if ($user_id > 0) {
    $prof = $conn->query("SHOW TABLES LIKE 'user_profiles'");
    if ($prof && $prof->num_rows > 0) {
        $st = $conn->prepare("SELECT full_name, photo_path FROM user_profiles WHERE user_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                if (!empty(trim($row['full_name'] ?? ''))) $current_user_name = trim($row['full_name']);
                if (!empty(trim($row['photo_path'] ?? ''))) $current_user_photo = trim($row['photo_path']);
            }
            $st->close();
        }
    }
    if ($current_user_name === '' || strpos($current_user_name, '@') !== false) {
        $st = $conn->prepare("SELECT full_name, username FROM users WHERE id = ? AND role = 'Specialist' LIMIT 1");
        if ($st) {
            $st->bind_param("i", $user_id);
            $st->execute();
            $r = $st->get_result();
            if ($r && $row = $r->fetch_assoc()) {
                $fn = trim($row['full_name'] ?? '');
                if ($fn !== '' && strpos($fn, '@') === false) $current_user_name = $fn;
                elseif ($current_user_name === '' && !empty($row['username'])) $current_user_name = $row['username'];
            }
            $st->close();
        }
    }
}
if ($current_user_name === '') $current_user_name = 'Specialist';

$has_internship_coordinator_permission = false;
$can_mentor = false;
$can_counsellor = false;
$can_people_dept = false;
$can_appt_requests = false;
if ($user_id > 0) {
    $perm_coord = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int)$user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($perm_coord && $perm_coord->num_rows > 0) $has_internship_coordinator_permission = true;
    $perm_names = [];
    $pr = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . (int)$user_id);
    if ($pr && $pr->num_rows > 0) {
        while ($row = $pr->fetch_assoc()) $perm_names[$row['name']] = true;
    }
    $can_mentor = !empty($perm_names['mentor']);
    $can_counsellor = !empty($perm_names['counsellor']);
    $can_people_dept = !empty($perm_names['people_allocated_to_department']);
    $can_appt_requests = !empty($perm_names['appointment_requests']);
}
$has_counsellor_col = false;
$cr2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");
if ($cr2 && $cr2->num_rows > 0) $has_counsellor_col = true;
$cr_cs = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
if (!$cr_cs || $cr_cs->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");
}

// --- Tab 1: Specialist — only show patients allotted for SESSION (after counselling done). If assigned for counselling only, they show in Counsellor tab only.
$specialist_where = "r.appointment_status = 'Allotted' AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'";
if ($staff_id !== null) {
    $specialist_where .= " AND r.allotted_staff_id = " . $staff_id;
}
if ($has_counsellor_col) {
    $specialist_where .= " AND (COALESCE(r.counselling_completed, 0) = 1 OR r.counsellor_staff_id IS NULL)";
}
$has_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'")->num_rows > 0;
$pp_cols = $has_pp ? ", pp.physio_total, pp.physio_used, pp.snc_total, pp.snc_used, pp.psych_total, pp.psych_used" : "";
$pp_join = $has_pp ? " LEFT JOIN patient_packages pp ON pp.registration_id = r.id AND pp.status = 'Active' AND pp.validity_end_date >= CURDATE() AND pp.id = (SELECT MAX(p2.id) FROM patient_packages p2 WHERE p2.registration_id = r.id AND p2.status = 'Active' AND p2.validity_end_date >= CURDATE())" : "";
$my_patients = $conn->query("
    SELECT r.*, s.full_name as specialist_name, s.department " . $pp_cols . "
    FROM registrations r
    LEFT JOIN staff s ON r.allotted_staff_id = s.staff_id
    " . $pp_join . "
    WHERE " . $specialist_where . "
    ORDER BY r.reg_date DESC
");
$specialist_list = [];
if ($my_patients && $my_patients->num_rows > 0) {
    while ($row = $my_patients->fetch_assoc()) $specialist_list[] = $row;
}
$allotted_count = count($specialist_list);
$completed_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE appointment_status='Completed' AND LOWER(TRIM(COALESCE(category,''))) != 'intern'")->fetch_row()[0] ?? 0;

// --- Tab 2: Mentor — clicking the tab goes directly to specialist_interns.php (no content here)

// Ensure counselling_completed exists on registrations (so athlete can show again at front desk after counselling)
$cc_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
if (!$cc_col || $cc_col->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_completed TINYINT(1) NOT NULL DEFAULT 0");
}

// --- Tab 3: Counsellor — users assigned to this staff for counselling (not yet marked complete)
$counsellor_list = [];
if ($has_counsellor_col && $staff_id !== null) {
    $counsellor_res = $conn->query("
        SELECT r.*, s.full_name as counsellor_name 
        FROM registrations r 
        LEFT JOIN staff s ON r.counsellor_staff_id = s.staff_id 
        WHERE r.counsellor_staff_id = " . $staff_id . " 
        AND (r.counselling_completed IS NULL OR r.counselling_completed = 0)
        ORDER BY r.reg_date DESC
    ");
    if ($counsellor_res && $counsellor_res->num_rows > 0) {
        while ($row = $counsellor_res->fetch_assoc()) $counsellor_list[] = $row;
    }
} else {
    // No column or no staff_id: show empty list (Super Admin can assign later)
}

// --- HOD only: "Allocated to the Department" — only when Front desk has sent the athlete here (after payment)
$dept_allocated_list = [];
$hod_department_specialists = [];
if ($is_hod && $hod_department_id > 0) {
    $cr_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if (!$cr_dept || $cr_dept->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
    }
    $dept_alloc = $conn->query("
        SELECT r.* FROM registrations r
        WHERE r.allotted_department_id = " . $hod_department_id . "
        AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0)
        AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
        ORDER BY r.reg_date DESC
    ");
    if ($dept_alloc && $dept_alloc->num_rows > 0) {
        while ($r = $dept_alloc->fetch_assoc()) $dept_allocated_list[] = $r;
    }
    // Specialists in this department who are In Office today (for HOD assign dropdown)
    // Start from users + attendance so we include everyone in office even if staff.user_id was not set
    $today = date('Y-m-d');
    $att_tbl = $conn->query("SHOW TABLES LIKE 'specialist_attendance'");
    if ($att_tbl && $att_tbl->num_rows > 0) {
        $hod_users = $conn->query("
            SELECT u.id AS user_id, u.username, u.full_name, COALESCE(d.name, '') AS dept_name
            FROM users u
            LEFT JOIN departments d ON d.id = u.department_id
            INNER JOIN specialist_attendance a ON a.user_id = u.id AND a.attendance_date = '" . $conn->real_escape_string($today) . "'
            AND a.start_type = 'in_office' AND a.end_ts IS NULL
            WHERE (u.role = 'Specialist' OR u.role = 'Department Head') AND u.department_id = " . $hod_department_id . "
            ORDER BY u.is_hod ASC, u.full_name ASC, u.username ASC
        ");
    } else {
        $hod_users = $conn->query("
            SELECT u.id AS user_id, u.username, u.full_name, COALESCE(d.name, '') AS dept_name
            FROM users u
            LEFT JOIN departments d ON d.id = u.department_id
            WHERE (u.role = 'Specialist' OR u.role = 'Department Head') AND u.department_id = " . $hod_department_id . "
            ORDER BY u.is_hod ASC, u.full_name ASC, u.username ASC
        ");
    }
    if ($hod_users && $hod_users->num_rows > 0) {
        while ($urow = $hod_users->fetch_assoc()) {
            $uid = (int)$urow['user_id'];
            $name = trim($urow['full_name'] ?? '');
            if ($name === '' || strpos($name, '@') !== false) {
                $un = $urow['username'] ?? '';
                $at = strpos($un, '@');
                $name = ($at !== false) ? ucfirst(strtolower(substr($un, 0, $at))) : $un;
            }
            if ($name === '') $name = 'Staff #' . $uid;
            $dept_name = trim($urow['dept_name'] ?? '') ?: $hod_department_name;
            $staff_row = $conn->query("SELECT staff_id, full_name, department FROM staff WHERE user_id = $uid LIMIT 1");
            if ($staff_row && $staff_row->num_rows > 0) {
                $s = $staff_row->fetch_assoc();
                $hod_department_specialists[] = [
                    'staff_id' => (int)$s['staff_id'],
                    'full_name' => trim($s['full_name'] ?? '') !== '' && strpos($s['full_name'], '@') === false ? $s['full_name'] : $name,
                    'department' => $s['department'] ?? $dept_name,
                ];
            } else {
                $ins = $conn->prepare("INSERT INTO staff (full_name, role, department, user_id) VALUES (?, 'Specialist', ?, ?)");
                if ($ins) {
                    $ins->bind_param("ssi", $name, $dept_name, $uid);
                    if ($ins->execute()) {
                        $hod_department_specialists[] = [
                            'staff_id' => (int)$conn->insert_id,
                            'full_name' => $name,
                            'department' => $dept_name,
                        ];
                    }
                    $ins->close();
                }
            }
        }
    }
    // Appointment requests from athletes (pending) for this department
    $appointment_requests_list = [];
    $ar_table = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_table && $ar_table->num_rows > 0) {
        $ar_res = $conn->query("
            SELECT ar.id AS request_id, ar.registration_id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status,
                   r.full_name, r.phone, r.email
            FROM appointment_requests ar
            INNER JOIN registrations r ON r.id = ar.registration_id
            WHERE ar.department_id = " . $hod_department_id . " AND ar.status = 'pending'
            ORDER BY ar.requested_date ASC, ar.slot_start_time ASC
        ");
        if ($ar_res && $ar_res->num_rows > 0) {
            while ($row = $ar_res->fetch_assoc()) $appointment_requests_list[] = $row;
        }
    }
} else {
    $appointment_requests_list = [];
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Multi-Role Workspace | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <p class="text-xs text-slate-400 font-bold uppercase tracking-widest">Logged in as</p>
            <p class="text-slate-700 font-black text-sm mt-1"><?php echo htmlspecialchars($active_role); ?><?php if ($is_hod): ?> <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-100 text-amber-700 border border-amber-200">HOD</span><?php endif; ?></p>
            <?php if ($is_hod && $hod_department_name !== ''): ?>
            <p class="text-xs text-slate-400 mt-1"><?php echo htmlspecialchars($hod_department_name); ?></p>
            <?php endif; ?>
        </div>
        <nav class="p-4 space-y-1 flex-1 min-h-0 overflow-y-auto" id="sidebarNav">
            <?php if ($has_internship_coordinator_permission): ?>
            <a href="internship_coordinator.php" class="flex items-center gap-3 px-4 py-3 text-amber-600 hover:text-amber-700 hover:bg-amber-50 font-semibold rounded-xl border border-amber-200 transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                Internship Coordinator
            </a>
            <?php endif; ?>
            <!-- Specialist tab nav (default) -->
            <div id="nav-specialist" class="sidebar-panel space-y-1">
                <a href="specialist_dashboard.php" class="flex items-center gap-3 px-4 py-3 bg-blue-50 text-blue-600 border border-blue-100 font-black rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    My Workspace
                </a>
                <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    My Profile
                </a>
                <a href="specialist_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    My Attendance
                </a>
                <a href="specialist_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    My Schedule
                </a>
            </div>
            <?php if ($can_mentor): ?>
            <!-- Mentor tab nav -->
            <div id="nav-mentor" class="sidebar-panel hidden space-y-1">
                <a href="specialist_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    My Workspace
                </a>
                <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    My Profile
                </a>
                <a href="specialist_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    My Attendance
                </a>
                <a href="specialist_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    My Schedule
                </a>
                <a href="specialist_interns.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    Interns
                </a>
            </div>
            <?php endif; ?>
            <?php if ($can_counsellor): ?>
            <!-- Counsellor tab nav -->
            <div id="nav-counsellor" class="sidebar-panel hidden space-y-1">
                <a href="specialist_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    My Workspace
                </a>
                <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    My Profile
                </a>
                <a href="specialist_attendance.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    My Attendance
                </a>
                <a href="specialist_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    My Schedule
                </a>
            </div>
            <?php endif; ?>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-2.5 bg-red-50 text-red-500 hover:bg-red-500 hover:text-white border border-red-200 rounded-xl transition font-bold text-sm">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
<header class="bg-transparent z-10 relative p-4 md:p-6 flex flex-wrap justify-between items-center gap-4 flex-shrink-0">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Clinical Workspace</h1>
                <p class="text-slate-500 text-sm mt-1">Specialist<?php if ($is_hod): ?> <span class="text-[#005af5] font-medium">(HOD)</span><?php endif; ?><?php if ($can_mentor): ?> · Mentor<?php endif; ?><?php if ($can_counsellor): ?> · Counsellor<?php endif; ?></p>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-right hidden sm:block">
                    <span class="block font-medium text-[#0a192f]"><?php echo htmlspecialchars($current_user_name); ?></span>
                    <?php if ($hod_department_name !== ''): ?>
                    <span class="block text-xs text-slate-500"><?php echo htmlspecialchars($hod_department_name); ?></span>
                    <?php endif; ?>
                </span>
                <?php if ($current_user_photo !== ''): ?>
                <span class="w-10 h-10 rounded-full bg-slate-50 border border-slate-300 overflow-hidden flex-shrink-0 flex items-center justify-center">
                    <img src="<?php echo htmlspecialchars($current_user_photo, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                    <span class="w-full h-full rounded-full bg-gray-600 flex items-center justify-center text-sm font-bold text-white" style="display:none"><?php echo htmlspecialchars(strtoupper(substr($current_user_name, 0, 1))); ?></span>
                </span>
                <?php else: ?>
                <span class="w-10 h-10 rounded-full bg-gray-600 border border-slate-200 flex items-center justify-center text-sm font-bold text-white flex-shrink-0"><?php echo htmlspecialchars(strtoupper(substr($current_user_name, 0, 1))); ?></span>
                <?php endif; ?>
            </div>
        </div>
</header>

        <!-- Tab bar -->
        <div class="flex gap-1 px-6 pt-4 pb-0 border-b border-white/50 bg-white/90 backdrop-blur-2xl shadow-sm/50 flex-shrink-0">
            <button type="button" id="tabSpecialist" class="role-tab px-5 py-3 rounded-t-lg font-medium transition bg-[#005af5]/10 border border-b-0 border-[#005af5]/20 text-[#005af5] shadow-sm font-semibold" data-role="specialist">Specialist</button>
            <?php if ($can_mentor): ?><button type="button" id="tabMentor" class="role-tab px-5 py-3 rounded-t-lg font-medium transition text-slate-500 hover:text-[#005af5] hover:bg-white" data-role="mentor">Mentor</button><?php endif; ?>
            <?php if ($can_counsellor): ?><button type="button" id="tabCounsellor" class="role-tab px-5 py-3 rounded-t-lg font-medium transition text-slate-500 hover:text-[#005af5] hover:bg-white" data-role="counsellor">Counsellor</button><?php endif; ?>
        </div>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <!-- Tab 1: Specialist (default) -->
            <div id="content-specialist" class="role-content">
                <a href="specialist_attendance.php" class="block mb-6 p-4 bg-[#005af5]/10 border border-[#005af5]/50 rounded-xl text-[#005af5] hover:bg-green-900/30 transition">
                    <span class="font-medium">📋 My Attendance</span> — Mark start of day (In Office / Out of Office) and end of day. You appear as available for patient booking only when marked <strong>In Office</strong>.
                </a>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
                        <div>
                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Today's Queue</p>
                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $allotted_count; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">⏳</div>
                    </div>
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
                        <div>
                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Completed Sessions</p>
                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $completed_count; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-[#005af5] text-2xl">✅</div>
                    </div>
                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
                        <div>
                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Pending Notes</p>
                            <p class="text-3xl font-bold text-red-400 mt-1">—</p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-red-500/20 flex items-center justify-center text-red-400 text-2xl">📝</div>
                    </div>
                </div>
                <?php if ($is_hod): ?>
                <div class="flex flex-wrap gap-1 mb-4 border-b border-white/50">
                    <button type="button" id="patientTabAllotted" class="patient-list-tab px-4 py-2 rounded-t-lg font-medium transition bg-[#005af5]/10 border border-b-0 border-[#005af5]/20 text-[#005af5] shadow-sm font-semibold" data-list="allotted">People Allocated to You</button>
                    <button type="button" id="patientTabDept" class="patient-list-tab px-4 py-2 rounded-t-lg font-medium transition text-slate-500 hover:text-[#005af5] hover:bg-white" data-list="dept">People Allocated to the Department</button>
                    <button type="button" id="patientTabApptRequests" class="patient-list-tab px-4 py-2 rounded-t-lg font-medium transition text-slate-500 hover:text-[#005af5] hover:bg-white" data-list="appt_requests">Appointment Requests</button>
                </div>
                <?php endif; ?>
                <div id="patientListAllotted" class="patient-list-panel">
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-6 border-b border-white/50 flex justify-between items-center">
                        <h2 class="text-lg font-bold text-[#0a192f]"><?php echo $is_hod ? 'People Allocated to You' : 'Athletes / Patients Allotted to You'; ?></h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                    <th class="p-4 font-medium">Patient Name</th>
                                    <th class="p-4 font-medium">Sport / Purpose</th>
                                    <th class="p-4 font-medium">Assigned To</th>
                                    <th class="p-4 font-medium">Department</th>
                                    <th class="p-4 font-medium text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (!empty($specialist_list)) {
                                    foreach ($specialist_list as $row) {
                                        $purpose = $row['visit_purpose'] ?? '';
                                        if (!empty($row['sport_type'])) $purpose = $row['sport_type'] . ' – ' . $purpose;
                                        $dept = strtolower(trim($row['department'] ?? ''));
                                        $session_info = '';
                                        if (!empty($row['physio_total']) || !empty($row['snc_total']) || !empty($row['psych_total'])) {
                                            if (strpos($dept, 'physio') !== false && (int)($row['physio_total'] ?? 0) > 0) {
                                                $session_info = ' (Session ' . ((int)($row['physio_used'] ?? 0) + 1) . ' of ' . (int)$row['physio_total'] . ')';
                                            } elseif ((strpos($dept, 'strength') !== false || strpos($dept, 'conditioning') !== false || $dept === 's and c') && (int)($row['snc_total'] ?? 0) > 0) {
                                                $session_info = ' (Session ' . ((int)($row['snc_used'] ?? 0) + 1) . ' of ' . (int)$row['snc_total'] . ')';
                                            } elseif (strpos($dept, 'psych') !== false && (int)($row['psych_total'] ?? 0) > 0) {
                                                $session_info = ' (Session ' . ((int)($row['psych_used'] ?? 0) + 1) . ' of ' . (int)$row['psych_total'] . ')';
                                            }
                                        }
                                        if ($session_info !== '') $purpose .= $session_info;
                                        echo "<tr class='hover:bg-white/80 transition'>";
                                        echo "<td class='p-4 font-bold text-[#0a192f]'>" . htmlspecialchars($row['full_name']) . "</td>";
                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($purpose) . "</td>";
                                        echo "<td class='p-4 text-blue-400 font-medium'>" . htmlspecialchars($row['specialist_name'] ?? '—') . "</td>";
                                        echo "<td class='p-4 text-slate-500'><span class='bg-slate-50 px-2 py-1 rounded text-xs'>" . htmlspecialchars($row['department'] ?? '—') . "</span></td>";
                                        echo "<td class='p-4 text-right'><a href='view_profile.php?id=" . (int)$row['id'] . "' class='inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition'>Start Session</a></td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='5' class='p-8 text-center text-slate-500'>No athletes currently allotted to you. " . ($staff_id === null ? "Link your account to a staff record (users.staff_id) to see your list." : "") . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                </div>
                <?php if ($is_hod): ?>
                <div id="patientListDept" class="patient-list-panel hidden">
                <?php if ($can_people_dept): ?>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-6 border-b border-white/50">
                        <h2 class="text-lg font-bold text-[#0a192f]">People Allocated to the Department</h2>
                        <p class="text-slate-500 text-sm mt-1">Patients sent to <?php echo $hod_department_name !== '' ? htmlspecialchars($hod_department_name) : 'your department'; ?> by Front desk (after payment). Only specialists marked <strong>In Office</strong> today are listed. Click Assign to choose date and time slot (30 min + 5 min break for this department; S&C uses 1 hr + 5 min).</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                    <th class="p-4 font-medium">Patient Name</th>
                                    <th class="p-4 font-medium">Sport / Purpose</th>
                                    <th class="p-4 font-medium">Contact</th>
                                    <th class="p-4 font-medium">Assign to Specialist</th>
                                    <th class="p-4 font-medium text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (!empty($dept_allocated_list)) {
                                    foreach ($dept_allocated_list as $row) {
                                        $purpose = $row['visit_purpose'] ?? '';
                                        if (!empty($row['sport_type'])) $purpose = $row['sport_type'] . ' – ' . $purpose;
                                        $rid = (int)$row['id'];
                                        echo "<tr class='hover:bg-white/80 transition' data-reg-id='" . $rid . "'>";
                                        echo "<td class='p-4 font-bold text-[#0a192f]'>" . htmlspecialchars($row['full_name']) . "</td>";
                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($purpose) . "</td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($row['phone'] ?? '—') . "</td>";
                                        echo "<td class='p-4'>";
                                        echo "<select class='assign-specialist-select w-full max-w-xs bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-white text-sm' data-reg-id='" . $rid . "'>";
                                        echo "<option value=''>— Select specialist —</option>";
                                        foreach ($hod_department_specialists as $spec) {
                                            echo "<option value='" . (int)$spec['staff_id'] . "'>" . htmlspecialchars($spec['full_name']) . "</option>";
                                        }
                                        echo "</select>";
                                        echo "</td>";
                                        echo "<td class='p-4 text-right'><button type='button' class='assign-patient-btn bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition' data-reg-id='" . $rid . "' data-name='" . htmlspecialchars($row['full_name'], ENT_QUOTES) . "'>Assign</button></td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='5' class='p-8 text-center text-slate-500'>No patients allocated to the department. Front desk sends athletes here after payment using &quot;Send to Department&quot; on the dashboard.</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php else: ?>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden"><div class="p-8 text-center text-slate-500">You do not have permission to view this section. Contact your administrator for access.</div></div>
                <?php endif; ?>
                </div>
                <div id="patientListApptRequests" class="patient-list-panel hidden">
                <?php if ($can_people_dept): ?>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-6 border-b border-white/50">
                        <h2 class="text-lg font-bold text-[#0a192f]">Appointment Requests</h2>
                        <p class="text-slate-500 text-sm mt-1">Athletes have requested appointments for <?php echo $is_hod && $hod_department_name !== '' ? htmlspecialchars($hod_department_name) : 'this department'; ?>. <?php if ($is_hod): ?>Assign each request to a specialist below.<?php else: ?>Only HOD can assign these requests.<?php endif; ?></p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                    <th class="p-4 font-medium">Athlete</th>
                                    <th class="p-4 font-medium">Contact</th>
                                    <th class="p-4 font-medium">Requested date</th>
                                    <th class="p-4 font-medium">Time slot</th>
                                    <th class="p-4 font-medium">Assign to Specialist</th>
                                    <th class="p-4 font-medium text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (!empty($appointment_requests_list)) {
                                    foreach ($appointment_requests_list as $ar) {
                                        $req_id = (int)$ar['request_id'];
                                        $slot_start = $ar['slot_start_time'];
                                        $slot_end = $ar['slot_end_time'];
                                        if (is_string($slot_start) && strlen($slot_start) > 5) $slot_start = substr($slot_start, 0, 5);
                                        if (is_string($slot_end) && strlen($slot_end) > 5) $slot_end = substr($slot_end, 0, 5);
                                        $slot_label = $slot_start . ' – ' . $slot_end;
                                        echo "<tr class='hover:bg-white/80 transition' data-request-id='" . $req_id . "'>";
                                        echo "<td class='p-4 font-bold text-[#0a192f]'>" . htmlspecialchars($ar['full_name']) . "</td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($ar['phone'] ?? $ar['email'] ?? '—') . "</td>";
                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($ar['requested_date']) . "</td>";
                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($slot_label) . "</td>";
                                        echo "<td class='p-4'>";
                                        echo "<select class='assign-request-specialist-select w-full max-w-xs bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-white text-sm' data-request-id='" . $req_id . "'>";
                                        echo "<option value=''>— Select specialist —</option>";
                                        foreach ($hod_department_specialists as $spec) {
                                            echo "<option value='" . (int)$spec['staff_id'] . "'>" . htmlspecialchars($spec['full_name']) . "</option>";
                                        }
                                        echo "</select>";
                                        echo "</td>";
                                        echo "<td class='p-4 text-right'><button type='button' class='assign-request-btn bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition' data-request-id='" . $req_id . "' data-name='" . htmlspecialchars($ar['full_name'], ENT_QUOTES) . "'>Assign</button></td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='6' class='p-8 text-center text-slate-500'>No pending appointment requests. Athletes will appear here when they book from their dashboard.</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php else: ?>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden"><div class="p-8 text-center text-slate-500">You do not have permission to view this section. Contact your administrator for access.</div></div>
                <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- HOD: Assign patient modal (date + time slot) -->
            <div id="assignPatientModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" id="assignModalBackdrop"></div>
                    <div class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl max-w-md w-full p-6">
                        <h3 class="text-lg font-bold text-[#0a192f] mb-4">Assign patient to specialist</h3>
                        <p id="assignModalPatientName" class="text-slate-500 text-sm mb-4"></p>
                        <p id="assignModalSpecialistName" class="text-[#005af5] font-medium mb-4"></p>
                        <input type="hidden" id="assignModalRegId" value="">
                        <input type="hidden" id="assignModalStaffId" value="">
                        <input type="hidden" id="assignModalDeptId" value="<?php echo (int)$hod_department_id; ?>">
                        <input type="hidden" id="assignModalDeptName" value="<?php echo htmlspecialchars($hod_department_name ?? '', ENT_QUOTES); ?>">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-slate-500 text-sm mb-1">Date</label>
                                <input type="date" id="assignModalDate" class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg" min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div id="assignModalSlotWrap" class="hidden">
                                <label class="block text-slate-500 text-sm mb-1">Time slot</label>
                                <div id="assignModalSlotGrid" class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-48 overflow-y-auto rounded-lg border border-slate-300 p-3 bg-slate-50/50 backdrop-blur-sm shadow-inner"></div>
                                <input type="hidden" id="assignModalSlotValue" value="">
                                <p id="assignModalSlotHint" class="text-slate-500 text-xs mt-1"></p>
                            </div>
                            <div id="assignModalSpecialistWrap" class="hidden">
                                <label class="block text-slate-500 text-sm mb-1">Specialist (in office &amp; free for this slot)</label>
                                <select id="assignModalSpecialistSelect" class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg">
                                    <option value="">Select slot first</option>
                                </select>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button type="button" id="assignModalCancel" class="px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white rounded-lg transition">Cancel</button>
                            <button type="button" id="assignModalConfirm" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-medium transition disabled:opacity-50" disabled>Confirm Assign</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Mentor — no content; clicking the tab navigates directly to specialist_interns.php -->

            <!-- Tab 3: Counsellor -->
            <div id="content-counsellor" class="role-content hidden">
                <div class="mb-6 p-4 bg-[#005af5]/10 border border-[#005af5]/50 rounded-xl text-indigo-200">
                    <span class="font-medium">💬 Counsellor view</span> — When Front Desk assigns a case to you via &quot;Assign to Counsellor&quot;, it appears here. Review the case and use <strong>View Profile &amp; Counsel</strong> to open the profile and counselling form, add notes, and mark the session as Completed when done.
                </div>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="p-6 border-b border-white/50">
                        <h2 class="text-lg font-bold text-[#0a192f]">Assigned for Counselling</h2>
                        <p class="text-slate-500 text-sm mt-1">Cases assigned to you from the Front Desk (counsellor_staff_id). If an athlete was just assigned to you, refresh this page to see them.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                    <th class="p-4 font-medium">Name</th>
                                    <th class="p-4 font-medium">Category</th>
                                    <th class="p-4 font-medium">Contact</th>
                                    <th class="p-4 font-medium">Status</th>
                                    <th class="p-4 font-medium text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (!empty($counsellor_list)) {
                                    foreach ($counsellor_list as $row) {
                                        $cat = ucwords(str_replace('_', ' ', trim($row['category'] ?? '')));
                                        $c_status = $row['counselling_status'] ?? '';
                                        $is_done = ($c_status === 'completed');
                                        echo "<tr class='hover:bg-white/80 transition'>";
                                        echo "<td class='p-4 font-medium text-[#0a192f]'>" . htmlspecialchars($row['full_name']) . "</td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($cat) . "</td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($row['phone'] ?? '—') . "</td>";
                                        echo "<td class='p-4'>";
                                        if ($is_done) {
                                            echo "<span class='text-green-400 font-medium'>Completed</span>";
                                        } else {
                                            echo "<span class='text-[#005af5]'>Pending</span>";
                                        }
                                        echo "</td>";
                                        echo "<td class='p-4 text-right'>";
                                        echo "<a href='view_profile.php?id=" . (int)$row['id'] . "' class='inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition'>View Profile &amp; Counsel</a>";
                                        echo "</td></tr>";
                                    }
                                } else {
                                    $msg = 'No athletes assigned to you for counselling.';
                                    if (!$has_counsellor_col) {
                                        $msg .= ' (Add counsellor_staff_id to registrations and assign athletes to your staff_id.)';
                                    } elseif ($staff_id === null) {
                                        $msg .= ' Your login is not linked to a staff profile. Ask an admin to link your account in <strong>Manage Staff</strong> (Link to login) so assigned athletes appear here.';
                                    }
                                    echo "<tr><td colspan='5' class='p-8 text-center text-slate-500'>" . $msg . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Counselling Form Modal (placeholder – form coming soon) -->
    <div id="counselModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" id="counselModalBackdrop"></div>
            <div class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-hidden">
                <div class="p-6 border-b border-white/50 flex justify-between items-center">
                    <h3 class="text-lg font-bold">Counselling Form — <span id="counselModalName"></span></h3>
                    <button type="button" id="counselModalClose" class="text-slate-500 hover:text-white p-1 rounded">✕</button>
                </div>
                <form id="counsellingForm" class="p-6 overflow-y-auto max-h-[60vh]">
                    <input type="hidden" name="registration_id" id="counselRegId" value="">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Date of session</label>
                            <input type="date" name="note_date" id="counselNoteDate" class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg" required>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Refer to department</label>
                            <select name="refer_to_department" id="counselReferToDept" class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg">
                                <option value="">— None —</option>
                                <option value="Strength and conditioning">Strength and conditioning</option>
                                <option value="Physiotherapy">Physiotherapy</option>
                                <option value="Biomechanics">Biomechanics</option>
                                <option value="Nutrition">Nutrition</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 text-sm mb-1">Notes</label>
                            <textarea name="note_text" id="counselNoteText" rows="6" class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-3 py-2 rounded-lg" placeholder="Type your counselling notes here. These will be saved and visible to the front desk."></textarea>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-between items-center gap-3 flex-wrap">
                        <button type="button" id="counselMarkCompletedBtn" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-bold transition">Mark session as Completed</button>
                        <div class="flex gap-3">
                            <button type="button" id="counselModalCancel" class="px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white rounded-lg transition">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg font-medium transition">Save notes</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var activeRole = 'specialist';
        var tabSpecialist = document.getElementById('tabSpecialist');
        var tabMentor = document.getElementById('tabMentor');
        var tabCounsellor = document.getElementById('tabCounsellor');
        var contentSpecialist = document.getElementById('content-specialist');
        var contentMentor = document.getElementById('content-mentor');
        var contentCounsellor = document.getElementById('content-counsellor');
        var navSpecialist = document.getElementById('nav-specialist');
        var navMentor = document.getElementById('nav-mentor');
        var navCounsellor = document.getElementById('nav-counsellor');

        var activeTabClass = 'bg-[#005af5]/10 border border-b-0 border-[#005af5]/20 text-[#005af5] shadow-sm font-semibold';
        var inactiveTabClass = 'text-slate-500 hover:text-[#005af5] hover:bg-white';

        function setActiveRole(role) {
            activeRole = role;
            [contentSpecialist, contentMentor, contentCounsellor].forEach(function(el) { if (el) el.classList.add('hidden'); });
            [navSpecialist, navMentor, navCounsellor].forEach(function(el) { if (el) el.classList.add('hidden'); });
            if (tabSpecialist) tabSpecialist.className = 'role-tab px-5 py-3 rounded-t-lg font-medium transition ' + inactiveTabClass;
            if (tabMentor) tabMentor.className = 'role-tab px-5 py-3 rounded-t-lg font-medium transition ' + inactiveTabClass;
            if (tabCounsellor) tabCounsellor.className = 'role-tab px-5 py-3 rounded-t-lg font-medium transition ' + inactiveTabClass;

            if (role === 'specialist') {
                if (contentSpecialist) contentSpecialist.classList.remove('hidden');
                if (navSpecialist) navSpecialist.classList.remove('hidden');
                if (tabSpecialist) tabSpecialist.className = 'role-tab px-5 py-3 rounded-t-lg font-medium transition ' + activeTabClass;
            } else if (role === 'mentor') {
                if (contentMentor) contentMentor.classList.remove('hidden');
                if (navMentor) navMentor.classList.remove('hidden');
                if (tabMentor) tabMentor.className = 'role-tab px-5 py-3 rounded-t-lg font-medium transition bg-[#005af5]/10 border border-b-0 border-[#005af5]/20 text-[#005af5] shadow-sm font-semibold';
            } else {
                if (contentCounsellor) contentCounsellor.classList.remove('hidden');
                if (navCounsellor) navCounsellor.classList.remove('hidden');
                if (tabCounsellor) tabCounsellor.className = 'role-tab px-5 py-3 rounded-t-lg font-medium transition bg-[#005af5]/10 border border-b-0 border-[#005af5]/20 text-[#005af5] shadow-sm font-semibold';
            }
            window.location.hash = role;
        }

        if (tabSpecialist) tabSpecialist.addEventListener('click', function() { setActiveRole('specialist'); });
        if (tabMentor) tabMentor.addEventListener('click', function() { window.location.href = 'specialist_interns.php'; return; });
        if (tabCounsellor) tabCounsellor.addEventListener('click', function() { setActiveRole('counsellor'); });

        var hash = (window.location.hash || '').replace('#', '');
        if (hash === 'mentor' && tabMentor) { window.location.href = 'specialist_interns.php'; return; }
        if (hash === 'counsellor' && tabCounsellor) setActiveRole('counsellor');
        else setActiveRole('specialist');

        // HOD: Patient list sub-tabs (Allotted / Allocated to Dept / Appointment Requests)
        var patientTabAllotted = document.getElementById('patientTabAllotted');
        var patientTabDept = document.getElementById('patientTabDept');
        var patientTabApptRequests = document.getElementById('patientTabApptRequests');
        var patientListAllotted = document.getElementById('patientListAllotted');
        var patientListDept = document.getElementById('patientListDept');
        var patientListApptRequests = document.getElementById('patientListApptRequests');
        if (patientTabAllotted && patientListAllotted) {
            var activePatientTab = 'bg-[#005af5]/10 border border-b-0 border-[#005af5]/20 text-[#005af5] shadow-sm font-semibold';
            var inactivePatientTab = 'text-slate-500 hover:text-[#005af5] hover:bg-white';
            patientTabAllotted.addEventListener('click', function() {
                patientTabAllotted.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + activePatientTab;
                if (patientTabDept) patientTabDept.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + inactivePatientTab;
                if (patientTabApptRequests) patientTabApptRequests.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + inactivePatientTab;
                patientListAllotted.classList.remove('hidden');
                if (patientListDept) patientListDept.classList.add('hidden');
                if (patientListApptRequests) patientListApptRequests.classList.add('hidden');
            });
            if (patientTabDept && patientListDept) {
                patientTabDept.addEventListener('click', function() {
                    patientTabDept.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + activePatientTab;
                    patientTabAllotted.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + inactivePatientTab;
                    if (patientTabApptRequests) patientTabApptRequests.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + inactivePatientTab;
                    patientListDept.classList.remove('hidden');
                    patientListAllotted.classList.add('hidden');
                    if (patientListApptRequests) patientListApptRequests.classList.add('hidden');
                });
            }
            if (patientTabApptRequests && patientListApptRequests) {
                patientTabApptRequests.addEventListener('click', function() {
                    patientTabApptRequests.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + activePatientTab;
                    patientTabAllotted.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + inactivePatientTab;
                    if (patientTabDept) patientTabDept.className = 'patient-list-tab px-4 py-2 rounded-t-lg font-medium transition ' + inactivePatientTab;
                    patientListApptRequests.classList.remove('hidden');
                    patientListAllotted.classList.add('hidden');
                    if (patientListDept) patientListDept.classList.add('hidden');
                });
            }
        }

        // HOD: Assign patient to specialist — open modal, then pick date + slot
        var assignModal = document.getElementById('assignPatientModal');
        var assignModalRegId = document.getElementById('assignModalRegId');
        var assignModalStaffId = document.getElementById('assignModalStaffId');
        var assignModalDeptId = document.getElementById('assignModalDeptId');
        var assignModalPatientName = document.getElementById('assignModalPatientName');
        var assignModalSpecialistName = document.getElementById('assignModalSpecialistName');
        var assignModalDate = document.getElementById('assignModalDate');
        var assignModalSlotWrap = document.getElementById('assignModalSlotWrap');
        var assignModalSlotHint = document.getElementById('assignModalSlotHint');
        var assignModalConfirm = document.getElementById('assignModalConfirm');

        function openAssignModal(regId, patientName, staffId, specialistName) {
            if (!assignModalRegId) return;
            assignModalRegId.value = regId;
            assignModalStaffId.value = staffId;
            if (assignModalPatientName) assignModalPatientName.textContent = 'Patient: ' + patientName;
            if (assignModalSpecialistName) assignModalSpecialistName.textContent = 'Specialist: ' + specialistName;
            assignModalDate.value = '';
            var slotGrid = document.getElementById('assignModalSlotGrid');
            if (slotGrid) slotGrid.innerHTML = '';
            var slotValueEl = document.getElementById('assignModalSlotValue');
            if (slotValueEl) slotValueEl.value = '';
            assignModalSlotWrap.classList.add('hidden');
            var specialistWrap = document.getElementById('assignModalSpecialistWrap');
            var specialistSelect = document.getElementById('assignModalSpecialistSelect');
            if (specialistWrap) specialistWrap.classList.add('hidden');
            if (specialistSelect) specialistSelect.innerHTML = '<option value="">Select slot first</option>';
            assignModalConfirm.disabled = true;
            if (assignModal) assignModal.classList.remove('hidden');
        }

        function closeAssignModal() {
            if (assignModal) assignModal.classList.add('hidden');
        }

        function doAssignModalSlotSelected(slotVal) {
            var specialistWrap = document.getElementById('assignModalSpecialistWrap');
            var specialistSelect = document.getElementById('assignModalSpecialistSelect');
            var deptNameEl = document.getElementById('assignModalDeptName');
            var dateEl = document.getElementById('assignModalDate');
            if (!slotVal || slotVal.indexOf('|') === -1) {
                if (specialistWrap) specialistWrap.classList.add('hidden');
                assignModalConfirm.disabled = true;
                return;
            }
            var parts = slotVal.split('|');
            var time = parts[0];
            var date = dateEl ? dateEl.value : '';
            var deptName = deptNameEl ? deptNameEl.value : '';
            if (!date || !deptName) { assignModalConfirm.disabled = true; return; }
            specialistSelect.innerHTML = '<option value="">Loading…</option>';
            specialistWrap.classList.remove('hidden');
            var preStaffId = assignModalStaffId ? assignModalStaffId.value : '';
            fetch('get_in_office_specialists.php?department=' + encodeURIComponent(deptName) + '&date=' + encodeURIComponent(date) + '&time=' + encodeURIComponent(time))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    specialistSelect.innerHTML = '<option value="">— Choose specialist —</option>';
                    var foundPreSelected = false;
                    if (data.ok && data.specialists && data.specialists.length > 0) {
                        data.specialists.forEach(function(s) {
                            var opt = document.createElement('option');
                            opt.value = s.staff_id;
                            opt.textContent = s.full_name;
                            if (String(s.staff_id) === String(preStaffId)) {
                                foundPreSelected = true;
                                opt.selected = true;
                            }
                            specialistSelect.appendChild(opt);
                        });
                    }
                    if (preStaffId && !foundPreSelected && assignModalSpecialistName) {
                        var label = (assignModalSpecialistName.textContent || '').replace(/^Specialist:\s*/i, '').trim() || 'Selected specialist';
                        var opt = document.createElement('option');
                        opt.value = preStaffId;
                        opt.textContent = label;
                        opt.selected = true;
                        specialistSelect.insertBefore(opt, specialistSelect.firstChild.nextSibling);
                    }
                    assignModalConfirm.disabled = !specialistSelect.value;
                })
                .catch(function() {
                    specialistSelect.innerHTML = '<option value="">Error loading specialists</option>';
                    assignModalConfirm.disabled = true;
                });
        }

        if (assignModalDate) {
            assignModalDate.addEventListener('change', function() {
                var date = this.value;
                var staffId = assignModalStaffId ? assignModalStaffId.value : '';
                var deptId = assignModalDeptId ? assignModalDeptId.value : '';
                if (!date || !staffId || !deptId) {
                    assignModalSlotWrap.classList.add('hidden');
                    var sw = document.getElementById('assignModalSpecialistWrap');
                    if (sw) sw.classList.add('hidden');
                    return;
                }
                var sw = document.getElementById('assignModalSpecialistWrap');
                if (sw) sw.classList.add('hidden');
                var slotValueEl = document.getElementById('assignModalSlotValue');
                if (slotValueEl) slotValueEl.value = '';
                var slotGrid = document.getElementById('assignModalSlotGrid');
                if (slotGrid) slotGrid.innerHTML = '<p class="text-slate-500 col-span-full py-3">Loading slots…</p>';
                assignModalSlotWrap.classList.remove('hidden');
                var now = new Date();
                var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
                var nowParam = (date === todayStr) ? ('&now=' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0')) : '';
                fetch('get_hod_assign_slots.php?date=' + encodeURIComponent(date) + '&staff_id=' + encodeURIComponent(staffId) + '&department_id=' + encodeURIComponent(deptId) + nowParam)
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (slotGrid) slotGrid.innerHTML = '';
                        if (data.ok && data.slots && data.slots.length > 0) {
                            data.slots.forEach(function(s) {
                                var card = document.createElement('button');
                                card.type = 'button';
                                card.className = 'assign-slot-card text-left px-3 py-2.5 rounded-lg border border-slate-300 bg-slate-50/80 hover:border-[#005af5] hover:bg-amber-900/20 text-slate-600 hover:text-white transition text-sm';
                                card.dataset.start = s.start;
                                card.dataset.end = s.end;
                                card.innerHTML = '<span class="font-medium">' + (s.label || s.start + ' – ' + s.end) + '</span>';
                                card.onclick = function() {
                                    document.querySelectorAll('.assign-slot-card').forEach(function(c) {
                                        c.classList.remove('border-[#005af5]', 'bg-amber-900/30', 'text-white', 'ring-2', 'ring-amber-500');
                                        c.classList.add('border-slate-300', 'text-slate-600');
                                    });
                                    this.classList.remove('border-slate-300', 'text-slate-600');
                                    this.classList.add('border-[#005af5]', 'bg-amber-900/30', 'text-white', 'ring-2', 'ring-amber-500');
                                    var val = this.dataset.start + '|' + this.dataset.end;
                                    if (slotValueEl) slotValueEl.value = val;
                                    doAssignModalSlotSelected(val);
                                };
                                slotGrid.appendChild(card);
                            });
                            if (data.department && data.department.toLowerCase().indexOf('strength') !== -1) assignModalSlotHint.textContent = '1-hour slots, 5-min break (S&C). Past times hidden for today.';
                            else assignModalSlotHint.textContent = '30-min slots, 5-min break. Past times hidden for today.';
                        } else {
                            assignModalSlotHint.textContent = data.message || 'Specialist may be out of office or all slots booked.';
                        }
                        assignModalConfirm.disabled = true;
                    })
                    .catch(function() {
                        if (slotGrid) slotGrid.innerHTML = '<p class="text-slate-500 col-span-full py-3">Error loading slots.</p>';
                        assignModalConfirm.disabled = true;
                    });
            });
        }
        if (document.getElementById('assignModalSpecialistSelect')) document.getElementById('assignModalSpecialistSelect').addEventListener('change', function() { assignModalConfirm.disabled = !this.value; });
        if (document.getElementById('assignModalCancel')) document.getElementById('assignModalCancel').addEventListener('click', closeAssignModal);
        if (document.getElementById('assignModalBackdrop')) document.getElementById('assignModalBackdrop').addEventListener('click', closeAssignModal);
        if (assignModalConfirm) {
            assignModalConfirm.addEventListener('click', function() {
                var regId = assignModalRegId ? assignModalRegId.value : '';
                var specialistSelect = document.getElementById('assignModalSpecialistSelect');
                var staffId = specialistSelect ? specialistSelect.value : (assignModalStaffId ? assignModalStaffId.value : '');
                var date = assignModalDate ? assignModalDate.value : '';
                var slotValueEl = document.getElementById('assignModalSlotValue');
                var slotVal = slotValueEl ? slotValueEl.value : '';
                if (!regId || !staffId || !date || !slotVal || slotVal.indexOf('|') === -1) return;
                var parts = slotVal.split('|');
                var fd = new FormData();
                fd.append('registration_id', regId);
                fd.append('staff_id', staffId);
                fd.append('appointment_date', date);
                fd.append('appointment_time', parts[0]);
                assignModalConfirm.disabled = true;
                fetch('assign_patient_to_specialist.php', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            alert(data.message || 'Assigned.');
                            closeAssignModal();
                            window.location.reload();
                        } else {
                            alert(data.message || 'Failed.');
                            assignModalConfirm.disabled = false;
                        }
                    })
                    .catch(function() { alert('Request failed.'); assignModalConfirm.disabled = false; });
            });
        }

        document.querySelectorAll('.assign-patient-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var regId = this.getAttribute('data-reg-id');
                var name = this.getAttribute('data-name') || 'Patient';
                var row = this.closest('tr');
                var select = row ? row.querySelector('.assign-specialist-select') : null;
                var staffId = select ? select.value : '';
                var specialistName = select ? select.options[select.selectedIndex].text : '';
                if (!staffId) {
                    alert('Please select a specialist first.');
                    return;
                }
                openAssignModal(regId, name, staffId, specialistName);
            });
        });

        // HOD: Assign appointment request to specialist
        document.querySelectorAll('.assign-request-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var requestId = this.getAttribute('data-request-id');
                var row = this.closest('tr');
                var select = row ? row.querySelector('.assign-request-specialist-select') : null;
                var staffId = select ? select.value : '';
                if (!staffId) {
                    alert('Please select a specialist first.');
                    return;
                }
                var fd = new FormData();
                fd.append('request_id', requestId);
                fd.append('staff_id', staffId);
                fetch('assign_appointment_request.php', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            alert(data.message || 'Assigned.');
                            window.location.reload();
                        } else {
                            alert(data.message || 'Failed.');
                        }
                    })
                    .catch(function() { alert('Request failed.'); });
            });
        });

        // Counselling modal
        var counselModal = document.getElementById('counselModal');
        var counselModalName = document.getElementById('counselModalName');
        var counselRegId = document.getElementById('counselRegId');
        var counselNoteDate = document.getElementById('counselNoteDate');
        var counselNoteText = document.getElementById('counselNoteText');
        var counselForm = document.getElementById('counsellingForm');
        if (!counselNoteDate.value) counselNoteDate.value = new Date().toISOString().slice(0, 10);

        document.querySelectorAll('.open-counsel-modal').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = this.getAttribute('data-reg-id');
                var name = this.getAttribute('data-name') || 'Patient';
                if (counselRegId) counselRegId.value = id;
                if (counselModalName) counselModalName.textContent = name;
                if (counselNoteDate) counselNoteDate.value = new Date().toISOString().slice(0, 10);
                if (counselNoteText) counselNoteText.value = '';
                var counselReferToDept = document.getElementById('counselReferToDept');
                if (counselReferToDept) counselReferToDept.value = '';
                if (counselModal) counselModal.classList.remove('hidden');
                // Load saved notes for this registration so they see what they entered before
                fetch('get_counselling_notes.php?registration_id=' + encodeURIComponent(id))
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok && data.note_date) {
                            if (counselNoteDate) counselNoteDate.value = data.note_date;
                            if (counselNoteText) counselNoteText.value = data.note_text || '';
                            if (counselReferToDept && data.refer_to_department) counselReferToDept.value = data.refer_to_department;
                        }
                    })
                    .catch(function() {});
            });
        });
        function closeCounselModal() {
            if (counselModal) counselModal.classList.add('hidden');
        }
        if (document.getElementById('counselModalClose')) document.getElementById('counselModalClose').addEventListener('click', closeCounselModal);
        if (document.getElementById('counselModalCancel')) document.getElementById('counselModalCancel').addEventListener('click', closeCounselModal);
        if (document.getElementById('counselModalBackdrop')) document.getElementById('counselModalBackdrop').addEventListener('click', closeCounselModal);

        if (counselForm) {
            counselForm.addEventListener('submit', function(e) {
                e.preventDefault();
                var fd = new FormData(counselForm);
                fetch('save_counselling_notes.php', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            alert('Counselling note saved. It will appear on the front desk dashboard.');
                            closeCounselModal();
                        } else {
                            alert(data.message || 'Could not save.');
                        }
                    })
                    .catch(function() { alert('Request failed.'); });
            });
        }

        var counselMarkCompletedBtn = document.getElementById('counselMarkCompletedBtn');
        if (counselMarkCompletedBtn) {
            counselMarkCompletedBtn.addEventListener('click', function() {
                var regId = counselRegId ? counselRegId.value : '';
                if (!regId) return;
                if (!confirm('Mark this counselling session as Completed? The Front Desk will see the status and can process payment.')) return;
                var fd = new FormData();
                fd.append('registration_id', regId);
                fetch('complete_counselling_session.php', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            alert(data.message || 'Session marked as Completed.');
                            closeCounselModal();
                            window.location.reload();
                        } else {
                            alert(data.message || 'Could not mark as completed.');
                        }
                    })
                    .catch(function() { alert('Request failed.'); });
            });
        }
    });
    </script>
<?php require_once __DIR__ . '/includes/sop_button.php'; ?>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>



