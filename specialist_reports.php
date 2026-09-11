<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_hod = false;
$hod_department_id = 0;
$show_centre_head_sidebar = !empty($_SESSION['centre_head_permission']);

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}
dept_session_backfill_existing_departments($conn);

$staff_id = null;
$is_physio_specialist = false;
$is_snc_specialist = false;
$is_biomech_specialist = false;
$is_psych_specialist = false;
$is_nutrition_specialist = false;
$viewer_report_department_id = 0;
$viewer_report_department_name = '';

// Multi-department specialists: department-wise segregation (Reports dashboard)
$available_dept_kinds = [];
$dept_kind_param = strtolower(trim((string)($_GET['dept_kind'] ?? 'all')));
$active_dept_kind = $dept_kind_param;

if ($user_id > 0) {
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role IN ('Specialist','Centre Head') LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && ($row = $r->fetch_assoc()) && isset($row['staff_id']) && $row['staff_id'] !== null && $row['staff_id'] !== '') {
                $staff_id = (int)$row['staff_id'];
            }
            $stmt->close();
        }
    }
    if ($staff_id === null) {
        $stmt = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && ($row = $r->fetch_assoc())) {
                $staff_id = (int)$row['staff_id'];
            }
            $stmt->close();
        }
    }

    if ($staff_id !== null && $staff_id > 0) {
        $mapped_departments = dept_session_get_staff_mapped_departments($conn, $staff_id);
        foreach ($mapped_departments as $mapped_department) {
            $dn_raw = trim((string)($mapped_department['name'] ?? ''));
            if ($dn_raw !== '') {
                if (dept_session_kind_matches_name('biomech', $dn_raw)) $available_dept_kinds['biomech'] = 'Biomechanics';
                if (dept_session_kind_matches_name('physio', $dn_raw)) $available_dept_kinds['physio'] = 'Physiotherapy';
                if (dept_session_kind_matches_name('snc', $dn_raw)) $available_dept_kinds['snc'] = 'S&C';
                if (dept_session_kind_matches_name('psych', $dn_raw)) $available_dept_kinds['psych'] = 'Psychology';
                if (dept_session_kind_matches_name('nutrition', $dn_raw)) $available_dept_kinds['nutrition'] = 'Nutrition';
            }
            $dept_name = strtolower(trim((string) ($mapped_department['name'] ?? '')));
            if ($viewer_report_department_id <= 0 && $dept_name !== '') {
                $viewer_report_department_id = (int) ($mapped_department['id'] ?? 0);
                $viewer_report_department_name = (string) ($mapped_department['name'] ?? '');
            }
            $is_physio_specialist = $is_physio_specialist || (strpos($dept_name, 'physio') !== false);
            $is_snc_specialist = $is_snc_specialist || (
                strpos($dept_name, 'strength') !== false
                || strpos($dept_name, 'conditioning') !== false
                || strpos($dept_name, 's&c') !== false
                || strpos($dept_name, 'snc') !== false
                || $dept_name === 's and c'
            );
            $is_biomech_specialist = $is_biomech_specialist || (strpos($dept_name, 'biomech') !== false);
            $is_psych_specialist = $is_psych_specialist || (strpos($dept_name, 'psych') !== false);
            $is_nutrition_specialist = $is_nutrition_specialist || (strpos($dept_name, 'nutrition') !== false || strpos($dept_name, 'nutri') !== false);
            if (
                $viewer_report_department_id <= 0
                || (!empty($mapped_department['is_primary']) && $dept_name !== '')
                || ($is_psych_specialist && strpos($dept_name, 'psych') !== false)
                || ($is_biomech_specialist && strpos($dept_name, 'biomech') !== false)
                || ($is_physio_specialist && strpos($dept_name, 'physio') !== false)
                || ($is_nutrition_specialist && (strpos($dept_name, 'nutrition') !== false || strpos($dept_name, 'nutri') !== false))
                || ($is_snc_specialist && (
                    strpos($dept_name, 'strength') !== false
                    || strpos($dept_name, 'conditioning') !== false
                    || strpos($dept_name, 'snc') !== false
                    || $dept_name === 's and c'
                ))
            ) {
                $viewer_report_department_id = (int) ($mapped_department['id'] ?? 0);
                $viewer_report_department_name = (string) ($mapped_department['name'] ?? '');
            }
        }

        // Fallback: Check department string in staff table if still not identified as a certain kind
        $st_dept = $conn->prepare("SELECT department FROM staff WHERE staff_id = ? LIMIT 1");
        if ($st_dept) {
            $st_dept->bind_param("i", $staff_id);
            $st_dept->execute();
            $res_dept = $st_dept->get_result();
            if ($res_dept && ($row_dept = $res_dept->fetch_assoc())) {
                $raw_dept_name = trim((string) ($row_dept['department'] ?? ''));
                $dept_name = strtolower($raw_dept_name);
                if (!$is_physio_specialist && strpos($dept_name, 'physio') !== false) $is_physio_specialist = true;
                if (!$is_snc_specialist && (strpos($dept_name, 'strength') !== false || strpos($dept_name, 'conditioning') !== false || strpos($dept_name, 's&c') !== false || strpos($dept_name, 'snc') !== false || $dept_name === 's and c')) $is_snc_specialist = true;
                if (!$is_biomech_specialist && strpos($dept_name, 'biomech') !== false) $is_biomech_specialist = true;
                if (!$is_psych_specialist && strpos($dept_name, 'psych') !== false) $is_psych_specialist = true;
                if (!$is_nutrition_specialist && (strpos($dept_name, 'nutrition') !== false || strpos($dept_name, 'nutri') !== false)) $is_nutrition_specialist = true;

                if ($viewer_report_department_id <= 0 && $raw_dept_name !== '') {
                    $sd_res = $conn->query("SELECT id, name FROM departments");
                    while ($sd_res && ($sd_row = $sd_res->fetch_assoc())) {
                        if (strtolower(trim($sd_row['name'])) === $dept_name) {
                            $viewer_report_department_id = (int)$sd_row['id'];
                            $viewer_report_department_name = $sd_row['name'];
                            break;
                        }
                    }
                }
            }
            $st_dept->close();
        }
    }
}

// Stable order + validate selection
$available_dept_kinds = array_filter([
    'biomech' => $available_dept_kinds['biomech'] ?? null,
    'physio' => $available_dept_kinds['physio'] ?? null,
    'snc' => $available_dept_kinds['snc'] ?? null,
    'psych' => $available_dept_kinds['psych'] ?? null,
    'nutrition' => $available_dept_kinds['nutrition'] ?? null,
]);
if ($active_dept_kind !== 'all' && !array_key_exists($active_dept_kind, $available_dept_kinds)) {
    $active_dept_kind = 'all';
}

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
            if ($r && ($row = $r->fetch_assoc())) {
                if (!empty(trim((string)($row['full_name'] ?? '')))) {
                    $current_user_name = trim((string)$row['full_name']);
                }
                if (!empty(trim((string)($row['photo_path'] ?? '')))) {
                    $current_user_photo = trim((string)$row['photo_path']);
                }
            }
            $st->close();
        }
    }
}
if ($current_user_name === '') {
    $current_user_name = 'Specialist';
}

$specialist_list = [];
if ($staff_id !== null && $staff_id > 0) {
    $viewer_staff_id = (int) $staff_id;
    $res = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    $has_session_allocations = ($res && $res->num_rows > 0);

    // Show anyone who was allocated to this specialist at least once (historical),
    // plus anyone currently allotted/extended in registrations.
    $specialist_where = "
        LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
        AND (
            (COALESCE(r.appointment_status,'') IN ('Allotted','Extended') AND r.allotted_staff_id = {$viewer_staff_id})
            " . ($has_session_allocations ? "
            OR EXISTS (
                SELECT 1
                FROM session_allocations sa_any
                WHERE sa_any.registration_id = r.id
                  AND sa_any.staff_id = {$viewer_staff_id}
                  AND COALESCE(sa_any.session_type, 'regular') = 'regular'
            )
            " : "") . "
        )
    ";

    $sql = "
        SELECT
            r.*,
            s.full_name AS specialist_name,
            s.department,
            d_reg.name AS booked_department_name
            " . ($has_session_allocations ? ",
            sa_last.department_id AS session_department_id,
            sa_last.scheduled_date AS session_date,
            sa_last.scheduled_time AS session_time
            " : ",
            NULL AS session_department_id,
            r.appointment_date AS session_date,
            r.appointment_time AS session_time
            ") . "
        FROM registrations r
        LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id
        LEFT JOIN departments d_reg ON d_reg.id = r.allotted_department_id
        " . ($has_session_allocations ? "
        LEFT JOIN session_allocations sa_last
            ON sa_last.id = (
                SELECT sa2.id
                FROM session_allocations sa2
                WHERE sa2.registration_id = r.id
                  AND sa2.staff_id = {$viewer_staff_id}
                  AND COALESCE(sa2.session_type, 'regular') = 'regular'
                ORDER BY sa2.scheduled_date DESC, sa2.scheduled_time DESC, sa2.updated_at DESC, sa2.id DESC
                LIMIT 1
            )
        " : "") . "
        WHERE {$specialist_where}
        ORDER BY
            COALESCE(sa_last.scheduled_date, r.appointment_date, r.reg_date) DESC,
            COALESCE(sa_last.scheduled_time, r.appointment_time) DESC,
            r.reg_date DESC
    ";

    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $specialist_list[] = $row;
        }
    }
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
    <title>Specialist Reports - SPORTS SCIENCE ENGINE</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media (max-width: 767px) {
            .test-edit table, 
            .test-edit tbody {
                display: block !important;
                width: 100% !important;
            }
            .test-edit thead {
                display: none !important;
            }
            .test-edit tbody tr {
                display: flex !important;
                flex-direction: column !important;
                background: #ffffff !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 0.875rem !important;
                padding: 1rem !important;
                margin: 0.75rem 0.5rem !important;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
                gap: 0.5rem !important;
            }
            .test-edit tbody tr td {
                display: block !important;
                padding: 0 !important;
                border: none !important;
            }
            .test-edit tbody tr td:nth-child(1) {
                font-size: 1rem !important;
                font-weight: 800 !important;
                color: #0a192f !important;
            }
            .test-edit tbody tr td:nth-child(2) {
                font-size: 0.8125rem !important;
                color: #475569 !important;
            }
            .test-edit tbody tr td:nth-child(2)::before {
                content: "Purpose: ";
                font-weight: 700;
                color: #94a3b8;
            }
            .test-edit tbody tr td:nth-child(3) {
                font-size: 0.8125rem !important;
                color: #475569 !important;
            }
            .test-edit tbody tr td:nth-child(3)::before {
                content: "Session: ";
                font-weight: 700;
                color: #94a3b8;
            }
            .test-edit tbody tr td:nth-child(4) {
                margin-top: 0.375rem !important;
                text-align: left !important;
            }
            .test-edit tbody tr td:nth-child(4) a {
                display: block !important;
                width: 100% !important;
                text-align: center !important;
                padding: 0.625rem 1rem !important;
                font-size: 0.8125rem !important;
                font-weight: 700 !important;
                border-radius: 0.625rem !important;
            }
            .dept-kind-scroll {
                overflow-x: auto !important;
                white-space: nowrap !important;
                -webkit-overflow-scrolling: touch !important;
                padding-bottom: 4px !important;
            }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php
    $nav_active = 'reports';
    $has_internship_coordinator_permission = false;
    $can_mentor = false;
    include __DIR__ . '/includes/specialist_sidebar.php';
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <header class="bg-transparent z-10 relative p-4 sm:p-6 flex justify-between items-center">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Reports</h1>
                    <div class="flex items-center gap-2 mt-1">
                        <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest">Specialist</p>
                        <?php if (!empty($specialist_display_dept_name)): ?>
                            <span class="text-slate-300">•</span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100">
                                🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="hidden sm:flex items-center gap-3">
                <div class="text-right hidden sm:block">
                    <p class="text-xs font-black text-slate-800 tracking-tight leading-tight"><?php echo htmlspecialchars($current_user_name); ?></p>
                    <?php if (!empty($specialist_display_dept_name)): ?>
                        <p class="text-[0.65rem] font-bold text-blue-600 uppercase tracking-widest mt-0.5">🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($current_user_photo !== ''): ?>
                    <div class="w-10 h-10 rounded-full bg-white border-2 border-white shadow-sm overflow-hidden flex-shrink-0">
                        <img src="<?php echo htmlspecialchars($current_user_photo, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                    </div>
                <?php else: ?>
                    <div class="w-10 h-10 rounded-full bg-blue-600 border-2 border-white shadow-sm flex items-center justify-center text-sm font-black text-white flex-shrink-0">
                        <?php echo htmlspecialchars(strtoupper(substr($current_user_name, 0, 1))); ?>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 sm:p-6 md:p-8">
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-4 sm:p-6 border-b border-white/50">
                    <h2 class="text-lg font-bold text-[#0a192f]">Clients Assigned to You</h2>
                    <p class="text-slate-500 text-sm mt-1">Open a record and click Fill Report to add session notes.</p>
                    <?php if (!empty($available_dept_kinds)): ?>
                        <div class="mt-4 flex flex-nowrap gap-2 dept-kind-scroll">
                            <a href="specialist_reports.php?dept_kind=all"
                                class="px-4 py-2 rounded-xl font-bold border transition <?php echo $active_dept_kind === 'all' ? 'bg-[#005af5] text-white border-[#005af5]' : 'bg-white/80 text-slate-700 border-white/50 hover:bg-white'; ?>">
                                All
                            </a>
                            <?php foreach ($available_dept_kinds as $k => $label): ?>
                                <a href="specialist_reports.php?dept_kind=<?php echo urlencode($k); ?>"
                                    class="px-4 py-2 rounded-xl font-bold border transition <?php echo $active_dept_kind === $k ? 'bg-[#005af5] text-white border-[#005af5]' : 'bg-white/80 text-slate-700 border-white/50 hover:bg-white'; ?>">
                                    <?php echo htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-4 flex flex-col sm:flex-row sm:items-center gap-3">
                        <div class="relative w-full sm:max-w-md">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 pointer-events-none">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M9 3a6 6 0 104.472 10.03l2.249 2.249a1 1 0 001.414-1.414l-2.249-2.249A6 6 0 009 3zm-4 6a4 4 0 118 0 4 4 0 01-8 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <input
                                id="reports-search"
                                type="search"
                                placeholder="Search by name or sport/purpose…"
                                class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-white/80 focus:bg-white focus:ring-2 focus:ring-blue-200 focus:border-blue-300 outline-none text-sm text-slate-700"
                                autocomplete="off"
                            />
                        </div>
                        <div id="reports-search-count" class="text-xs text-slate-500 font-semibold"></div>
                    </div>
                </div>
                <div class="overflow-x-auto test-edit">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Name</th>
                                <th class="p-4 font-medium">Sport / Purpose</th>
                                <th class="p-4 font-medium">Session Time</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="reports-table-body" class="divide-y divide-white/50 text-sm">
                            <?php if (!empty($specialist_list)): ?>
                                <?php foreach ($specialist_list as $row): ?>
                                    <?php
                                    $purpose = trim((string)($row['visit_purpose'] ?? ''));
                                    $sport = trim((string)($row['sport_type'] ?? ''));
                                    if ($sport !== '') {
                                        $purpose = $sport . ($purpose !== '' ? ' - ' . $purpose : '');
                                    }

                                    $reg_id = (int)($row['id'] ?? 0);
                                    // IMPORTANT: this page is "Clients assigned to YOU" (viewer),
                                    // so resolve sessions/appointments using the viewer staff id,
                                    // not the athlete's current/previous allotted_staff_id (which may be stale after reassignment).
                                    $session_staff_id = (int) $staff_id;
                                    $is_currently_allotted_to_viewer = ((int) ($row['allotted_staff_id'] ?? 0) === (int) $staff_id)
                                        && in_array((string) ($row['appointment_status'] ?? ''), ['Allotted', 'Extended'], true);
                                    $session_assigned_dept_id = 0;
                                    $effective_session_date = $is_currently_allotted_to_viewer
                                        ? (string)($row['appointment_date'] ?? $row['session_date'] ?? '')
                                        : (string)($row['session_date'] ?? $row['appointment_date'] ?? '');
                                    $effective_session_time = $is_currently_allotted_to_viewer
                                        ? (string)($row['appointment_time'] ?? $row['session_time'] ?? '')
                                        : (string)($row['session_time'] ?? $row['appointment_time'] ?? '');
                                    $viewer_kinds = [];
                                    if ($is_physio_specialist) $viewer_kinds[] = 'physio';
                                    if ($is_snc_specialist) $viewer_kinds[] = 'snc';
                                    if ($is_biomech_specialist) $viewer_kinds[] = 'biomech';
                                    if ($is_psych_specialist) $viewer_kinds[] = 'psych';
                                    if ($is_nutrition_specialist) $viewer_kinds[] = 'nutrition';

                                    [$history_appointment_id, $history_department_id, $history_department_name] = dept_session_resolve_report_context_from_history(
                                        $conn,
                                        $reg_id,
                                        $session_staff_id,
                                        $viewer_kinds,
                                        $effective_session_date,
                                        $effective_session_time
                                    );
                                    $session_appointment_id = (int)$history_appointment_id;
                                    $session_assigned_dept_id = (int)$history_department_id;
                                    $session_dept_name = trim((string)$history_department_name);

                                    // If the viewer is a Psychology specialist, prefer the latest Psychology appointment for this athlete+specialist.
                                    // This handles cases where the text purpose/older session allocation still shows Biomechanics but the booking is under Psychology.
                                    if ($is_psych_specialist && !dept_session_kind_matches_name('psych', $session_dept_name)) {
                                        [$psych_dept_id, $psych_dept_name] = dept_session_department_by_kind($conn, 'psych');
                                        if ($psych_dept_id > 0) {
                                            // First try to find a Psychology appointment at the specific session time
                                            $psych_appt_id = dept_session_find_appointment_id($conn, $reg_id, $session_staff_id, $effective_session_date, $effective_session_time, (int)$psych_dept_id);
                                            // Fallback to any Psychology appointment if needed
                                            if ($psych_appt_id <= 0) {
                                                $psych_appt_id = dept_session_find_appointment_id($conn, $reg_id, $session_staff_id, '', '', (int)$psych_dept_id);
                                            }
                                            
                                            if ($psych_appt_id > 0) {
                                                $session_assigned_dept_id = (int)$psych_dept_id;
                                                $session_dept_name = $psych_dept_name !== '' ? $psych_dept_name : 'Psychology';
                                                $session_appointment_id = $psych_appt_id;
                                            }
                                        }
                                    }

                                    [$report_dept_id, $report_dept_name, $report_dept_kind] = dept_session_staff_report_department_for_session(
                                        $conn,
                                        $session_staff_id,
                                        $session_dept_name,
                                        $session_assigned_dept_id,
                                        $viewer_kinds
                                    );
                                    $can_fill_report = ($report_dept_kind !== '');
                                    if ($can_fill_report) {
                                        $session_assigned_dept_id = (int) $report_dept_id;
                                        $session_dept_name = $report_dept_name;
                                    }

                                    // Department tab filter: use the resolved report department so a session booked under a different
                                    // appointment department still appears under the specialist's report workspace.
                                    if ($active_dept_kind !== 'all') {
                                        if (!$can_fill_report || !dept_session_kind_matches_name($active_dept_kind, $session_dept_name)) {
                                            continue;
                                        }
                                    }

                                    $fill_report_url = $can_fill_report
                                        ? dept_session_report_url_for_department($conn, $reg_id, $session_dept_name, $session_appointment_id, $session_assigned_dept_id, 'dashboard')
                                        : ('view_profile.php?id=' . $reg_id);

                                    $d = trim($effective_session_date);
                                    $t = trim($effective_session_time);
                                    $session_label = '—';
                                    if ($d !== '' && $t !== '') {
                                        $ts = strtotime($d . ' ' . $t);
                                        if ($ts) {
                                            $session_label = date('M j, Y · g:i A', $ts);
                                        } else {
                                            $session_label = $d . ' ' . substr($t, 0, 5);
                                        }
                                    }
                                    ?>
                                    <?php
                                    $search_blob = strtolower(trim((string)($row['full_name'] ?? ''))) . ' ' . strtolower(trim((string)$purpose));
                                    ?>
                                    <tr class="hover:bg-white/80 transition" data-search="<?php echo htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8'); ?>">
                                        <td class="p-4 font-bold text-[#0a192f]"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                        <td class="p-4 text-slate-600"><?php echo htmlspecialchars($purpose !== '' ? $purpose : '—'); ?></td>
                                        <td class="p-4 text-slate-600"><?php echo htmlspecialchars($session_label); ?></td>
                                        <td class="p-4 text-right">
                                            <?php if ($can_fill_report): ?>
                                                <a href="<?php echo htmlspecialchars($fill_report_url, ENT_QUOTES, 'UTF-8'); ?>" class="inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition">Fill Report</a>
                                            <?php else: ?>
                                                <a href="<?php echo htmlspecialchars($fill_report_url, ENT_QUOTES, 'UTF-8'); ?>" class="inline-block bg-slate-200 hover:bg-slate-300 text-slate-700 px-3 py-2 rounded border border-slate-300 text-xs transition" title="This client is not under your department.">View</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="p-8 text-center text-slate-500">
                                        No clients are currently assigned to you.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <script>
        (function () {
            const input = document.getElementById('reports-search');
            const tbody = document.getElementById('reports-table-body');
            const countEl = document.getElementById('reports-search-count');
            if (!input || !tbody) return;

            function updateCount(visible, total) {
                if (!countEl) return;
                if (total === 0) {
                    countEl.textContent = '';
                    return;
                }
                if (visible === total) {
                    countEl.textContent = total + ' client' + (total === 1 ? '' : 's');
                    return;
                }
                countEl.textContent = visible + ' of ' + total + ' shown';
            }

            function filterRows() {
                const q = (input.value || '').toLowerCase().trim();
                const rows = tbody.querySelectorAll('tr[data-search]');
                let visible = 0;
                const total = rows.length;

                rows.forEach((row) => {
                    const hay = (row.getAttribute('data-search') || '').toLowerCase();
                    const show = q === '' || hay.indexOf(q) !== -1;
                    row.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                updateCount(visible, total);
            }

            input.addEventListener('input', filterRows);
            filterRows();
        })();
    </script>
</body>
</html>
<?php $conn->close(); ?>
