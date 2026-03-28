<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/booking_department_helpers.php';

$session_role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !in_array($session_role, ['Athlete', 'Visitor'], true)) {
    header("Location: login.html");
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$page = $_GET['page'] ?? 'profile';
if (!in_array($page, ['profile', 'appointments', 'scheduler', 'reports'], true)) {
    $page = 'profile';
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$user_row = null;
$profile_data = null;

if ($user_id > 0) {
    $stmt = $conn->prepare("SELECT id, username, role, created_at FROM users WHERE id = ? AND role IN ('Athlete', 'Visitor')");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $user_row = $res->fetch_assoc();
            $login_email = trim($user_row['username'] ?? '');
            if ($login_email !== '') {
                $email_lower = strtolower($login_email);
                $stmt_reg = $conn->prepare("SELECT * FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') ORDER BY reg_date DESC LIMIT 1");
                if ($stmt_reg) {
                    $stmt_reg->bind_param("s", $email_lower);
                    $stmt_reg->execute();
                    $reg_res = $stmt_reg->get_result();
                    if ($reg_res && $reg_res->num_rows > 0) {
                        $profile_data = $reg_res->fetch_assoc();
                    }
                    $stmt_reg->close();
                }
            }
        }
        $stmt->close();
    }
}

// For appointments page: load departments, lists, and bookable department
$departments = [];
$my_booking_dept_name = null;
$athlete_appointments_list = [];
$athlete_appointment_requests = [];
$athlete_reg_queue_slot = null;
$appt_book_dept_id = 0;
$appt_book_dept_name = '';
if ($page === 'appointments') {
    $dept_res = $conn->query("SELECT id, name FROM departments ORDER BY name");
    if ($dept_res && $dept_res->num_rows > 0) {
        while ($d = $dept_res->fetch_assoc()) {
            $departments[] = $d;
        }
    }
    if ($profile_data && !empty($profile_data['id'])) {
        $aid = (int) $profile_data['id'];

        /** After HOD assigns a specialist, registrations.allotted_department_id is cleared — resolve dept from specialist's user.department_id */
        $resolve_dept_from_staff = static function (mysqli $c, int $staffId): array {
            if ($staffId <= 0) {
                return [0, ''];
            }
            $st = $c->prepare("SELECT u.department_id, d.name AS dept_join_name, TRIM(COALESCE(s.department,'')) AS staff_dept_label
                FROM staff s
                INNER JOIN users u ON u.id = s.user_id AND u.role = 'Specialist'
                LEFT JOIN departments d ON d.id = u.department_id
                WHERE s.staff_id = ? LIMIT 1");
            if (!$st) {
                return [0, ''];
            }
            $st->bind_param('i', $staffId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$row) {
                return [0, ''];
            }
            $uid = (int) ($row['department_id'] ?? 0);
            $nm = trim((string) ($row['dept_join_name'] ?? ''));
            if ($uid > 0 && $nm !== '') {
                return [$uid, $nm];
            }
            $label = trim((string) ($row['staff_dept_label'] ?? ''));
            if ($label !== '') {
                $d2 = $c->prepare('SELECT id, name FROM departments WHERE TRIM(name) = ? LIMIT 1');
                if ($d2) {
                    $d2->bind_param('s', $label);
                    $d2->execute();
                    $r2 = $d2->get_result()->fetch_assoc();
                    $d2->close();
                    if ($r2) {
                        return [(int) ($r2['id'] ?? 0), trim((string) ($r2['name'] ?? ''))];
                    }
                }
            }
            return [0, ''];
        };

        $alloc = $conn->query("SELECT r.allotted_department_id, d.name FROM registrations r LEFT JOIN departments d ON d.id = r.allotted_department_id WHERE r.id = $aid AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0) LIMIT 1");
        if ($alloc && $alloc->num_rows > 0) {
            $arow = $alloc->fetch_assoc();
            if (!empty($arow['allotted_department_id']) && !empty($arow['name'])) {
                $my_booking_dept_name = $arow['name'];
            }
        }

        $tblAp = $conn->query("SHOW TABLES LIKE 'appointments'");
        if ($tblAp && $tblAp->num_rows > 0) {
            $stAp = $conn->prepare("SELECT a.id, a.start_time, a.end_time, a.status, a.service_type, d.name AS dept_name, s.full_name AS specialist_name
                FROM appointments a
                LEFT JOIN departments d ON d.id = a.department_id
                LEFT JOIN staff s ON s.staff_id = a.staff_id
                WHERE a.registration_id = ? AND a.status != 'Cancelled'
                ORDER BY a.start_time DESC
                LIMIT 100");
            if ($stAp) {
                $stAp->bind_param('i', $aid);
                $stAp->execute();
                $resAp = $stAp->get_result();
                while ($resAp && ($row = $resAp->fetch_assoc())) {
                    $athlete_appointments_list[] = $row;
                }
                $stAp->close();
            }
        }

        $tblAr = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
        if ($tblAr && $tblAr->num_rows > 0) {
            $stAr = $conn->prepare("SELECT ar.id, ar.requested_date, ar.slot_start_time, ar.slot_end_time, ar.status, ar.created_at, d.name AS dept_name
                FROM appointment_requests ar
                LEFT JOIN departments d ON d.id = ar.department_id
                WHERE ar.registration_id = ?
                ORDER BY ar.created_at DESC
                LIMIT 50");
            if ($stAr) {
                $stAr->bind_param('i', $aid);
                $stAr->execute();
                $resAr = $stAr->get_result();
                while ($resAr && ($row = $resAr->fetch_assoc())) {
                    $athlete_appointment_requests[] = $row;
                }
                $stAr->close();
            }
        }

        $appDate = trim((string) ($profile_data['appointment_date'] ?? ''));
        $appTime = trim((string) ($profile_data['appointment_time'] ?? ''));
        $appStat = trim((string) ($profile_data['appointment_status'] ?? ''));
        if ($appDate !== '' && $appTime !== '' && in_array($appStat, ['Allotted', 'Pending', 'Allocated to Dept'], true)) {
            $specName = '';
            $sid = (int) ($profile_data['allotted_staff_id'] ?? 0);
            if ($sid > 0) {
                $stS = $conn->prepare('SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1');
                if ($stS) {
                    $stS->bind_param('i', $sid);
                    $stS->execute();
                    $rs = $stS->get_result()->fetch_assoc();
                    $stS->close();
                    if ($rs) {
                        $specName = trim((string) ($rs['full_name'] ?? ''));
                    }
                }
            }
            $deptNameQ = '';
            $did = (int) ($profile_data['allotted_department_id'] ?? 0);
            if ($did > 0) {
                $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                if ($dq) {
                    $dq->bind_param('i', $did);
                    $dq->execute();
                    $dr = $dq->get_result()->fetch_assoc();
                    $dq->close();
                    if ($dr) {
                        $deptNameQ = trim((string) ($dr['name'] ?? ''));
                    }
                }
            }
            if ($deptNameQ === '' && $sid > 0) {
                [, $deptNameQ] = $resolve_dept_from_staff($conn, $sid);
            }
            $athlete_reg_queue_slot = [
                'appointment_date' => $appDate,
                'appointment_time' => $appTime,
                'appointment_status' => $appStat,
                'specialist_name' => $specName,
                'dept_name' => $deptNameQ,
            ];
        }

        $refId = (int) ($profile_data['referred_to_department_id'] ?? 0);
        $refName = trim((string) ($profile_data['referred_to_department'] ?? ''));
        if ($refId > 0 && $refName !== '') {
            $appt_book_dept_id = $refId;
            $appt_book_dept_name = $refName;
        } elseif ($refName !== '') {
            $resolvedRefId = booking_resolve_department_id_from_referred_text($conn, $refName);
            if ($resolvedRefId > 0) {
                $appt_book_dept_id = $resolvedRefId;
                $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                if ($dq) {
                    $dq->bind_param('i', $resolvedRefId);
                    $dq->execute();
                    $dr = $dq->get_result()->fetch_assoc();
                    $dq->close();
                    $appt_book_dept_name = $dr && trim((string) ($dr['name'] ?? '')) !== ''
                        ? trim((string) $dr['name'])
                        : $refName;
                } else {
                    $appt_book_dept_name = $refName;
                }
            }
        }
        if ($appt_book_dept_id <= 0) {
            $allocDeptId = (int) ($profile_data['allotted_department_id'] ?? 0);
            if ($allocDeptId > 0) {
                $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                if ($dq) {
                    $dq->bind_param('i', $allocDeptId);
                    $dq->execute();
                    $dr = $dq->get_result()->fetch_assoc();
                    $dq->close();
                    if ($dr && trim((string) ($dr['name'] ?? '')) !== '') {
                        $appt_book_dept_id = $allocDeptId;
                        $appt_book_dept_name = trim((string) $dr['name']);
                    }
                }
            }
        }
        if ($appt_book_dept_id <= 0) {
            $staffForDept = (int) ($profile_data['allotted_staff_id'] ?? 0);
            [$fromStaffDeptId, $fromStaffDeptName] = $resolve_dept_from_staff($conn, $staffForDept);
            if ($fromStaffDeptId > 0 && $fromStaffDeptName !== '') {
                $appt_book_dept_id = $fromStaffDeptId;
                $appt_book_dept_name = $fromStaffDeptName;
            }
        }
    }
}

// Reports page: derive counselling package + session progress
$report_package = null;
$report_total_sessions = 0;
$report_completed_sessions = 0;
$athlete_snc_reports = [];
if ($page === 'reports' && $profile_data && !empty($profile_data['id'])) {
    $regIdForReport = (int) $profile_data['id'];

    // Latest counselling note with form_data -> package
    $tblNotes = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($tblNotes && $tblNotes->num_rows > 0) {
        $hasFormCol = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'")->num_rows > 0;
        if ($hasFormCol) {
            $stmtPkg = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, created_at DESC LIMIT 1");
            if ($stmtPkg) {
                $stmtPkg->bind_param("i", $regIdForReport);
                $stmtPkg->execute();
                $resPkg = $stmtPkg->get_result();
                if ($resPkg && $resPkg->num_rows > 0) {
                    $rowPkg = $resPkg->fetch_assoc();
                    if (!empty($rowPkg['form_data'])) {
                        $fd = is_string($rowPkg['form_data']) ? json_decode($rowPkg['form_data'], true) : $rowPkg['form_data'];
                        if (is_array($fd) && !empty($fd['selected_package'])) {
                            $report_package = (string) $fd['selected_package'];
                        }
                    }
                }
                $stmtPkg->close();
            }
        }
    }

    // Appointment-based sessions: count total vs completed
    $tblAppt = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($tblAppt && $tblAppt->num_rows > 0) {
        $stmtSes = $conn->prepare("SELECT status FROM appointments WHERE registration_id = ? AND status != 'Cancelled'");
        if ($stmtSes) {
            $stmtSes->bind_param("i", $regIdForReport);
            $stmtSes->execute();
            $resSes = $stmtSes->get_result();
            while ($rowS = $resSes->fetch_assoc()) {
                $report_total_sessions++;
                if (isset($rowS['status']) && $rowS['status'] === 'Completed') {
                    $report_completed_sessions++;
                }
            }
            $stmtSes->close();
        }
    }

    $tblSncList = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
    if ($tblSncList && $tblSncList->num_rows > 0) {
        $stSncList = $conn->prepare("SELECT sr.id, sr.created_at, sr.training_type, COALESCE(s.full_name, '') AS specialist_name FROM snc_session_reports sr LEFT JOIN staff s ON s.staff_id = sr.specialist_id WHERE sr.athlete_id = ? ORDER BY sr.created_at DESC LIMIT 100");
        if ($stSncList) {
            $stSncList->bind_param('i', $regIdForReport);
            $stSncList->execute();
            $rsSnc = $stSncList->get_result();
            while ($rsSnc && ($rw = $rsSnc->fetch_assoc())) {
                $athlete_snc_reports[] = $rw;
            }
            $stSncList->close();
        }
    }
}

$conn->close();

$display_name = '';
if ($profile_data) {
    $display_name = trim($profile_data['full_name'] ?? '') ?: trim($user_row['username'] ?? '') ?: 'Athlete';
} else {
    $display_name = trim($user_row['username'] ?? '') ?: 'Athlete';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Athlete Dashboard - SPORTS SCIENCE ENGINE</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        ::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div
        class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0">
    </div>
    <div
        class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0">
    </div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar"
        class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-black tracking-wider text-[#0a192f] flex items-center gap-2">
                SPORTS SCIENCE ENGINE
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-[#005af5] font-bold">Athlete</span>
            </p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="athlete_dashboard.php?page=profile"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'profile' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                My Profile
            </a>
            <a href="athlete_dashboard.php?page=appointments"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'appointments' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                Appointments
            </a>
            <a href="athlete_dashboard.php?page=scheduler"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'scheduler' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Scheduler
            </a>
            <a href="athlete_dashboard.php?page=reports"
                class="flex items-center gap-3 px-4 py-3 rounded-lg font-medium transition-all duration-300 transform hover:translate-x-1 <?php echo $page === 'reports' ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                Reports
            </a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html"
                class="flex items-center justify-center gap-2 w-full px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition-all duration-300 transform hover:-translate-y-0.5 shadow-sm font-medium">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>
                Logout
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16">
                    </path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1 gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-[#0a192f]">
                        <?php echo $page === 'profile' ? 'My Profile' : ($page === 'appointments' ? 'Appointments' : ($page === 'scheduler' ? 'Scheduler' : 'Reports')); ?>
                    </h1>
                    <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($display_name); ?></p>
                </div>
                <a href="athlete_dashboard.php?page=scheduler"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-[#005af5]/20 bg-white text-[#005af5] hover:bg-[#005af5] hover:text-white text-sm font-semibold transition">
                    Scheduler
                </a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($page === 'profile'): ?>
                <div class="max-w-4xl mx-auto">
                    <?php if ($user_row): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden transform hover:scale-[1.01]">
                            <div class="p-8 flex flex-col md:flex-row items-center gap-8 border-b border-white/50">
                                <?php
                                $photo_path = $profile_data ? trim($profile_data['photo_path'] ?? '') : '';
                                $initial = $display_name ? strtoupper(substr($display_name, 0, 1)) : 'A';
                                ?>
                                <div
                                    class="w-32 h-32 rounded-full bg-slate-50 border-4 border-white shadow-lg flex items-center justify-center text-4xl text-slate-500 flex-shrink-0 overflow-hidden relative transition-transform duration-300 hover:scale-105">
                                    <?php if ($photo_path): ?>
                                        <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="Profile"
                                            class="w-full h-full object-cover"
                                            onerror="this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';">
                                        <span
                                            class="absolute inset-0 rounded-full bg-slate-50 flex items-center justify-center text-4xl text-slate-500"
                                            style="display:none;"><?php echo $initial; ?></span>
                                    <?php else: ?>
                                        <span><?php echo $initial; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 text-center md:text-left">
                                    <h2 class="text-2xl font-bold text-[#0a192f]"><?php echo htmlspecialchars($display_name); ?>
                                    </h2>
                                    <p class="text-[#005af5] font-medium mt-1">Athlete</p>
                                    <p class="text-slate-500 text-sm mt-2">Email:
                                        <?php echo htmlspecialchars($user_row['username']); ?>
                                    </p>
                                    <p class="text-slate-500 text-xs mt-1">Account created:
                                        <?php echo date('M j, Y', strtotime($user_row['created_at'])); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="p-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                                <?php if ($profile_data): ?>
                                    <div>
                                        <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-[#005af5]">Personal Details</h3>
                                        <dl class="space-y-3 text-sm">
                                            <?php if (!empty($profile_data['phone'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Phone</span>
                                                    <span
                                                        class="text-white"><?php echo htmlspecialchars($profile_data['phone']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['dob'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Date of Birth</span>
                                                    <span
                                                        class="text-white"><?php echo date('M j, Y', strtotime($profile_data['dob'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['gender'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Gender</span>
                                                    <span
                                                        class="text-white"><?php echo htmlspecialchars($profile_data['gender']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['address'])): ?>
                                                <div class="border-b border-white/50 pb-2">
                                                    <span class="text-slate-500 block mb-1">Address</span>
                                                    <span
                                                        class="text-white"><?php echo nl2br(htmlspecialchars($profile_data['address'])); ?></span>
                                                    <?php if (!empty($profile_data['state']) || !empty($profile_data['postal_code'])): ?>
                                                        <span
                                                            class="text-slate-500 text-xs block mt-1"><?php echo htmlspecialchars(trim(($profile_data['state'] ?? '') . ' ' . ($profile_data['postal_code'] ?? ''))); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </dl>
                                    </div>
                                    <div>
                                        <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-[#005af5]">Visit Information</h3>
                                        <dl class="space-y-3 text-sm">
                                            <?php if (!empty($profile_data['sport_type'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Sport</span>
                                                    <span
                                                        class="text-white"><?php echo htmlspecialchars($profile_data['sport_type']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['visit_purpose'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Visit Purpose</span>
                                                    <span
                                                        class="text-white"><?php echo htmlspecialchars($profile_data['visit_purpose']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['reg_date'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Registered On</span>
                                                    <span
                                                        class="text-white"><?php echo date('M j, Y', strtotime($profile_data['reg_date'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['category'])): ?>
                                                <div class="flex justify-between border-b border-white/50 pb-2">
                                                    <span class="text-slate-500">Category</span>
                                                    <span
                                                        class="text-white"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $profile_data['category']))); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </dl>
                                    </div>
                                <?php else: ?>
                                    <div class="md:col-span-2">
                                        <p class="text-slate-500">Profile details will appear here when your registration
                                            (athlete/special athlete) is linked to this account email.</p>
                                        <p class="text-slate-500 text-sm mt-2">Login ID: <strong
                                                class="text-white"><?php echo htmlspecialchars($user_row['username']); ?></strong>
                                        </p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div
                            class="mt-6 bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden transform hover:scale-[1.01]">
                            <div class="p-8">
                                <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-[#005af5]">Change / Reset password</h3>
                                <p class="text-slate-500 text-sm mb-4">You can change your login password here at any time.
                                    After resetting, use your new password on the next login.</p>
                                <form id="changePasswordForm" class="space-y-4 max-w-md">
                                    <div>
                                        <label for="currentPassword"
                                            class="block text-slate-500 text-sm font-semibold mb-1">Current password</label>
                                        <input type="password" id="currentPassword" name="current_password" required
                                            class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg focus:ring-2 focus:ring-[#005af5]"
                                            placeholder="Current password">
                                    </div>
                                    <div>
                                        <label for="newPassword" class="block text-slate-500 text-sm font-semibold mb-1">New
                                            password</label>
                                        <input type="password" id="newPassword" name="new_password" required minlength="6"
                                            class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg focus:ring-2 focus:ring-[#005af5]"
                                            placeholder="At least 6 characters">
                                    </div>
                                    <div>
                                        <label for="confirmPassword"
                                            class="block text-slate-500 text-sm font-semibold mb-1">Confirm new password</label>
                                        <input type="password" id="confirmPassword" name="confirm_password" required
                                            minlength="6"
                                            class="w-full bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg focus:ring-2 focus:ring-[#005af5]"
                                            placeholder="Confirm new password">
                                    </div>
                                    <button type="submit"
                                        class="px-6 py-2.5 bg-[#005af5] hover:bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:shadow-lg transition-all duration-300 transform hover:-translate-y-0.5">Change
                                        password</button>
                                    <span id="changePasswordMessage" class="ml-3 text-sm"></span>
                                </form>
                            </div>
                        </div>
                        <script>
                            (function () {
                                var form = document.getElementById('changePasswordForm');
                                if (!form) return;
                                form.addEventListener('submit', function (e) {
                                    e.preventDefault();
                                    var msgEl = document.getElementById('changePasswordMessage');
                                    var fd = new FormData(form);
                                    msgEl.textContent = 'Updating...';
                                    msgEl.className = 'ml-3 text-sm text-slate-500';
                                    fetch('api_athlete_change_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                        .then(function (r) { return r.json(); })
                                        .then(function (d) {
                                            msgEl.textContent = d.message || '';
                                            msgEl.className = 'ml-3 text-sm ' + (d.ok ? 'text-green-400' : 'text-red-400');
                                            if (d.ok) { form.reset(); }
                                        })
                                        .catch(function () { msgEl.textContent = 'Request failed.'; msgEl.className = 'ml-3 text-sm text-red-400'; });
                                });
                            })();
                        </script>
                    <?php else: ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-10 text-center text-slate-500 shadow-lg mt-4">
                            <p>Unable to load profile. Please try again later.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($page === 'appointments'): ?>
                <?php
                $reg_id = $profile_data ? (int) ($profile_data['id'] ?? 0) : 0;
                $has_confirmed_appts = $reg_id > 0 && (
                    count($athlete_appointments_list) > 0
                    || $athlete_reg_queue_slot !== null
                );
                $can_book_appt = $reg_id > 0 && $appt_book_dept_id > 0 && $appt_book_dept_name !== '';
                ?>
<<<<<<< Updated upstream
                <div class="max-w-4xl mx-auto space-y-6">
                    <?php if ($reg_id > 0): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Your appointments</h2>
                                    <p class="text-slate-500 text-sm mt-1">Confirmed sessions from your calendar and queue.</p>
                                </div>
                            </div>
                            <div class="p-6 overflow-x-auto">
                                <?php if (!$has_confirmed_appts): ?>
                                    <p class="text-slate-500 text-sm text-center py-6">No confirmed appointments yet. When a specialist confirms a slot, it will appear here.</p>
                                <?php else: ?>
                                    <table class="min-w-full text-left text-sm">
                                        <thead>
                                            <tr class="text-slate-500 border-b border-slate-200">
                                                <th class="pb-3 pr-4 font-semibold">Date &amp; time</th>
                                                <th class="pb-3 pr-4 font-semibold">Department</th>
                                                <th class="pb-3 pr-4 font-semibold">Specialist</th>
                                                <th class="pb-3 pr-4 font-semibold">Type</th>
                                                <th class="pb-3 font-semibold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-[#0a192f]">
                                            <?php foreach ($athlete_appointments_list as $arow): ?>
                                                <?php
                                                $stRaw = (string) ($arow['start_time'] ?? '');
                                                $enRaw = (string) ($arow['end_time'] ?? '');
                                                $dtLabel = $stRaw !== '' ? date('d M Y, H:i', strtotime($stRaw)) : '—';
                                                if ($stRaw !== '' && $enRaw !== '') {
                                                    $dtLabel .= ' – ' . date('H:i', strtotime($enRaw));
                                                }
                                                ?>
                                                <tr class="border-b border-slate-100">
                                                    <td class="py-3 pr-4 whitespace-nowrap"><?php echo htmlspecialchars($dtLabel); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($arow['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($arow['specialist_name'] ?? '—')); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($arow['service_type'] ?? '') !== '' ? (string) $arow['service_type'] : 'Session'); ?></td>
                                                    <td class="py-3"><span class="inline-flex px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-xs font-medium"><?php echo htmlspecialchars((string) ($arow['status'] ?? '')); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if ($athlete_reg_queue_slot !== null): ?>
                                                <?php
                                                $q = $athlete_reg_queue_slot;
                                                $qd = (string) ($q['appointment_date'] ?? '');
                                                $qt = (string) ($q['appointment_time'] ?? '');
                                                $qLabel = $qd;
                                                if ($qt !== '') {
                                                    $qLabel .= (strlen($qd) ? ' ' : '') . substr($qt, 0, 5);
                                                }
                                                ?>
                                                <tr class="border-b border-slate-100 bg-emerald-50/40">
                                                    <td class="py-3 pr-4 whitespace-nowrap"><?php echo htmlspecialchars($qLabel); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($q['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($q['specialist_name'] ?? '') !== '' ? (string) $q['specialist_name'] : 'To be assigned'); ?></td>
                                                    <td class="py-3 pr-4">Allotted slot</td>
                                                    <td class="py-3"><span class="inline-flex px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-xs font-medium"><?php echo htmlspecialchars((string) ($q['appointment_status'] ?? '')); ?></span></td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Booking requests</h2>
                                <p class="text-slate-500 text-sm mt-1">Requests waiting for the department to assign a specialist.</p>
                            </div>
                            <div class="p-6 overflow-x-auto">
                                <?php if (count($athlete_appointment_requests) === 0): ?>
                                    <p class="text-slate-500 text-sm text-center py-6">No booking requests yet. Use “Book an appointment” below to request a time.</p>
                                <?php else: ?>
                                    <table class="min-w-full text-left text-sm">
                                        <thead>
                                            <tr class="text-slate-500 border-b border-slate-200">
                                                <th class="pb-3 pr-4 font-semibold">Requested date</th>
                                                <th class="pb-3 pr-4 font-semibold">Time</th>
                                                <th class="pb-3 pr-4 font-semibold">Department</th>
                                                <th class="pb-3 font-semibold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="text-[#0a192f]">
                                            <?php foreach ($athlete_appointment_requests as $req): ?>
                                                <tr class="border-b border-slate-100">
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($req['requested_date'] ?? '')); ?></td>
                                                    <td class="py-3 pr-4 whitespace-nowrap">
                                                        <?php
                                                        $ss = substr((string) ($req['slot_start_time'] ?? ''), 0, 5);
                                                        $se = substr((string) ($req['slot_end_time'] ?? ''), 0, 5);
                                                        echo htmlspecialchars($ss . ($se !== '' && $se !== $ss ? ' – ' . $se : ''));
                                                        ?>
                                                    </td>
                                                    <td class="py-3 pr-4"><?php echo htmlspecialchars((string) ($req['dept_name'] ?? '—')); ?></td>
                                                    <td class="py-3"><span class="inline-flex px-2 py-0.5 rounded-md bg-amber-50 text-amber-900 text-xs font-medium"><?php echo htmlspecialchars((string) ($req['status'] ?? '')); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($can_book_appt): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
=======
                <div class="max-w-2xl mx-auto">
                    <?php if ($reg_id > 0 && $referred_dept_id > 0 && $referred_dept_name !== ''): ?>
                        <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden transform hover:scale-[1.01]">
>>>>>>> Stashed changes
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">Book an appointment</h2>
                                <p class="text-slate-500 text-sm mt-1">Choose a date and time. Your request is sent to the department head for assignment.</p>
                            </div>
                            <div class="p-6 space-y-6">
                                <div>
                                    <label class="block text-slate-500 text-sm font-semibold mb-1">Department</label>
                                    <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($appt_book_dept_name); ?>
                                    </p>
                                </div>
                                <form id="appointmentRequestForm">
                                    <input type="hidden" name="registration_id" value="<?php echo $reg_id; ?>">
                                    <input type="hidden" name="department_id" value="<?php echo (int) $appt_book_dept_id; ?>">
                                    <div class="space-y-4">
                                        <div>
                                            <label for="apptDate" class="block text-slate-500 text-sm font-semibold mb-1">Select
                                                date</label>
                                            <input type="date" id="apptDate" name="requested_date"
                                                min="<?php echo date('Y-m-d'); ?>"
                                                class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm"
                                                required>
                                        </div>
                                        <div id="slotSection" class="hidden">
                                            <label for="apptSlot" class="block text-slate-500 text-sm font-semibold mb-1">Select
                                                time slot</label>
                                            <select id="apptSlot" name="slot"
                                                class="w-full bg-slate-50 border border-slate-200 text-[#0a192f] px-4 py-2.5 rounded-lg focus:ring-2 focus:ring-[#005af5] focus:border-transparent transition-all duration-200 shadow-sm">
                                                <option value="">- Choose time -</option>
                                            </select>
                                            <p id="slotHint" class="text-slate-500 text-xs mt-1"></p>
                                        </div>
                                        <div class="pt-2">
                                            <button type="submit" id="apptSubmitBtn"
                                                class="w-full bg-[#005af5] hover:bg-blue-600 text-white font-semibold py-3 px-4 rounded-lg shadow-md hover:shadow-lg disabled:opacity-50 disabled:hover:shadow-none disabled:hover:-translate-y-0 transform hover:-translate-y-0.5 transition-all duration-300"
                                                disabled>Submit request</button>
                                        </div>
                                    </div>
                                </form>
                                <p id="apptMessage" class="text-sm hidden"></p>
                            </div>
                        </div>
<<<<<<< Updated upstream
=======
                        <div class="mt-6 bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-6 shadow-lg hover:shadow-xl transition-all duration-300 transform hover:scale-[1.01]">
                            <h3 class="font-bold text-[#0a192f] mb-2">Your appointment requests</h3>
                            <p class="text-slate-500 text-sm">After you submit a request, the department HOD will assign a
                                specialist. You can view your allotted appointment in your profile once it is confirmed.</p>
                        </div>
>>>>>>> Stashed changes
                        <script>
                            (function () {
                                var form = document.getElementById('appointmentRequestForm');
                                var dateInput = document.getElementById('apptDate');
                                var slotSelect = document.getElementById('apptSlot');
                                var slotSection = document.getElementById('slotSection');
                                var slotHint = document.getElementById('slotHint');
                                var submitBtn = document.getElementById('apptSubmitBtn');
                                var msgEl = document.getElementById('apptMessage');
                                var deptId = form.querySelector('input[name="department_id"]').value;
                                var regId = form.querySelector('input[name="registration_id"]').value;

                                function showMsg(text, isError) {
                                    msgEl.textContent = text;
                                    msgEl.className = 'text-sm ' + (isError ? 'text-red-400' : 'text-green-400');
                                    msgEl.classList.remove('hidden');
                                }

                                dateInput.addEventListener('change', function () {
                                    var d = this.value;
                                    if (!d) { slotSection.classList.add('hidden'); slotSelect.innerHTML = '<option value="">- Choose time -</option>'; submitBtn.disabled = true; return; }
                                    slotSelect.innerHTML = '<option value="">Loading...</option>';
                                    slotSection.classList.remove('hidden');
                                    fetch('get_appointment_slots.php?date=' + encodeURIComponent(d) + '&department_id=' + encodeURIComponent(deptId))
                                        .then(function (r) { return r.json(); })
                                        .then(function (data) {
                                            slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                            if (data.ok && data.slots && data.slots.length) {
                                                data.slots.forEach(function (s) {
                                                    var opt = document.createElement('option');
                                                    opt.value = s.start + '|' + s.end;
                                                    opt.textContent = s.label;
                                                    slotSelect.appendChild(opt);
                                                });
                                                if (data.department && data.department.toLowerCase().indexOf('strength') !== -1) slotHint.textContent = '1-hour slots with 5-minute break (Strength & Conditioning).';
                                                else slotHint.textContent = '30-minute slots with 5-minute break.';
                                            } else {
                                                slotSelect.innerHTML = '<option value="">No slots available</option>';
                                            }
                                            submitBtn.disabled = slotSelect.value === '';
                                        })
                                        .catch(function () { slotSelect.innerHTML = '<option value="">Error loading slots</option>'; submitBtn.disabled = true; });
                                });

                                slotSelect.addEventListener('change', function () { submitBtn.disabled = !this.value; });

                                form.addEventListener('submit', function (e) {
                                    e.preventDefault();
                                    var slotVal = slotSelect.value;
                                    if (!slotVal) return;
                                    var parts = slotVal.split('|');
                                    var fd = new FormData();
                                    fd.append('registration_id', regId);
                                    fd.append('department_id', deptId);
                                    fd.append('requested_date', dateInput.value);
                                    fd.append('slot_start', parts[0]);
                                    fd.append('slot_end', parts[1] || parts[0]);
                                    submitBtn.disabled = true;
                                    fetch('submit_appointment_request.php', { method: 'POST', body: fd })
                                        .then(function (r) { return r.json(); })
                                        .then(function (data) {
                                            if (data.ok) {
                                                showMsg(data.message, false);
                                                form.reset();
                                                slotSection.classList.add('hidden');
                                                slotSelect.innerHTML = '<option value="">- Choose time -</option>';
                                                setTimeout(function () { window.location.reload(); }, 900);
                                            } else {
                                                showMsg(data.message || 'Request failed.', true);
                                            }
                                            submitBtn.disabled = false;
                                        })
                                        .catch(function () { showMsg('Request failed.', true); submitBtn.disabled = false; });
                                });
                            })();
                        </script>
                    <?php endif; ?>

                    <?php if ($reg_id > 0 && !$can_book_appt): ?>
                        <div class="bg-amber-50/90 border border-amber-200 rounded-2xl p-5 text-sm text-amber-950">
                            <p class="font-semibold text-amber-900 mb-1">Booking not available yet</p>
                            <p class="text-amber-900/90">To request a new time slot, you need a counselling <strong>department referral</strong>, <strong>front-desk allocation</strong> to a department, or an <strong>assigned specialist</strong> with a department on their account. Confirmed sessions and requests above still apply.</p>
                        </div>
                    <?php endif; ?>

                    <?php if ($reg_id <= 0): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-12 text-center shadow-lg mt-4">
                            <div
                                class="w-20 h-20 rounded-full bg-[#005af5]/10 flex items-center justify-center text-4xl mx-auto mb-4">
                                <span class="text-lg font-bold text-[#005af5]">A</span></div>
                            <h2 class="text-xl font-bold text-[#0a192f] mb-2">Appointments</h2>
                            <p class="text-slate-500">We could not link this login to an athlete registration. Complete onboarding or contact support. Once your profile is linked, your appointments and booking options will appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($page === 'scheduler'): ?>
                <?php $reg_id = $profile_data ? (int) ($profile_data['id'] ?? 0) : 0; ?>
                <div class="max-w-6xl mx-auto">
                    <?php if ($reg_id <= 0): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-12 text-center shadow-lg mt-4">
                            <div
                                class="w-20 h-20 rounded-full bg-[#005af5]/10 flex items-center justify-center text-4xl mx-auto mb-4">
                                <span class="text-lg font-bold text-[#005af5]">S</span></div>
                            <h2 class="text-xl font-bold text-[#0a192f] mb-2">Scheduler</h2>
                            <p class="text-slate-500">Your scheduler will appear once your registration is linked to this login.
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden flex flex-col h-full transform hover:scale-[1.01]">
                            <div class="p-6 border-b border-white/50">
                                <h2 class="text-xl font-bold text-[#0a192f]">My Scheduler</h2>
                                <p class="text-slate-500 text-sm mt-1">View your counselling sessions and specialist
                                    appointments. This view is read-only.</p>
                                <div class="mt-4 flex flex-wrap gap-3 text-xs text-slate-600">
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-blue-600"></span> Appointment</span>
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-emerald-600"></span> Allotted session</span>
                                    <span class="inline-flex items-center gap-2"><span
                                            class="w-3 h-3 rounded-full bg-amber-500"></span> Counselling</span>
                                </div>
                            </div>
                            <div class="p-6">
                                <div id="athleteSchedulerCalendar"
                                    class="bg-white rounded-xl border border-slate-100 shadow-inner min-h-[680px] p-2 md:p-4"></div>
                                <p id="athleteSchedulerError" class="hidden mt-3 text-sm text-red-500"></p>
                            </div>
                        </div>
                        <script>
                            (function () {
                                var calendarEl = document.getElementById('athleteSchedulerCalendar');
                                var errorEl = document.getElementById('athleteSchedulerError');
                                if (!calendarEl || typeof FullCalendar === 'undefined') return;
                                var calendar = new FullCalendar.Calendar(calendarEl, {
                                    initialView: 'timeGridWeek',
                                    height: 'auto',
                                    nowIndicator: true,
                                    slotMinTime: '06:00:00',
                                    slotMaxTime: '22:00:00',
                                    expandRows: true,
                                    headerToolbar: { left: 'prev,next today', center: 'title', right: 'timeGridWeek,timeGridDay,dayGridMonth' },
                                    buttonText: { today: 'today', week: 'week', day: 'day', month: 'month' },
                                    events: function (fetchInfo, success, failure) {
                                        fetch('fetch_athlete_scheduler_events.php?start=' + encodeURIComponent(fetchInfo.startStr) + '&end=' + encodeURIComponent(fetchInfo.endStr), { credentials: 'same-origin' })
                                            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                                            .then(function (data) {
                                                if (errorEl) errorEl.classList.add('hidden');
                                                success(Array.isArray(data) ? data : []);
                                            })
                                            .catch(function () {
                                                if (errorEl) {
                                                    errorEl.textContent = 'Could not load scheduler events right now.';
                                                    errorEl.classList.remove('hidden');
                                                }
                                                failure();
                                            });
                                    },
                                    eventClick: function (info) {
                                        var ep = info.event.extendedProps || {};
                                        var details = [];
                                        if (ep.type) details.push('Type: ' + ep.type);
                                        if (ep.departmentName) details.push('Department: ' + ep.departmentName);
                                        if (ep.specialistName) details.push('Specialist: ' + ep.specialistName);
                                        if (ep.counsellorName) details.push('Counsellor: ' + ep.counsellorName);
                                        if (ep.status) details.push('Status: ' + ep.status);
                                        alert((info.event.title || 'Session') + (details.length ? '\n\n' + details.join('\n') : ''));
                                    }
                                });
                                calendar.render();
                            })();
                        </script>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="max-w-3xl mx-auto">
                    <?php if (!$profile_data || empty($profile_data['id'])): ?>
                        <div
                            class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-12 text-center shadow-lg mt-4">
                            <div
                                class="w-20 h-20 rounded-full bg-[#005af5]/10 flex items-center justify-center text-4xl mx-auto mb-4">
                                <span class="text-lg font-bold text-[#005af5]">R</span></div>
                            <h2 class="text-xl font-bold text-[#0a192f] mb-2">Reports</h2>
                            <p class="text-slate-500">Your reports will appear here once your registration is linked to this
                                login.</p>
                        </div>
                    <?php else: ?>
<<<<<<< Updated upstream
                        <div class="space-y-6">
                        <?php if (count($athlete_snc_reports) > 0): ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                            <div class="p-6 border-b border-white/50 flex items-center justify-between gap-4">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Strength &amp; conditioning reports</h2>
                                    <p class="text-slate-500 text-sm mt-1">Session reports from your SnC specialist. Open a row to view the full assessment (read-only).</p>
                                </div>
                                <div class="w-14 h-14 rounded-full bg-sky-500/15 flex items-center justify-center text-lg font-bold text-sky-600 shrink-0">SnC</div>
                            </div>
                            <ul class="divide-y divide-slate-100">
                                <?php foreach ($athlete_snc_reports as $sncr): ?>
                                    <?php
                                    $sid = (int) ($sncr['id'] ?? 0);
                                    $stype = trim((string) ($sncr['training_type'] ?? ''));
                                    $sdt = htmlspecialchars((string) ($sncr['created_at'] ?? ''));
                                    $specn = trim((string) ($sncr['specialist_name'] ?? ''));
                                    $typeDisp = $stype !== '' ? str_replace('_', ' ', $stype) : 'Session';
                                    ?>
                                    <li>
                                        <a href="snc_report_view.php?report_id=<?php echo $sid; ?>&amp;source=athlete_reports" class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-slate-50/80 transition">
                                            <div>
                                                <p class="font-semibold text-[#0a192f]"><?php echo htmlspecialchars($typeDisp); ?></p>
                                                <p class="text-xs text-slate-500 mt-0.5"><?php echo $sdt; ?><?php if ($specn !== ''): ?> · <?php echo htmlspecialchars($specn); ?><?php endif; ?></p>
                                            </div>
                                            <span class="text-sm font-semibold text-[#005af5]">View →</span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php else: ?>
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                            <p class="text-sm text-slate-600"><span class="font-semibold text-[#0a192f]">Strength &amp; conditioning:</span> No session reports on file yet. When your SnC specialist saves a report after a session, it will appear here.</p>
                        </div>
                        <?php endif; ?>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8 space-y-6">
=======
                        <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-2xl p-8 space-y-6 shadow-lg hover:shadow-xl transition-all duration-300 transform hover:scale-[1.01]">
>>>>>>> Stashed changes
                            <div class="flex items-center justify-between gap-4 border-b border-white/50 pb-4">
                                <div>
                                    <h2 class="text-xl font-bold text-[#0a192f]">Package & sessions</h2>
                                    <p class="text-slate-500 text-sm">This summary is based on your counselling package and
                                        completed appointments.</p>
                                </div>
                                <div class="w-14 h-14 rounded-full bg-[#005af5]/10 flex items-center justify-center text-sm font-bold text-[#005af5]">
                                    R
                                </div>
                            </div>

                            <div class="space-y-4">
                                <div class="p-4 rounded-xl border border-[#005af5]/40 bg-amber-900/20">
                                    <div class="text-amber-300 text-xs font-semibold tracking-wider uppercase mb-1">Recommended
                                        package</div>
                                    <?php if ($report_package): ?>
                                        <?php $pkgDisplay = str_replace('_', ' ', $report_package); ?>
                                        <div class="text-white font-semibold text-lg"><?php echo htmlspecialchars($pkgDisplay); ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-slate-500 text-sm">Your counselling package will appear here after your
                                            counsellor submits the form.</div>
                                    <?php endif; ?>
                                </div>

                                <div class="p-4 rounded-xl border border-white/50 bg-slate-50/40 backdrop-blur-sm shadow-inner">
                                    <?php if ($report_total_sessions > 0): ?>
                                        <div class="flex items-center justify-between mb-3 text-sm">
                                            <span class="text-slate-600">Session progress</span>
                                            <span class="text-[#005af5] font-semibold">
                                                <?php echo $report_completed_sessions; ?> / <?php echo $report_total_sessions; ?>
                                                completed
                                            </span>
                                        </div>
                                        <?php
                                        $pct = $report_total_sessions > 0 ? min(100, max(0, (int) round(($report_completed_sessions / $report_total_sessions) * 100))) : 0;
                                        ?>
                                        <div
                                            class="w-full h-2 rounded-full bg-slate-100 shadow-inner mb-4 overflow-hidden border border-slate-200">
                                            <div class="h-full bg-[#005af5] rounded-full transition-all duration-1000" style="width: <?php echo $pct; ?>%;"></div>
                                        </div>
                                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-sm">
                                            <?php for ($i = 1; $i <= $report_total_sessions; $i++): ?>
                                                <?php $done = $i <= $report_completed_sessions; ?>
                                                <label
                                                    class="flex items-center gap-2 text-xs cursor-default select-none <?php echo $done ? 'text-green-400' : 'text-slate-500'; ?>">
                                                    <input type="checkbox"
                                                        class="h-4 w-4 rounded border-slate-300 bg-slate-100 focus:ring-[#005af5] text-[#005af5] transition-all disabled:opacity-50"
                                                        <?php echo $done ? 'checked' : ''; ?> disabled>
                                                    <span>Session <?php echo $i; ?></span>
                                                </label>
                                            <?php endfor; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-slate-500 text-sm">Once your appointments are booked, you will see the total
                                            number of sessions here along with how many you have completed.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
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