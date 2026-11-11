<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');

error_reporting(E_ALL);

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/includes/session_init.php';

require_once __DIR__ . '/includes/patient_package_helpers.php';



// Prevent browser caching so DB changes are always reflected on the dashboard

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

header("Cache-Control: post-check=0, pre-check=0", false);

header("Pragma: no-cache");

header("Expires: 0");



// 1. SECURITY KICK-OUT: If they aren't logged in, send them to login.html

if (!isset($_SESSION['is_logged_in'])) {

    header("Location: login.html");

    exit;

}



$active_role = rbac_session_effective_role();

// 2. ROLE KICK-OUT: this is the Frontdesk/Admin console (patient roster, revenue, billing controls,
// booking/reschedule tools) — being logged in was the only check here before, so any Athlete, Visitor,
// Intern, Coach, or Specialist account could load it directly by URL. Restrict to the roles this page
// is actually built for: Admin/Frontdesk (its primary users) plus the elevated roles the page's own
// code already assumes can visit (IT Support, Super Admin, Director).
if (!rbac_user_is_admin_equivalent($active_role) && !in_array($active_role, ['IT Support', 'Super Admin', 'Director'], true)) {
    header("Location: login.html");
    exit;
}

$admin_user_id = (int) ($_SESSION['user_id'] ?? 0);

$can_revoke_stopped_session = in_array($active_role, ['IT Support', 'Super Admin'], true);



// 2. DATABASE CONNECTION (Update these if needed)

$servername = DB_HOST;

$username = DB_USER;

$password = DB_PASS;

$dbname = DB_NAME;



$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {

    die("Database Connection Failed.");

}



// Fetch department durations for frontend

$dept_durations = [];

$dr = $conn->query("SELECT name, session_duration, break_duration FROM departments");

if ($dr) {

    while ($row = $dr->fetch_assoc()) {

        $dept_durations[$row['name']] = [

            'session' => (int) $row['session_duration'],

            'break' => (int) $row['break_duration']

        ];

    }

}



/**

 * Must match billing.php: "Completed" only when amount_paid parses to a number > 0.

 * A non-empty string like "0" or a value MySQL casts to 0 still counts as pending on Billing.

 */

function registration_payment_completed_for_billing(?string $amount_paid)

{

    $s = trim((string) ($amount_paid ?? ''));

    if ($s === '') {

        return false;

    }

    $normalized = str_replace(',', '', $s);

    if ($normalized === '' || !is_numeric($normalized)) {

        return false;

    }

    return (float) $normalized > 0;

}



/**

 * Extract selected appointment timestamp from preferred_date + preferred_time_slot.

 * Returns Unix timestamp or null when not parseable.

 */

function registration_selected_appointment_ts(?string $preferred_date, ?string $preferred_time_slot)

{

    $d = trim((string) ($preferred_date ?? ''));

    if ($d === '' || $d === '0000-00-00' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {

        return null;

    }

    $slot = trim((string) ($preferred_time_slot ?? ''));

    if ($slot === '') {

        return null;

    }

    // Use first slot token (e.g. "10:00 AM - 11:00 AM" => "10:00 AM").

    $first = preg_split('/\s*(?:-|–|to)\s*/i', $slot)[0] ?? $slot;

    $first = trim((string) $first);

    if ($first === '') {

        return null;

    }

    $ts = strtotime($d . ' ' . $first);

    return $ts !== false ? $ts : null;

}



// Ensure counselling_status column exists for Front Desk flow

$cr_cs = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");

if (!$cr_cs || $cr_cs->num_rows === 0) {

    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");

}



// 3. FETCH QUICK STATS

$selected_intern_month_raw = trim($_GET['batch_month_raw'] ?? '');

if (preg_match('/^\d{4}-\d{2}$/', $selected_intern_month_raw)) {

    $selected_intern_month = $selected_intern_month_raw;

} else {

    $selected_intern_month = date('Y-m');

}



$month_start = $selected_intern_month . '-01 00:00:00';

$month_end_date = date('Y-m-t', strtotime($selected_intern_month . '-01'));

$month_end = $month_end_date . ' 23:59:59';

$display_month = date('F Y', strtotime($selected_intern_month . '-01'));

$view_month = (int) date('m', strtotime($selected_intern_month . '-01'));

$view_year = (int) date('Y', strtotime($selected_intern_month . '-01'));



$prev_month_val = date('Y-m', strtotime($selected_intern_month . '-01 -1 month'));

$next_month_val = date('Y-m', strtotime($selected_intern_month . '-01 +1 month'));



$athlete_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category IN ('athlete', 'special_athlete', 'super_athlete') AND project_id IS NULL AND reg_date >= '$month_start' AND reg_date <= '$month_end'")->fetch_row()[0] ?? 0;

$intern_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category='intern' AND reg_date >= '$month_start' AND reg_date <= '$month_end'")->fetch_row()[0] ?? 0;

$visitor_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category='visitor' AND project_id IS NULL AND reg_date >= '$month_start' AND reg_date <= '$month_end'")->fetch_row()[0] ?? 0;






// Clean up historic records where total_sessions was 0

$conn->query("UPDATE user_packages SET total_sessions = completed_sessions + remaining_sessions WHERE total_sessions = 0");



// Recalculate and synchronize completed and remaining sessions based on booked appointments

patient_package_sync_all_user_packages($conn);



$package_count = 0;

$pq = $conn->query("

    SELECT COUNT(DISTINCT up.registration_id) 

    FROM user_packages up 

    JOIN registrations r ON r.id = up.registration_id 

");

if ($pq)

    $package_count = (int) $pq->fetch_row()[0];



$user_packages_by_reg = [];

$plq = $conn->query("

    SELECT 

        up.id as user_package_id,

        up.registration_id, 

        r.full_name, 

        r.phone, 

        p.name as package_name, 

        up.custom_package_name,

        IF(up.total_sessions > 0, up.total_sessions, up.completed_sessions + up.remaining_sessions) as total_sessions,

        up.completed_sessions, 

        up.remaining_sessions,

        up.package_start_date,

        up.package_end_date,

        up.assigned_at,

        up.updated_at

    FROM user_packages up

    JOIN registrations r ON r.id = up.registration_id

    JOIN packages p ON p.id = up.package_id

    ORDER BY COALESCE(up.package_start_date, DATE(up.assigned_at)) DESC, up.id DESC

");

if ($plq) {

    while ($row = $plq->fetch_assoc()) {

        $reg_id = (int)$row['registration_id'];

        if (!isset($user_packages_by_reg[$reg_id])) {

            $user_packages_by_reg[$reg_id] = [

                'registration_id' => $reg_id,

                'full_name'       => $row['full_name'],

                'phone'           => $row['phone'],

                'packages'        => [],

                'primary_package' => null

            ];

        }

        $user_packages_by_reg[$reg_id]['packages'][] = $row;

    }

}

$today_date_str = date('Y-m-d');
foreach ($user_packages_by_reg as $reg_id => &$user_entry) {

    $primary = null;

    foreach ($user_entry['packages'] as $pkg) {

        $rem = (int)$pkg['remaining_sessions'];
        $end_d = !empty($pkg['package_end_date']) ? $pkg['package_end_date'] : null;
        $is_pkg_expired = ($rem <= 0) || ($end_d !== null && $end_d < $today_date_str);

        if (!$is_pkg_expired) {

            $primary = $pkg;

            break;

        }

    }

    if (!$primary && !empty($user_entry['packages'])) {

        $primary = $user_entry['packages'][0];

    }

    $user_entry['primary_package'] = $primary;

}

unset($user_entry);



$all_packages = [];

$pkgs_res = $conn->query("SELECT id, name, display_name, price, duration_info FROM packages ORDER BY name ASC");

if ($pkgs_res) {

    while ($prow = $pkgs_res->fetch_assoc()) {

        $all_packages[] = $prow;

    }

}

$all_active_specialists = [];
try {
    $spec_res = $conn->query(
        "SELECT DISTINCT s.staff_id, s.full_name,
                GROUP_CONCAT(DISTINCT d.name ORDER BY d.name SEPARATOR ', ') AS dept_names
         FROM staff s
         INNER JOIN users u ON u.id = s.user_id
         LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
         LEFT JOIN departments d ON (d.id = udm.department_id OR d.id = u.department_id)
         WHERE COALESCE(u.suspended, 0) = 0
           AND LOWER(TRIM(u.role)) NOT IN ('super admin', 'director', 'admin', 'it support', 'centre head', 'super user', 'accountant')
         GROUP BY s.staff_id
         ORDER BY s.full_name ASC"
    );
    if ($spec_res) {
        while ($srow = $spec_res->fetch_assoc()) {
            $all_active_specialists[] = $srow;
        }
    }
} catch (Throwable $e) {
    error_log('Failed to load active specialists in admin_dashboard: ' . $e->getMessage());
}



$batch_counts = [];



$cap_per_batch = 50;

$stmt_batch = $conn->prepare("SELECT COUNT(*) AS c FROM registrations WHERE category = 'intern' AND reg_date >= ? AND reg_date <= ?");

if ($stmt_batch) {

    $stmt_batch->bind_param("ss", $month_start, $month_end);

    $stmt_batch->execute();

    $batch_res = $stmt_batch->get_result();

    if ($r = $batch_res->fetch_assoc()) {

        $total_monthly_interns = (int) $r['c'];

        $remaining = $total_monthly_interns;

        $cluster_idx = 1;

        while ($remaining > 0) {

            $batch_counts[$cluster_idx] = min($cap_per_batch, $remaining);

            $remaining -= $cap_per_batch;

            $cluster_idx++;

        }

    }

    $stmt_batch->close();

}



$current_batch_res = $conn->query("SELECT MAX(batch_number) FROM registrations WHERE category='intern'");

$current_batch = $current_batch_res ? (int) $current_batch_res->fetch_row()[0] : 0;



// Ensure counselling_completed exists

$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");

if (!$cc || $cc->num_rows === 0) {

    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_completed TINYINT(1) NOT NULL DEFAULT 0");

}



// Ensure referred_to_department exist

$cr_ref = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department'");

if (!$cr_ref || $cr_ref->num_rows === 0) {

    $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department VARCHAR(100) NULL DEFAULT NULL");

}

$cr_ref2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'");

if (!$cr_ref2 || $cr_ref2->num_rows === 0) {

    $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department_id INT NULL DEFAULT NULL");

}

$cr_allotted_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");

if (!$cr_allotted_dept || $cr_allotted_dept->num_rows === 0) {

    $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");

}



if (isset($_GET['ajax_batches'])) {

    $selected_intern_month_raw = trim($_GET['batch_month_raw'] ?? '');

    if (!preg_match('/^\d{4}-\d{2}$/', $selected_intern_month_raw)) {

        $selected_intern_month = date('Y-m');

    } else {

        $selected_intern_month = $selected_intern_month_raw;

    }

    $month_start = $selected_intern_month . '-01 00:00:00';

    $month_end_date = date('Y-m-t', strtotime($selected_intern_month . '-01'));

    $month_end = $month_end_date . ' 23:59:59';



    $batch_counts = [];

    $stmt_batch = $conn->prepare("SELECT COUNT(*) AS c FROM registrations WHERE category = 'intern' AND reg_date >= ? AND reg_date <= ?");

    if ($stmt_batch) {

        $stmt_batch->bind_param("ss", $month_start, $month_end);

        $stmt_batch->execute();

        $batch_res = $stmt_batch->get_result();

        if ($r = $batch_res->fetch_assoc()) {

            $total_monthly_interns = (int) $r['c'];

            $remaining = $total_monthly_interns;

            $cluster_idx = 1;

            while ($remaining > 0) {

                $batch_counts[$cluster_idx] = min(50, $remaining);

                $remaining -= 50;

                $cluster_idx++;

            }

        }

        $stmt_batch->close();

    }



    if (empty($batch_counts)) {

        echo '<div class="w-full text-center py-4 text-slate-400 text-sm italic">No intern clusters found for this month.</div>';

    } else {

        foreach ($batch_counts as $bn => $cnt) {

            $pct = min(100, ($cnt / 50) * 100);

            $color = $cnt >= 50 ? 'text-red-500' : ($cnt > 40 ? 'text-amber-500' : 'text-blue-600');

            echo '<div class="bg-white/60 border border-white/50 rounded-xl p-4 shadow-sm min-w-[160px] flex-1 md:flex-none">

                    <div class="flex justify-between items-center mb-2">

                        <span class="text-[10px] font-black text-slate-400 uppercase tracking-wider">Cluster ' . (int) $bn . '</span>

                        <span class="text-[10px] font-bold ' . $color . '">' . (int) $cnt . '/50</span>

                    </div>

                    <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">

                        <div class="h-full bg-blue-500 rounded-full" style="width: ' . $pct . '%"></div>

                    </div>

                  </div>';

        }

    }

    exit;

}



// 4. FETCH RECENT REGISTRATIONS (Latest on top)

$recent_regs = $conn->query("

    SELECT r.*,

           s.full_name AS specialist_name,

           COALESCE(d_reg.name, d_user.name) AS specialist_department_name,

           (SELECT COUNT(*) 

            FROM registrations r2 

            WHERE r2.phone = r.phone 

              AND r2.full_name = r.full_name 

              AND r2.phone IS NOT NULL 

              AND r2.phone != ''

           ) AS session_count

    FROM registrations r

    LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id

    LEFT JOIN users u ON u.id = s.user_id

    LEFT JOIN departments d_reg ON d_reg.id = r.allotted_department_id

    LEFT JOIN departments d_user ON d_user.id = u.department_id

    WHERE LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'visitor', 'special_athlete', 'super_athlete') 

      AND r.project_id IS NULL 

    ORDER BY r.reg_date DESC 

");



// VIP map for recent registrations (based on latest counselling form_data.vip = '1')

$recent_reg_vip_map = [];

$recent_reg_ids = [];

if ($recent_regs && $recent_regs->num_rows > 0) {

    while ($rr = $recent_regs->fetch_assoc()) {

        $rid = (int) ($rr['id'] ?? 0);

        if ($rid > 0) {

            $recent_reg_ids[] = $rid;

            $recent_reg_vip_map[$rid] = false;

        }

    }

    // Rewind result pointer since we consumed it above for mapping.

    $recent_regs->data_seek(0);

}

if (!empty($recent_reg_ids)) {

    $in = implode(',', array_map('intval', $recent_reg_ids));

    $cn_tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");

    if ($cn_tbl && $cn_tbl->num_rows > 0) {

        $cn_has_form_data = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'")->num_rows > 0;

        if ($cn_has_form_data) {

            $vip_notes = $conn->query("

                SELECT registration_id, form_data

                FROM counselling_notes

                WHERE registration_id IN ($in)

                ORDER BY registration_id ASC, note_date DESC, id DESC

            ");

            if ($vip_notes) {

                $seen = [];

                while ($vn = $vip_notes->fetch_assoc()) {

                    $rid = (int) ($vn['registration_id'] ?? 0);

                    if ($rid <= 0 || isset($seen[$rid]))

                        continue;

                    $seen[$rid] = true;

                    $is_vip = false;

                    $raw_fd = $vn['form_data'] ?? '';

                    if (is_string($raw_fd) && trim($raw_fd) !== '') {

                        $fd = json_decode($raw_fd, true);

                        if (is_array($fd)) {

                            $is_vip = ((string) ($fd['vip'] ?? '') === '1');

                        }

                    } elseif (is_array($raw_fd)) {

                        $is_vip = ((string) ($raw_fd['vip'] ?? '') === '1');

                    }

                    $recent_reg_vip_map[$rid] = $is_vip;

                }

            }

        }

    }

}



// Urgent walk-in count: any visible registration not yet assigned to counselling.

$registrations_urgent_count = 0;

$now_ts_for_urgency = time();

$has_counsellor_staff_col = false;

$counsellor_col_res = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counsellor_staff_id'");

if ($counsellor_col_res && $counsellor_col_res->num_rows > 0) {

    $has_counsellor_staff_col = true;

}

$unattended_where = $has_counsellor_staff_col

    ? "COALESCE(counselling_completed, 0) = 0 AND COALESCE(counsellor_staff_id, 0) = 0"

    : "COALESCE(counselling_completed, 0) = 0";

$urgent_scan = $conn->query("

    SELECT preferred_date, preferred_time_slot, reg_date

    FROM registrations

    WHERE LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'visitor', 'special_athlete', 'super_athlete')

      AND project_id IS NULL

      AND $unattended_where

");

if ($urgent_scan) {

    while ($ur = $urgent_scan->fetch_assoc()) {

        $appt_ts = registration_selected_appointment_ts($ur['preferred_date'] ?? '', $ur['preferred_time_slot'] ?? '');

        if ($appt_ts !== null) {

            // Case A: Has an appointment -> 10 minutes past starting slot

            if (($now_ts_for_urgency - $appt_ts) > 600)

                $registrations_urgent_count++;

        } else {

            // Case B: No slot (Walk-in or no slot selected) -> 10 minutes past registration time

            $r_date_ts = strtotime($ur['reg_date'] ?? '');

            if ($r_date_ts && ($now_ts_for_urgency - $r_date_ts) > 600)

                $registrations_urgent_count++;

        }

    }

}



// --- Group Sessions (Frontdesk) ---

// Create group session tables if missing.

$conn->query("CREATE TABLE IF NOT EXISTS group_sessions (

    id INT AUTO_INCREMENT PRIMARY KEY,

    group_name VARCHAR(160) NOT NULL,

    scheduled_date DATE NOT NULL,

    created_by INT NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    assigned_staff_id INT NULL DEFAULT NULL,

    assigned_at TIMESTAMP NULL DEFAULT NULL,

    status VARCHAR(32) NOT NULL DEFAULT 'created'

)");

$conn->query("CREATE TABLE IF NOT EXISTS group_session_members (

    id INT AUTO_INCREMENT PRIMARY KEY,

    group_session_id INT NOT NULL,

    registration_id INT NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_group_session (group_session_id),

    INDEX idx_registration (registration_id)

)");



// Recent group sessions for this frontdesk account.

$group_sessions = $conn->query("

    SELECT

        gs.id,

        gs.group_name,

        gs.scheduled_date,

        gs.assigned_staff_id,

        st.full_name AS specialist_name,

        COUNT(gsm.registration_id) AS athlete_count,

        GROUP_CONCAT(DISTINCT gsm.registration_id ORDER BY gsm.registration_id SEPARATOR ',') AS athlete_ids,

        GROUP_CONCAT(DISTINCT r.full_name ORDER BY r.full_name SEPARATOR ', ') AS athlete_names

    FROM group_sessions gs

    LEFT JOIN group_session_members gsm ON gsm.group_session_id = gs.id

    LEFT JOIN registrations r ON r.id = gsm.registration_id

    LEFT JOIN staff st ON st.staff_id = gs.assigned_staff_id

    WHERE gs.created_by = " . (int) $admin_user_id . "

    GROUP BY gs.id

    ORDER BY gs.created_at DESC

    LIMIT 10

");



require_once __DIR__ . '/includes/reschedule_queue_helpers.php';

reschedule_queue_ensure_table($conn);

$reschedule_queue_rows = [];

$reschedule_q = $conn->query("

    SELECT rq.id, rq.original_appointment_date, rq.original_appointment_time, rq.reason, rq.created_at,

           r.id AS reg_id, r.full_name, r.allotted_staff_id

    FROM reschedule_queue rq

    INNER JOIN registrations r ON r.id = rq.registration_id

    WHERE rq.status = 'pending'

    ORDER BY rq.created_at ASC

");

if ($reschedule_q) {

    while ($rq = $reschedule_q->fetch_assoc()) {

        $reschedule_queue_rows[] = $rq;

    }

}



$admin_has_internship_coordinator = false;

if ($admin_user_id > 0) {

    $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");

    if ($ap && $ap->num_rows > 0)

        $admin_has_internship_coordinator = true;

}

// Departments for "Send to Department"

$dept_list = $conn->query("SELECT id, name FROM departments ORDER BY name");

$dept_options = [];

if ($dept_list && $dept_list->num_rows > 0) {

    while ($d = $dept_list->fetch_assoc())

        $dept_options[] = $d;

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

    <title>Front Desk Dashboard - I Lit My Sport</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <style>

        body {

            font-family: 'Inter', sans-serif;

        }



        /* Light-theme scrollbar matching login page */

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



        .fade-in {

            animation: fadeIn 0.4s cubic-bezier(0.4, 0, 0.2, 1);

        }



        @keyframes fadeIn {

            from {

                opacity: 0;

                transform: translateY(8px);

            }



            to {

                opacity: 1;

                transform: translateY(0);

            }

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



        .fade-in {

            animation: fadeIn 0.3s ease-in-out;

        }



        @keyframes fadeIn {

            from {

                opacity: 0;

                transform: translateY(10px);

            }



            to {

                opacity: 1;

                transform: translateY(0);

            }

        }



        /* Mobile: hamburger must be tappable (min 44px touch target) and above content */

        #mobile-menu-btn {

            min-width: 44px;

            min-height: 44px;

            padding: 10px;

            display: inline-flex;

            align-items: center;

            justify-content: center;

            touch-action: manipulation;

            cursor: pointer;

            -webkit-tap-highlight-color: transparent;

        }



        @keyframes urgentRowPulseBackground {

            0% {

                background-color: rgba(239, 68, 68, 0.05);

                box-shadow: inset 0 0 0 rgba(239, 68, 68, 0);

            }



            50% {

                background-color: rgba(239, 68, 68, 0.15);

                box-shadow: inset 0 0 15px rgba(239, 68, 68, 0.1);

            }



            100% {

                background-color: rgba(239, 68, 68, 0.05);

                box-shadow: inset 0 0 0 rgba(239, 68, 68, 0);

            }

        }



        @keyframes urgentGlowShadow {

            0% {

                box-shadow: 0 0 5px rgba(239, 68, 68, 0.1);

            }



            50% {

                box-shadow: 0 0 20px rgba(239, 68, 68, 0.4);

            }



            100% {

                box-shadow: 0 0 5px rgba(239, 68, 68, 0.1);

            }

        }



        tr.walkin-reg-row.urgent-glow {

            animation: urgentRowPulseBackground 2.0s ease-in-out infinite, urgentGlowShadow 2.0s ease-in-out infinite;

            border-left: 4px solid #ef4444 !important;

            position: relative;

            z-index: 1;

        }



        /* Ensure cells inherit background properly if they have separate defaults */

        tr.urgent-glow td {

            background-color: transparent !important;

        }



        .frontdesk-walkins-scroll {

            max-height: min(60vh, 720px);

            overflow-y: auto;

            overflow-x: auto;

        }



        .frontdesk-walkins-scroll thead th {

            position: sticky;

            top: 0;

            z-index: 5;

            background: rgba(248, 250, 252, 0.96);

            backdrop-filter: blur(8px);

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



    <?php

    $nav_active = 'dashboard';

    include __DIR__ . '/includes/admin_sidebar.php'; ?>



    <main class="flex-1 flex flex-col overflow-hidden">



        <header
            class="bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-20 relative flex-shrink-0 p-4 md:p-6 pl-[max(1rem,env(safe-area-inset-left))] flex justify-between items-center"
            style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">

            <button type="button" id="mobile-menu-btn"

                class="md:hidden mr-2 text-slate-500 hover:text-[#005af5] focus:outline-none focus:ring-2 focus:ring-[#005af5] focus:ring-offset-2 rounded-lg"

                aria-label="Open menu">

                <svg class="w-6 h-6 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"

                    aria-hidden="true">

                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16">

                    </path>

                </svg>

            </button>

            <div class="flex items-center justify-between flex-1">

                <div class="flex flex-col md:flex-row md:items-center gap-3 md:gap-8">

                    <h1 class="text-2xl font-bold text-[#0a192f]">Front Desk</h1>



                    <div class="flex items-center gap-3">

                        <div

                            class="flex items-center gap-4 bg-white/60 p-1.5 rounded-xl border border-white/50 shadow-sm">

                            <a href="?batch_month_raw=<?php echo $prev_month_val; ?>"

                                class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-400 hover:text-[#005af5] hover:border-[#005af5] transition shadow-sm"

                                title="Previous Month">

                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"

                                        d="M15 19l-7-7 7-7"></path>

                                </svg>

                            </a>

                            <span

                                class="text-xs font-black text-slate-700 uppercase tracking-widest min-w-[120px] text-center"><?php echo $display_month; ?></span>

                            <a href="?batch_month_raw=<?php echo $next_month_val; ?>"

                                class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-400 hover:text-[#005af5] hover:border-[#005af5] transition shadow-sm"

                                title="Next Month">

                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"

                                        d="M9 5l7 7-7 7"></path>

                                </svg>

                            </a>

                        </div>



                        <div class="relative group">

                            <input type="month" value="<?php echo $selected_intern_month; ?>"

                                onchange="window.location.href='?batch_month_raw=' + this.value"

                                class="text-[10px] font-black uppercase tracking-widest bg-white/80 border border-slate-200 rounded-xl px-3 py-2.5 outline-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] transition shadow-sm cursor-pointer hover:bg-white text-slate-700 h-11">

                        </div>

                    </div>

                </div>

                <div class="flex items-center gap-3 md:gap-4">
                    <a href="register.html?source=frontdesk" target="_blank"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-4 md:px-5 py-2 rounded-xl font-bold shadow-md shadow-blue-500/20 transition flex items-center gap-2 text-xs md:text-sm">
                        <span>+ New Registration</span>
                    </a>

                    <a href="my_profile.php" class="hidden sm:flex items-center gap-3 pl-3 md:pl-4 border-l border-slate-200 hover:opacity-85 transition group" title="View Profile">
                        <div class="text-right">
                            <p class="text-xs font-bold text-slate-800 group-hover:text-blue-600 transition leading-tight">
                                <?php echo htmlspecialchars($admin_display_name ?? 'Admin'); ?>
                            </p>
                            <p class="text-[9px] uppercase font-bold text-slate-400 tracking-wider">
                                <?php echo htmlspecialchars($display_role ?? 'Front Desk'); ?>
                            </p>
                        </div>
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white font-black flex items-center justify-center text-xs shadow-sm group-hover:scale-105 transition flex-shrink-0">
                            <?php echo htmlspecialchars(strtoupper(substr($admin_display_name ?? 'A', 0, 1))); ?>
                        </div>
                    </a>
                </div>

            </div>

        </header>

        <div class="relative flex-1 min-h-0 overflow-hidden flex flex-col">
            <div id="dashboardMainArea" class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">





                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">

                    <div

                        class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">

                        <div>

                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Athletes</p>

                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $athlete_count; ?></p>

                        </div>

                        <div

                            class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">

                            🏃</div>

                    </div>



                    <div

                        class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">

                        <div>

                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Interns</p>

                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $intern_count; ?></p>

                        </div>

                        <div

                            class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">

                            🎓</div>

                    </div>



                    <div

                        class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">

                        <div>

                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total Visitors</p>

                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $visitor_count; ?></p>

                        </div>

                        <div

                            class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-400 text-2xl">

                            👁️</div>

                    </div>



                    <div id="kpi-packages-card"

                        class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between cursor-pointer hover:shadow-md transition">

                        <div>

                            <p class="text-slate-500 text-sm font-semibold uppercase tracking-wider">Packages</p>

                            <p class="text-3xl font-extrabold text-[#0a192f] mt-1"><?php echo $package_count; ?></p>

                        </div>

                        <div

                            class="w-12 h-12 rounded-full bg-purple-500/20 flex items-center justify-center text-purple-400 text-2xl">

                            📦</div>

                    </div>

                </div>



                <!-- Packages List Panel -->

                <div id="packagesPanel"

                    class="hidden bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl mb-8 fade-in">

                    <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200/60 pb-4 mb-4 gap-3">

                        <div class="flex items-center gap-3">

                            <div

                                class="w-8 h-8 bg-purple-50 text-purple-600 rounded-lg flex items-center justify-center text-sm shadow-sm border border-purple-100">

                                📦</div>

                            <div>
                                <h2 class="text-sm font-black uppercase tracking-widest text-[#0a192f]">User Packages</h2>
                                <p class="text-[11px] text-slate-500 font-medium">Click a user's name to view package history</p>
                            </div>

                        </div>

                        <div class="flex items-center gap-3">
                            <div class="relative">
                                <input type="text" id="userPackageSearchInput" onkeyup="filterUserPackagesTable()" placeholder="Search user name..."
                                    class="w-48 sm:w-64 pl-8 pr-3 py-1.5 text-xs bg-white/80 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition">
                                <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                            </div>

                            <button onclick="document.getElementById('packagesPanel').classList.add('hidden')"

                                class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 transition">✕</button>
                        </div>

                    </div>

                    <!-- Scrollable Container -->

                    <div class="overflow-x-auto max-h-[480px] overflow-y-auto rounded-xl border border-slate-200/70 shadow-inner bg-white/30">

                        <table class="w-full text-left border-collapse">

                            <thead class="sticky top-0 bg-slate-50/95 backdrop-blur-md z-10 shadow-xs border-b border-slate-200">

                                <tr class="text-slate-500 text-xs uppercase tracking-wider">

                                    <th class="p-4 font-bold">Name</th>

                                    <th class="p-4 font-bold">Package</th>

                                    <th class="p-4 font-bold text-center">Total</th>

                                    <th class="p-4 font-bold text-center">Completed</th>

                                    <th class="p-4 font-bold text-center">Remaining</th>

                                    <th class="p-4 font-bold text-right">Action</th>

                                </tr>

                            </thead>

                            <tbody class="divide-y divide-slate-100 text-sm">

                                <?php if (empty($user_packages_by_reg)): ?>

                                    <tr>

                                        <td colspan="6" class="p-8 text-center text-slate-400 italic">No packages found for this period.</td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($user_packages_by_reg as $reg_id => $u_data):

                                        $primary = $u_data['primary_package'];

                                        if (!$primary) continue;

                                        $is_done = ((int) $primary['remaining_sessions'] <= 0) || (!empty($primary['package_end_date']) && $primary['package_end_date'] < date('Y-m-d'));

                                        $pkg_count = count($u_data['packages']);

                                        $primary_pkg_name = ($primary['package_name'] === 'custom_package' && !empty($primary['custom_package_name']))

                                            ? $primary['custom_package_name']

                                            : $primary['package_name'];

                                        ?>

                                        <tr class="user-pkg-main-row hover:bg-purple-50/40 transition cursor-pointer group" 
                                            data-reg-id="<?php echo $reg_id; ?>"
                                            data-search-text="<?php echo htmlspecialchars(strtolower($u_data['full_name'] . ' ' . $primary_pkg_name)); ?>"
                                            onclick="toggleUserPackageHistory(<?php echo $reg_id; ?>)">

                                            <td class="p-4 font-bold text-[#0a192f]">

                                                <div class="flex items-center gap-2">

                                                    <span class="group-hover:text-purple-600 transition flex items-center gap-1.5">

                                                        <?php echo htmlspecialchars($u_data['full_name']); ?>

                                                        <svg id="pkg-chevron-<?php echo $reg_id; ?>" class="w-4 h-4 text-slate-400 group-hover:text-purple-600 transition-transform duration-200 inline-block" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>

                                                        </svg>

                                                    </span>

                                                    <?php if ($pkg_count > 1): ?>

                                                        <span class="px-2 py-0.5 text-[10px] font-extrabold bg-purple-100 text-purple-700 rounded-full border border-purple-200/80 shadow-2xs">

                                                            <?php echo $pkg_count; ?> pkgs

                                                        </span>

                                                    <?php endif; ?>

                                                </div>

                                            </td>

                                            <td class="p-4 text-slate-600 font-medium">

                                                <?php echo htmlspecialchars($primary_pkg_name); ?>

                                            </td>

                                            <td class="p-4 text-center font-bold text-slate-500">

                                                <?php echo $primary['total_sessions']; ?></td>

                                            <td class="p-4 text-center font-bold text-blue-600">

                                                <?php echo $primary['completed_sessions']; ?></td>

                                            <td

                                                class="p-4 text-center font-bold <?php echo $is_done ? 'text-red-500' : 'text-green-600'; ?>">

                                                <?php echo $primary['remaining_sessions']; ?></td>

                                            <td class="p-4 text-right" onclick="event.stopPropagation();">

                                                <?php if ($is_done): ?>

                                                    <button onclick="renewPackage(<?php echo $reg_id; ?>)"

                                                        class="bg-blue-600 hover:bg-blue-700 text-white text-xs px-3 py-1.5 rounded-lg font-bold shadow-sm transition">Renew</button>

                                                <?php else: ?>

                                                    <span

                                                        class="text-[10px] uppercase font-black text-slate-400 tracking-wider">Active</span>

                                                <?php endif; ?>

                                            </td>

                                        </tr>

                                        <!-- Expandable Package History Row -->

                                        <tr id="pkg-history-<?php echo $reg_id; ?>" class="hidden bg-slate-50/90 border-b border-slate-200/80">

                                            <td colspan="6" class="p-3 sm:p-4 pl-4 sm:pl-8">

                                                <div class="bg-white p-4 rounded-xl border border-slate-200/80 shadow-sm space-y-3">

                                                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">

                                                        <div class="flex items-center gap-2">

                                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">📜 Package History for</span>

                                                            <span class="text-xs font-black text-[#0a192f]"><?php echo htmlspecialchars($u_data['full_name']); ?></span>

                                                        </div>

                                                        <span class="text-[11px] font-semibold text-purple-700 bg-purple-50 px-2.5 py-0.5 rounded-full border border-purple-100">

                                                            Total Assigned: <?php echo $pkg_count; ?> package(s)

                                                        </span>

                                                    </div>

                                                    <div class="overflow-x-auto">

                                                        <table class="w-full text-xs text-left border-collapse">

                                                            <thead>

                                                                <tr class="text-slate-400 uppercase tracking-wider border-b border-slate-100 font-semibold bg-slate-50/70">

                                                                    <th class="py-2.5 px-3">Package Name</th>

                                                                    <th class="py-2.5 px-3">Validity / Dates</th>

                                                                    <th class="py-2.5 px-3 text-center">Total</th>

                                                                    <th class="py-2.5 px-3 text-center">Completed</th>

                                                                    <th class="py-2.5 px-3 text-center">Remaining</th>

                                                                    <th class="py-2.5 px-3 text-right">Status</th>

                                                                </tr>

                                                            </thead>

                                                            <tbody class="divide-y divide-slate-100">

                                                                <?php foreach ($u_data['packages'] as $h_pkg): 

                                                                    $h_is_done = ((int)$h_pkg['remaining_sessions'] <= 0) || (!empty($h_pkg['package_end_date']) && $h_pkg['package_end_date'] < date('Y-m-d'));

                                                                    $h_name = ($h_pkg['package_name'] === 'custom_package' && !empty($h_pkg['custom_package_name'])) 

                                                                        ? $h_pkg['custom_package_name'] 

                                                                        : $h_pkg['package_name'];

                                                                    $is_current_display = ($h_pkg['user_package_id'] == $primary['user_package_id']);

                                                                    

                                                                    $date_range = '';

                                                                    if (!empty($h_pkg['package_start_date'])) {

                                                                        $date_range = date('d M Y', strtotime($h_pkg['package_start_date']));

                                                                        if (!empty($h_pkg['package_end_date'])) {

                                                                            $date_range .= ' to ' . date('d M Y', strtotime($h_pkg['package_end_date']));

                                                                        }

                                                                    } elseif (!empty($h_pkg['assigned_at'])) {

                                                                        $date_range = date('d M Y', strtotime($h_pkg['assigned_at']));

                                                                    }

                                                                ?>

                                                                    <tr class="<?php echo $is_current_display ? 'bg-purple-50/60 font-medium' : 'hover:bg-slate-50'; ?>">

                                                                        <td class="py-2.5 px-3 font-bold text-slate-700">

                                                                            <?php echo htmlspecialchars($h_name); ?>

                                                                            <?php if ($is_current_display): ?>

                                                                                <span class="ml-1.5 text-[9px] font-black uppercase text-purple-600 bg-purple-100 border border-purple-200 px-1.5 py-0.5 rounded tracking-wide">Current</span>

                                                                            <?php endif; ?>

                                                                        </td>

                                                                        <td class="py-2.5 px-3 text-slate-500 font-medium">

                                                                            <?php echo $date_range ? htmlspecialchars($date_range) : '-'; ?>

                                                                        </td>

                                                                        <td class="py-2.5 px-3 text-center font-bold text-slate-600"><?php echo $h_pkg['total_sessions']; ?></td>

                                                                        <td class="py-2.5 px-3 text-center font-bold text-blue-600"><?php echo $h_pkg['completed_sessions']; ?></td>

                                                                        <td class="py-2.5 px-3 text-center font-bold <?php echo $h_is_done ? 'text-red-500' : 'text-green-600'; ?>"><?php echo $h_pkg['remaining_sessions']; ?></td>

                                                                        <td class="py-2.5 px-3 text-right">

                                                                            <?php if ($h_is_done): ?>

                                                                                <span class="inline-block px-2 py-0.5 text-[10px] font-extrabold text-slate-500 bg-slate-100 rounded uppercase tracking-wider">Expired</span>

                                                                            <?php else: ?>

                                                                                <span class="inline-block px-2 py-0.5 text-[10px] font-extrabold text-green-700 bg-green-100 rounded uppercase tracking-wider">Active</span>

                                                                            <?php endif; ?>

                                                                        </td>

                                                                    </tr>

                                                                <?php endforeach; ?>

                                                            </tbody>

                                                        </table>

                                                    </div>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>



                <?php if ($intern_count > 0 || !empty($batch_counts)): ?>

                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl mb-8">

                        <div class="flex items-center justify-between border-b border-white/50 pb-4 mb-4">

                            <div class="flex items-center gap-3">

                                <div

                                    class="w-8 h-8 bg-blue-50 text-blue-600 rounded-lg flex items-center justify-center text-sm shadow-sm border border-blue-100">

                                    🎓</div>

                                <h2 class="text-sm font-black uppercase tracking-widest text-[#0a192f]">Intern Clusters</h2>

                            </div>

                        </div>



                        <div class="flex flex-wrap gap-4" id="intern-batch-list-container">

                            <?php if (empty($batch_counts)): ?>

                                <div class="w-full text-center py-4 text-slate-400 text-sm italic">No intern clusters found for this

                                    month.</div>

                            <?php else: ?>

                                <?php foreach ($batch_counts as $bn => $cnt):

                                    $pct = min(100, ($cnt / $cap_per_batch) * 100);

                                    $color = $cnt >= $cap_per_batch ? 'text-red-500' : ($cnt > 40 ? 'text-amber-500' : 'text-blue-600');

                                    ?>

                                    <div

                                        class="bg-white/60 border border-white/50 rounded-xl p-4 shadow-sm min-w-[160px] flex-1 md:flex-none">

                                        <div class="flex justify-between items-center mb-2">

                                            <span class="text-[10px] font-black text-slate-400 uppercase tracking-wider">Cluster

                                                <?php echo (int) $bn; ?></span>

                                            <span

                                                class="text-[10px] font-bold <?php echo $color; ?>"><?php echo (int) $cnt; ?>/<?php echo $cap_per_batch; ?></span>

                                        </div>

                                        <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">

                                            <div class="h-full bg-blue-500 rounded-full" style="width: <?php echo $pct; ?>%"></div>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>



                <div class="mb-4">

                    <div class="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1">

                        <button type="button" id="frontdeskTabWalkinsBtn" data-tab="walkins"

                            class="frontdesk-tab-btn px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider bg-[#005af5] text-white shadow-sm">

                            Recent Walk-ins & Registrations

                            <span id="walkinsUrgentTabBadge"

                                class="<?php echo $registrations_urgent_count > 0 ? 'inline-flex' : 'hidden'; ?> ml-2 items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold"><?php echo (int) $registrations_urgent_count; ?></span>

                        </button>

                        <button type="button" id="frontdeskTabGroupsBtn" data-tab="groups"

                            class="frontdesk-tab-btn px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider text-slate-600 hover:text-[#005af5] hover:bg-white/80 transition">

                            Group Sessions

                        </button>

                        <button type="button" id="frontdeskTabRescheduleBtn" data-tab="reschedule"

                            class="frontdesk-tab-btn px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider text-slate-600 hover:text-[#005af5] hover:bg-white/80 transition">

                            Reschedule

                        </button>

                    </div>

                </div>



                <div id="frontdeskWalkinsPanel"

                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">

                    <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">

                        <div class="flex items-center gap-4">

                            <h2 class="text-lg font-bold text-[#0a192f]">Recent Walk-ins & Registrations</h2>

                            <div class="relative group">

                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">

                                    <svg class="h-4 w-4 text-slate-400 group-focus-within:text-[#005af5] transition-colors"

                                        fill="none" viewBox="0 0 24 24" stroke="currentColor">

                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"

                                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />

                                    </svg>

                                </div>

                                <input type="text" id="walkinSearchInput" placeholder="Search by name, phone or category..."

                                    class="pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all w-64 md:w-80"

                                    onkeyup="filterWalkinTable()">

                            </div>

                        </div>



                    </div>



                    <div class="frontdesk-walkins-scroll custom-scrollbar">

                        <table class="w-full text-left border-collapse">

                            <thead>

                                <tr

                                    class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">

                                    <th class="p-4 font-medium">Name</th>

                                    <th class="p-4 font-medium">Category</th>

                                    <th class="p-4 font-medium">Purpose/Sport</th>

                                    <th class="p-4 font-medium">Contact</th>

                                    <th class="p-4 font-medium">Date Registered</th>

                                    <th class="p-4 font-medium">Day & Slot</th>

                                    <th class="p-4 font-medium">Referred to</th>

                                    <th class="p-4 font-medium">Notes & Remarks</th>

                                    <th class="p-4 font-medium text-right">Action</th>

                                </tr>

                            </thead>

                            <tbody class="divide-y divide-white/50 text-sm">

                                <?php

                                if ($recent_regs && $recent_regs->num_rows > 0) {

                                    while ($row = $recent_regs->fetch_assoc()) {



                                        // Set badge colors based on category

                                        $badge = "bg-blue-500/10 text-slate-600 border-gray-500/50";

                                        if ($row['category'] == 'athlete')

                                            $badge = "bg-blue-500/20 text-blue-400 border-blue-500/50";

                                        if ($row['category'] == 'special_athlete')

                                            $badge = "bg-purple-500/20 text-purple-400 border-purple-500/50";

                                        if ($row['category'] == 'intern')

                                            $badge = "bg-yellow-500/20 text-yellow-400 border-yellow-500/50";

                                        if ($row['category'] == 'visitor')

                                            $badge = "bg-green-500/20 text-green-400 border-green-500/50";

                                        if ($row['category'] == 'existing_registration' || $row['category'] == 'existing')

                                            $badge = "bg-teal-500/20 text-teal-400 border-teal-500/50";



                                        // Determine what to show in the "Purpose" column

                                        $purpose = (string) ($row['visit_purpose'] ?? '');

                                        if (($row['category'] == 'athlete' || $row['category'] == 'special_athlete') && !empty($row['sport_type'])) {

                                            $purpose = (string) ($row['sport_type'] ?? '') . " - " . (string) ($row['visit_purpose'] ?? '');

                                        }



                                        // Format Category text

                                        $display_category = ucwords(str_replace('_', ' ', $row['category']));



                                        $has_counsellor = isset($row['counsellor_staff_id']) && (int) $row['counsellor_staff_id'] > 0;

                                        $is_allotted = in_array(strtolower(trim((string) ($row['appointment_status'] ?? ''))), ['allotted', 'extended'], true);

                                        $is_unattended = empty($row['counselling_completed']) && !$has_counsellor && !$is_allotted;

                                        $selected_appt_ts = registration_selected_appointment_ts($row['preferred_date'] ?? '', $row['preferred_time_slot'] ?? '');

                                        $reg_ts = strtotime($row['reg_date'] ?? '');



                                        $wait_mins = 0;

                                        if ($is_unattended) {

                                            if ($selected_appt_ts !== null) {

                                                if ($now_ts_for_urgency > $selected_appt_ts)

                                                    $wait_mins = (int) floor(($now_ts_for_urgency - $selected_appt_ts) / 60);

                                            } else {

                                                if ($reg_ts && $now_ts_for_urgency > $reg_ts)

                                                    $wait_mins = (int) floor(($now_ts_for_urgency - $reg_ts) / 60);

                                            }

                                        }



                                        $is_urgent = $is_unattended && $wait_mins > 10;

                                        $row_classes = "walkin-reg-row hover:bg-white/80 transition";

                                        if ($is_urgent) {

                                            $row_classes .= " urgent-glow";

                                        }

                                        echo "<tr class='" . $row_classes . "' id='row-" . (int) $row['id'] . "' data-unattended='" . ($is_unattended ? "1" : "0") . "' data-selected-appt-ts='" . ($selected_appt_ts !== null ? (int) $selected_appt_ts : "") . "' data-reg-ts='" . ($reg_ts !== false ? (int) $reg_ts : "") . "'>";

                                        $is_vip_recent = !empty($recent_reg_vip_map[(int) $row['id']]);

                                        echo "<td class='p-4 font-bold text-[#0a192f]'>";

                                        echo "<a href='javascript:void(0)' onclick='openRegistrationDetailsModal(" . (int) $row['id'] . ")' class='hover:text-blue-600 transition'>" . htmlspecialchars($row['full_name'] ?? '') . "</a>";

                                        if ($is_vip_recent) {

                                            echo " <span title='VIP' class='inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 border border-amber-300 text-[10px] font-black uppercase tracking-wider align-middle'>👑 VIP</span>";

                                        }

                                        echo "<div class='walkin-wait-label mt-1 " . ($is_urgent ? "" : "hidden") . " text-[11px] font-semibold text-red-700'></div>";

                                        echo "</td>";

                                        echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium border " . $badge . "'>" . $display_category . "</span></td>";

                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($purpose) . "</td>";

                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($row['phone'] ?? '') . "</td>";

                                        echo "<td class='p-4 text-slate-500'>" . date('M j, Y g:i A', strtotime($row['reg_date'])) . "</td>";



                                        $pref_date = $row['preferred_date'] ?? null;

                                        $pref_slot = $row['preferred_time_slot'] ?? '';

                                        $day_slot = '—';

                                        if ($pref_date && $pref_date !== '0000-00-00') {

                                            $day_name = date('l', strtotime($pref_date));

                                            $day_slot = $day_name . ($pref_slot ? ' · ' . htmlspecialchars($pref_slot) : '');

                                        } elseif ($pref_slot !== '') {

                                            $day_slot = htmlspecialchars($pref_slot);

                                        }

                                        echo "<td class='p-4 text-slate-600'>" . $day_slot . "</td>";



                                        $referred_to = $row['referred_to_department'] ?? '';

                                        echo "<td class='p-4'><span class='text-cyan-300 font-medium'>" . htmlspecialchars($referred_to ?: '—') . "</span></td>";

                                        $notes_btn_class = !empty($row['counselling_completed']) ? 'bg-green-600 hover:bg-green-500 border-green-600' : 'bg-red-600 hover:bg-red-500 border-red-600';

                                        echo "<td class='p-4'><div class='flex flex-col gap-1.5 max-w-[190px]'>";

                                        if (!empty($row['counselling_notes_summary'])) {

                                            $parsed_note = patient_package_parse_summary_note($row['counselling_notes_summary']);

                                            echo "<div class='flex flex-col gap-1.5 mb-1'>";



                                            // Breakdown Badges

                                            if (!empty($parsed_note['breakdown'])) {

                                                echo "<div class='flex flex-wrap gap-1'>";

                                                foreach ($parsed_note['breakdown'] as $b) {

                                                    $b_lower = strtolower($b);

                                                    $b_color = "bg-slate-100 text-slate-600 border-slate-200";

                                                    if (stripos($b_lower, 'physio') !== false)

                                                        $b_color = "bg-blue-50 text-blue-600 border-blue-200";

                                                    elseif (stripos($b_lower, 's&c') !== false || stripos($b_lower, 'conditioning') !== false)

                                                        $b_color = "bg-indigo-50 text-indigo-600 border-indigo-200";

                                                    elseif (stripos($b_lower, 'psych') !== false)

                                                        $b_color = "bg-purple-50 text-purple-600 border-purple-200";



                                                    echo "<span class='inline-block px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-tight border " . $b_color . "'>" . htmlspecialchars($b) . "</span>";

                                                }

                                                echo "</div>";

                                            }

                                            echo "</div>";

                                        }

                                        echo "<button type='button' onclick='openNotesModal(" . (int) $row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'] ?? '')) . ")' class='inline-block " . $notes_btn_class . " text-white px-3 py-2 rounded border text-xs transition shadow-sm w-full text-center'>Notes</button>";

                                        echo "</div></td>";

                                        // $s_count calculation kept just in case it is needed conceptually later, but we aren't echoing the column.

                                        $s_count = (int) ($row['session_count'] ?? 1);

                                        echo "<td class='p-4 text-right'>";



                                        // Row actions based on status

                                        $allotted_dept = (int) ($row['allotted_department_id'] ?? 0);

                                        $allotted_staff = (int) ($row['allotted_staff_id'] ?? 0);

                                        $appt_status = strtolower(trim((string) ($row['appointment_status'] ?? '')));

                                        $appt_date = trim((string) ($row['appointment_date'] ?? ''));

                                        $appt_time = trim((string) ($row['appointment_time'] ?? ''));

                                        $has_initial_booking = (

                                            $allotted_dept > 0

                                            || $allotted_staff > 0

                                            || $is_allotted

                                            || ($appt_date !== '' && $appt_date !== '0000-00-00')

                                            || ($appt_time !== '' && $appt_time !== '00:00:00')

                                        );

                                        $default_book_again_dept = trim((string) ($row['specialist_department_name'] ?? ''));

                                        if ($default_book_again_dept === '') {

                                            $default_book_again_dept = trim((string) ($row['referred_to_department'] ?? ''));

                                        }

                                        if ($default_book_again_dept === '' && $allotted_dept > 0) {

                                            foreach ($dept_options as $dd) {

                                                if ((int) ($dd['id'] ?? 0) === $allotted_dept) {

                                                    $default_book_again_dept = trim((string) ($dd['name'] ?? ''));

                                                    break;

                                                }

                                            }

                                        }

                                        if ($has_initial_booking) {

                                            $assigned_spec_name = trim((string) ($row['specialist_name'] ?? ''));

                                            echo "<button type='button' onclick='openBookAgainModal(" . (int) $row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'] ?? '')) . ", " . json_encode($default_book_again_dept) . ", " . (int) $allotted_staff . ", " . json_encode($assigned_spec_name) . ")' class='inline-block bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white px-4 py-2 rounded-lg text-xs font-bold transition shadow-md hover:shadow-lg mr-2'>Book Again</button>";

                                        } elseif (!empty($row['counselling_completed'])) {

                                            $has_payment = registration_payment_completed_for_billing($row['amount_paid'] ?? null);

                                            if (!$has_payment) {

                                                echo "<a href='billing.php?pay=" . (int) $row['id'] . "' class='inline-block bg-green-600 hover:bg-green-500 text-white px-3 py-2 rounded border border-green-600 text-xs transition shadow font-medium mr-2'>Proceed to pay</a>";

                                            } else {

                                                echo "<span class='inline-block bg-slate-100 text-slate-500 focus:outline-none px-3 py-2 rounded border border-slate-200 text-xs shadow-sm font-medium mr-2'>Payment completed</span>";

                                            }

                                        } else {

                                            if ($has_counsellor) {

                                                echo "<span class='inline-block bg-indigo-100 text-indigo-700 px-3 py-2 rounded border border-indigo-200 text-xs font-semibold mr-2'>With Counsellor</span>";

                                            } else {

                                                echo "<button type='button' onclick='openCounsellorModal(" . (int) $row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'] ?? '')) . ")' class='inline-block bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 text-white px-4 py-2 rounded-lg text-xs font-bold transition shadow-md hover:shadow-lg mr-2'>Assign for counselling</button>";

                                                echo "<button type='button' onclick='openExpressBypassModal(" . (int) $row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'] ?? '')) . ")' class='inline-block bg-gradient-to-r from-cyan-500 to-blue-500 hover:from-cyan-600 hover:to-blue-600 text-white px-4 py-2 rounded-lg text-xs font-bold transition shadow-md hover:shadow-lg' title='Same-day direct assignment'>Express Booking</button>";

                                            }

                                        }

                                        echo "</td>";

                                        echo "</tr>";

                                    }

                                } else {

                                    echo "<tr><td colspan='9' class='p-8 text-center text-slate-500'>No walk-ins or registrations (excluding interns). View <a href='interns.php' class='text-yellow-400 hover:underline'>Interns</a> for intern listings.</td></tr>";

                                }

                                ?>

                            </tbody>

                        </table>

                    </div>

                </div>



                <!-- Group Session Booking (Frontdesk) -->

                <div id="frontdeskGroupsPanel"

                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden mt-6 hidden">

                    <div class="p-6 border-b border-white/50">

                        <h2 class="text-lg font-bold text-[#0a192f]">👥 Group Session Booking</h2>

                        <p class="text-xs text-slate-500 mt-1">Search and select multiple people, then pick a department, specialist, date and time slot to book them all into the same group session at once — just like a specialist booking their own group session.</p>

                    </div>

                    <div class="p-6 space-y-6">

                        <div id="groupBookMsg" class="hidden rounded-xl px-4 py-3 text-sm font-medium whitespace-pre-line"></div>

                        <div id="groupPersonSearchContainer">

                            <label for="groupClientSearch" class="block text-sm font-semibold text-slate-600 mb-2">People</label>

                            <input type="text" id="groupClientSearch" autocomplete="off" placeholder="Type name (min. 2 characters)…"

                                class="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm">

                            <ul id="groupClientResults" class="mt-2 border border-slate-200 rounded-xl bg-white shadow-lg max-h-48 overflow-y-auto hidden"></ul>

                            <div id="groupMembersList" class="flex flex-wrap gap-2 min-h-[2.5rem] p-3 mt-3 bg-slate-50 border border-slate-200 rounded-xl">

                                <span id="groupNoMembersPlaceholder" class="text-slate-400 text-xs self-center">No people selected yet. Search and select above.</span>

                            </div>

                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                            <div>

                                <label for="groupDepartment" class="block text-sm font-semibold text-slate-600 mb-2">Department</label>

                                <select id="groupDepartment" class="w-full border border-slate-200 rounded-xl px-4 py-3 focus:border-blue-500 outline-none shadow-sm">

                                    <option value="">— Select department —</option>

                                    <?php foreach ($dept_options as $dd): ?>

                                        <?php $dd_name = trim((string) ($dd['name'] ?? '')); ?>

                                        <?php if ($dd_name === '' || strtolower($dd_name) === 'it support') continue; ?>

                                        <option value="<?php echo (int) $dd['id']; ?>" data-name="<?php echo htmlspecialchars($dd_name, ENT_QUOTES, 'UTF-8'); ?>">

                                            <?php echo htmlspecialchars($dd_name); ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div>

                                <label for="groupDate" class="block text-sm font-semibold text-slate-600 mb-2">Date</label>

                                <input type="date" id="groupDate" min="<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>"

                                    class="w-full border border-slate-200 rounded-xl px-4 py-3 focus:border-blue-500 outline-none shadow-sm">

                            </div>

                        </div>

                        <div class="flex items-center gap-2">

                            <input type="checkbox" id="groupUnlockSlots" class="rounded border-slate-300 text-blue-600">

                            <label for="groupUnlockSlots" class="text-sm text-slate-600">Unlock closed/past same-day slots</label>

                        </div>

                        <div>

                            <label class="block text-sm font-semibold text-slate-600 mb-2">Specialist</label>

                            <div id="groupSpecialistsWrap" class="flex flex-wrap gap-2 min-h-[3rem]"></div>

                            <p id="groupSpecialistsHint" class="text-slate-500 text-sm mt-2">Choose department and date to load available specialists.</p>

                        </div>

                        <div>

                            <label class="block text-sm font-semibold text-slate-600 mb-2">Time slot</label>

                            <div id="groupSlotsWrap" class="flex flex-wrap gap-2 min-h-[3rem]"></div>

                            <p id="groupSlotsHint" class="text-slate-500 text-sm mt-2">Choose a specialist to load available slots.</p>

                        </div>

                        <div>

                            <label for="groupSelectedTime" class="block text-sm font-semibold text-slate-600 mb-2">Start Time (editable)</label>

                            <input type="time" id="groupSelectedTime"

                                class="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm bg-white">

                        </div>

                        <button type="button" id="groupBookSubmitBtn" disabled

                            class="w-full py-3 rounded-xl bg-[#005af5] hover:bg-blue-600 text-white font-bold shadow-md transition disabled:opacity-50 disabled:cursor-not-allowed">

                            Book Group Session

                        </button>

                    </div>

                    <div class="p-6 border-t border-white/50">

                        <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">Recent Group Sessions</h3>

                        <div class="space-y-3">

                            <?php if ($group_sessions && $group_sessions->num_rows > 0): ?>

                                <?php while ($gs = $group_sessions->fetch_assoc()): ?>

                                    <?php

                                    $gs_name = (string) ($gs['group_name'] ?? '');

                                    $gs_date = (string) ($gs['scheduled_date'] ?? '');

                                    $athlete_names = (string) ($gs['athlete_names'] ?? '');

                                    $athlete_count = (int) ($gs['athlete_count'] ?? 0);

                                    $spec_name = (string) ($gs['specialist_name'] ?? '');

                                    if (mb_strlen($athlete_names) > 90) $athlete_names = mb_substr($athlete_names, 0, 90) . '…';

                                    ?>

                                    <div class="p-4 rounded-xl border border-white/50 bg-white/60 backdrop-blur-sm flex flex-col md:flex-row md:items-center md:justify-between gap-2">

                                        <div>

                                            <p class="text-[#0a192f] font-bold text-sm"><?php echo htmlspecialchars($gs_name); ?></p>

                                            <p class="text-slate-500 text-xs mt-0.5">Date: <?php echo htmlspecialchars($gs_date); ?> · Athletes: <?php echo (int) $athlete_count; ?> · <?php echo htmlspecialchars($athlete_names); ?></p>

                                        </div>

                                        <div>

                                            <?php if (!empty($gs['assigned_staff_id'])): ?>

                                                <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 text-xs font-semibold">✅ <?php echo htmlspecialchars($spec_name ?: 'Assigned'); ?></span>

                                            <?php else: ?>

                                                <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-700 text-xs font-semibold">Not booked</span>

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <div class="p-6 text-center text-slate-500 text-sm bg-slate-50 rounded-lg border border-white/50">No group sessions yet.</div>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>



                <!-- Reschedule queue (Front desk) -->

                <div id="frontdeskReschedulePanel"

                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden mt-6 hidden">

                    <div class="p-6 border-b border-white/50">

                        <h2 class="text-lg font-bold text-[#0a192f]">🕒 Reschedule Queue</h2>

                        <p class="text-xs text-slate-500 mt-1">Athletes who missed their slots or were marked

                            &quot;Late&quot; or &quot;Stopped&quot; by specialists.</p>

                    </div>

                    <div class="overflow-x-auto">

                        <table class="w-full text-left border-collapse">

                            <thead>

                                <tr

                                    class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">

                                    <th class="p-4 font-medium">Athlete Name</th>

                                    <th class="p-4 font-medium">Original Slot</th>

                                    <th class="p-4 font-medium">Reason / Status</th>

                                    <th class="p-4 font-medium text-right">Action</th>

                                </tr>

                            </thead>

                            <tbody class="divide-y divide-white/50 text-sm">

                                <?php if (!empty($reschedule_queue_rows)): ?>

                                    <?php foreach ($reschedule_queue_rows as $rq): ?>

                                        <?php

                                        $rq_reg = (int) ($rq['reg_id'] ?? 0);

                                        $rq_name = (string) ($rq['full_name'] ?? '');

                                        $rq_date = trim((string) ($rq['original_appointment_date'] ?? ''));

                                        $rq_time = trim((string) ($rq['original_appointment_time'] ?? ''));

                                        $slot_line1 = '—';

                                        $slot_line2 = '';

                                        if ($rq_date !== '' && $rq_date !== '0000-00-00') {

                                            $tsd = strtotime($rq_date);

                                            if ($tsd) {

                                                $slot_line1 = date('M j, Y', $tsd);

                                            }

                                        }

                                        if ($rq_time !== '') {

                                            $t2 = $rq_time;

                                            if (strlen($t2) === 5) {

                                                $t2 .= ':00';

                                            }

                                            $base = ($rq_date !== '' && $rq_date !== '0000-00-00') ? ($rq_date . ' ' . $t2) : ('2000-01-01 ' . $t2);

                                            $tst = strtotime($base);

                                            if ($tst) {

                                                $endt = $tst + 3600;

                                                $slot_line2 = date('g:i A', $tst) . ' – ' . date('g:i A', $endt);

                                            }

                                        }

                                        if ($slot_line1 === '—' && $slot_line2 === '' && $rq_time === '') {

                                            $slot_line1 = 'Not on file';

                                        }

                                        $rq_reason = (string) ($rq['reason'] ?? '');

                                        $badge_class = 'bg-red-100 text-red-700 border border-red-200';

                                        $badge_label = 'Late Arrival';

                                        if ($rq_reason === 'session_stopped') {

                                            $badge_class = 'bg-orange-100 text-orange-700 border border-orange-200';

                                            $badge_label = 'Session Stopped';

                                        }

                                        ?>

                                        <tr class="hover:bg-red-50/20 transition" id="reschedule-row-<?php echo (int) $rq_reg; ?>">

                                            <td class="p-4">

                                                <div class="font-bold text-[#0a192f]"><?php echo htmlspecialchars($rq_name); ?>

                                                </div>

                                                <div class="text-xs text-slate-400">ID: #<?php echo $rq_reg; ?></div>

                                            </td>

                                            <td class="p-4 text-slate-600">

                                                <?php echo htmlspecialchars($slot_line1); ?>

                                                <?php if ($slot_line2 !== ''): ?>

                                                    <br><span class="text-xs"><?php echo htmlspecialchars($slot_line2); ?></span>

                                                <?php endif; ?>

                                            </td>

                                            <td class="p-4">

                                                <span

                                                    class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-wide <?php echo $badge_class; ?>"><?php echo htmlspecialchars($badge_label); ?></span>

                                            </td>

                                            <td class="p-4 text-right">

                                                <div class="inline-flex items-center gap-2">

                                                    <?php

                                                    $staff_id = (int) ($rq['allotted_staff_id'] ?? 0);

                                                    $today_str = date('Y-m-d');

                                                    $default_res_date = $rq_date;

                                                    if ($default_res_date === '' || $default_res_date === '0000-00-00')

                                                        $default_res_date = $today_str;

                                                    if ($default_res_date < $today_str)

                                                        $default_res_date = $today_str;

                                                    $default_time_5 = '';

                                                    if ($rq_time !== '' && $rq_time !== '00:00:00') {

                                                        $default_time_5 = substr($rq_time, 0, 5);

                                                    }

                                                    ?>

                                                    <?php if ($staff_id > 0): ?>

                                                        <button type="button"

                                                            class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs font-bold shadow-sm transition"

                                                            onclick='openQuickRescheduleModal(

                                                        <?php echo (int) $rq_reg; ?>,

                                                        <?php echo (int) $staff_id; ?>,

                                                        <?php echo json_encode($default_res_date); ?>,

                                                        <?php echo json_encode($default_time_5); ?>,

                                                        <?php echo json_encode($rq_name); ?>,

                                                        <?php echo json_encode($badge_label); ?>

                                                    )'>

                                                            Reschedule

                                                        </button>

                                                    <?php else: ?>

                                                        <button type="button"

                                                            class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs font-bold shadow-sm transition"

                                                            onclick='openScheduleModal(<?php echo (int) $rq_reg; ?>, <?php echo json_encode($rq_name); ?>)'>

                                                            Reschedule

                                                        </button>

                                                    <?php endif; ?>

                                                    <?php if ($can_revoke_stopped_session && $rq_reason === 'session_stopped'): ?>

                                                        <button type="button"

                                                            class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg text-xs font-bold shadow-sm transition"

                                                            onclick="revokeStoppedSession(<?php echo (int) $rq_reg; ?>, this)">

                                                            Revoke Stop

                                                        </button>

                                                    <?php endif; ?>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="4" class="p-12 text-center text-slate-400 italic">No pending reschedules

                                            found.</td>

                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="p-4 bg-slate-50/80 border-t border-white/50">

                        <p class="text-[10px] text-slate-400 flex items-center gap-1">

                            <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"

                                aria-hidden="true">

                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"

                                    d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>

                            </svg>

                            Click <strong>Reschedule</strong> to pick a new date and time slot, then confirm.

                        </p>

                    </div>

                </div>



                <!-- Quick Reschedule Modal -->

                <div id="quickRescheduleModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true"

                    aria-label="Quick reschedule">

                    <div class="flex min-h-full items-center justify-center p-4">

                        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeQuickRescheduleModal()">

                        </div>

                        <div

                            class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-md max-h-[90vh] overflow-hidden flex flex-col">

                            <div class="p-6 border-b border-white/50">

                                <h3 class="text-xl font-bold">🕒 Reschedule Athlete</h3>

                                <p id="quickRescheduleAthleteName" class="text-slate-500 text-sm mt-1">—</p>

                                <p id="quickRescheduleReason" class="text-slate-500 text-xs mt-2">—</p>

                            </div>

                            <div class="p-6 space-y-4 overflow-y-auto flex-1">

                                <div class="space-y-1">

                                    <label class="block text-sm font-medium text-slate-500">New date</label>

                                    <input type="date" id="quickResDate"

                                        class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none" />

                                </div>

                                <div class="space-y-2">

                                    <div class="flex items-center justify-between mb-1">

                                        <label class="block text-sm font-medium text-slate-500">Available time slots</label>

                                        <label

                                            class="flex items-center gap-2 text-[10px] font-bold text-slate-500 cursor-pointer hover:text-blue-500 transition">

                                            <input type="checkbox" id="quickResUnlock" onchange="loadQuickResSlots()"

                                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                            Unlock Previous Slots

                                        </label>

                                    </div>

                                    <div id="quickResSlots"

                                        class="max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-white/60 p-3">

                                        <p class="text-xs text-slate-500">Pick a date to load slots.</p>

                                    </div>

                                </div>

                            </div>

                            <div class="p-6 border-t border-white/50 flex justify-end gap-2">

                                <button type="button" onclick="closeQuickRescheduleModal()"

                                    class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Cancel</button>

                                <button type="button" id="quickResConfirm" onclick="confirmQuickReschedule()" disabled

                                    class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">

                                    Confirm

                                </button>

                            </div>

                        </div>

                    </div>

                </div>








            </div>
            <!-- /#dashboardMainArea -->

            <!-- Registration Details Full Screen Window -->
            <div id="registrationDetailsModal" class="absolute inset-0 z-30 hidden overflow-y-auto bg-gradient-to-br from-[#f8fafc] via-[#edf3f8] to-[#e0eaf5] p-4 md:p-6 lg:p-8 custom-scrollbar" aria-modal="true">
                <div class="max-w-7xl mx-auto bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 md:p-8 flex flex-col min-h-full">
                    <!-- Top Bar -->
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-6 gap-4">
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="closeRegistrationDetailsModal()"
                                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition shadow-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                                Back to Dashboard
                            </button>
                            <h3 class="text-xl md:text-2xl font-bold leading-6 text-[#0a192f]" id="regDetailsTitle">
                                Registration Details
                            </h3>
                        </div>
                        <button type="button" onclick="closeRegistrationDetailsModal()"
                            class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center transition"
                            title="Close">
                            <span class="sr-only">Close</span>
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Dynamic Details Content -->
                    <div id="regDetailsContent" class="space-y-6 flex-1">
                        <div class="animate-pulse flex space-y-4 flex-col">
                            <div class="h-4 bg-slate-200 rounded w-3/4"></div>
                            <div class="h-4 bg-slate-200 rounded"></div>
                            <div class="h-4 bg-slate-200 rounded w-5/6"></div>
                        </div>
                    </div>

                    <!-- Custom Package Fields Container -->
                    <div id="customPackageFields" class="hidden mt-4 p-4 bg-slate-100 rounded-xl border border-slate-200 space-y-3">
                        <h5 class="text-xs font-black text-slate-500 uppercase tracking-wider">Custom Package Options</h5>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                            <div>
                                <label class="block text-xs font-bold text-slate-500 mb-1">Package Name</label>
                                <input type="text" id="customPkgName" class="w-full rounded-lg border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold" placeholder="e.g. Special Rehab Package">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 mb-1">Total Number of Sessions</label>
                                <input type="number" id="customPkgSessions" class="w-full rounded-lg border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold" value="10" min="1">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 mb-1">Total Number of Months</label>
                                <select id="customPkgMonths" class="w-full rounded-lg border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                    <?php for ($m = 1; $m <= 12; $m++): ?>
                                        <option value="<?php echo $m; ?>"><?php echo $m; ?> Month<?php echo $m > 1 ? 's' : ''; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 mb-1">Package Start Date</label>
                                <input type="date" id="customPkgStartDate" class="w-full rounded-lg border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 mb-1">Package Amount (Rs.)</label>
                                <input type="number" id="customPkgAmount" step="0.01" class="w-full rounded-lg border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold" placeholder="e.g. 5000">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-slate-500 mb-1">Assign Specialist (Credits revenue to specialist)</label>
                                <select id="customPkgStaffId" class="w-full rounded-lg border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                    <option value="">— Select Specialist —</option>
                                    <?php foreach ($all_active_specialists as $sp): ?>
                                        <option value="<?php echo (int)$sp['staff_id']; ?>">
                                            <?php echo htmlspecialchars($sp['full_name'] . (!empty($sp['dept_names']) ? ' (' . $sp['dept_names'] . ')' : '')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="text-xs text-slate-500 font-medium">
                            Package End Month/Date: <span id="customPkgEndDateLabel" class="font-bold text-slate-700">—</span>
                        </div>
                    </div>

                    <!-- Footer Actions Section -->
                    <div class="mt-8 pt-6 border-t border-slate-200 flex flex-col md:flex-row md:items-start justify-between gap-4">
                        <div class="flex-1 w-full space-y-3">
                            <div class="flex flex-col sm:flex-row items-center gap-2">
                                <select id="assignPackageSelect"
                                    class="block w-full rounded-lg border-0 py-2 px-3 text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm">
                                    <option value="">— Select Package —</option>
                                    <?php foreach ($all_packages as $pkg): ?>
                                        <?php
                                            $pkg_sessions = 0;
                                            if (!empty($pkg['duration_info'])) {
                                                $pkg_sessions = patient_package_extract_sessions($pkg['duration_info']);
                                            }
                                            $pkg_price = number_format((float)($pkg['price'] ?? 0), 0);
                                            $pkg_label = htmlspecialchars($pkg['display_name'] ?? $pkg['name']);
                                            if ($pkg['name'] !== 'custom_package') {
                                                $pkg_label .= ' — ' . $pkg_sessions . ' Sessions — Rs.' . $pkg_price;
                                            }
                                        ?>
                                        <option value="<?php echo (int) $pkg['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($pkg['name']); ?>"
                                            data-sessions="<?php echo $pkg_sessions; ?>"
                                            data-price="<?php echo (float)($pkg['price'] ?? 0); ?>"
                                            data-duration="<?php echo htmlspecialchars($pkg['duration_info'] ?? ''); ?>">
                                            <?php echo $pkg_label; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" onclick="assignPackageFromDetails()"
                                    class="inline-flex w-full justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 sm:w-auto transition whitespace-nowrap">
                                    Assign Package
                                </button>
                            </div>

                            <div id="packageConfigFields" class="hidden p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
                                <h5 class="text-xs font-black text-slate-500 uppercase tracking-wider">Package Configuration</h5>
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Sessions Start Date</label>
                                        <input type="date" id="pkgCfgStartDate" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Duration (Months)</label>
                                        <select id="pkgCfgMonths" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                                <option value="<?php echo $m; ?>"><?php echo $m; ?> Month<?php echo $m > 1 ? 's' : ''; ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Discount (%)</label>
                                        <input type="number" id="pkgCfgDiscount" min="0" max="100" step="0.01" value="0" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold" placeholder="0">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Total Sessions</label>
                                        <input type="number" id="pkgCfgSessions" min="1" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Base Amount (Rs.)</label>
                                        <input type="number" id="pkgCfgBaseAmount" step="0.01" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold bg-slate-100" readonly>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Final Amount (Rs.) <span class="text-green-600">Auto</span></label>
                                        <input type="number" id="pkgCfgFinalAmount" step="0.01" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-bold text-green-700">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-xs font-bold text-slate-500 mb-1">Assign Specialist (Credits revenue to specialist)</label>
                                        <select id="pkgCfgStaffId" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                            <option value="">— Select Specialist —</option>
                                            <?php foreach ($all_active_specialists as $sp): ?>
                                                <option value="<?php echo (int)$sp['staff_id']; ?>">
                                                    <?php echo htmlspecialchars($sp['full_name'] . (!empty($sp['dept_names']) ? ' (' . $sp['dept_names'] . ')' : '')); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <div class="text-xs text-slate-500 font-medium mt-1">
                                            Package End Date: <span id="pkgCfgEndDateLabel" class="font-bold text-slate-700">—</span>
                                        </div>
                                    </div>
                                    <div class="sm:col-span-2 flex items-center gap-4 pt-1 border-t border-slate-200 mt-1">
                                        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                                            <input type="checkbox" id="pkgCfgOptInstallment" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                            Opt for Installments?
                                        </label>
                                        <div id="pkgCfgInstallmentWrap" class="hidden flex items-center gap-2">
                                            <label class="text-xs font-bold text-slate-500 whitespace-nowrap">No. of Installments:</label>
                                            <input type="number" id="pkgCfgTotalInstallments" min="2" max="24" value="3" class="w-20 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 outline-none focus:ring-2 focus:ring-blue-500 text-xs font-semibold">
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" id="pkgCfgEditId" value="0">
                            </div>
                        </div>

                        <div class="flex items-center gap-3 shrink-0">
                            <button type="button" id="markVipBtn" onclick="toggleVipStatus()"
                                class="inline-flex justify-center rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm transition bg-amber-500 hover:bg-amber-600">
                                Mark as VIP
                            </button>
                            <button type="button" onclick="closeRegistrationDetailsModal()"
                                class="inline-flex justify-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 transition">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.relative flex-1 min-h-0 overflow-hidden -->

        <div id="scheduleModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">

            <div class="flex min-h-full items-center justify-center p-4">

                <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeScheduleModal()"></div>

                <div

                    class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">

                    <div class="p-6 border-b border-white/50">

                        <h3 class="text-xl font-bold">Schedule appointment</h3>

                        <p id="scheduleRegName" class="text-slate-500 text-sm mt-1"></p>

                        <div id="schedulePackageBadge"

                            class="mt-2 hidden text-xs text-cyan-300 bg-cyan-900/30 border border-cyan-500/50 rounded-lg px-3 py-2">

                        </div>

                    </div>

                    <!-- Appointment Type Tabs -->
                    <div class="px-6 pt-3 pb-0 border-b border-slate-200 bg-slate-50/50">
                        <div class="flex gap-2">
                            <button type="button" id="tabScheduleRegular" onclick="switchScheduleTab('regular')"
                                class="pb-2.5 px-3.5 text-xs uppercase tracking-wider font-extrabold border-b-2 border-blue-600 text-blue-600 transition flex items-center gap-1.5">
                                <span>🏢</span> Regular Appointments
                            </button>
                            <button type="button" id="tabScheduleVideoCall" onclick="switchScheduleTab('video_call')"
                                class="pb-2.5 px-3.5 text-xs uppercase tracking-wider font-extrabold border-b-2 border-transparent text-slate-500 hover:text-blue-600 transition flex items-center gap-1.5">
                                <span>📹</span> Video Call Appointments
                            </button>
                        </div>
                    </div>

                    <div class="p-6 space-y-4">
                        <!-- Regular Appointments Tab Content -->
                        <div id="scheduleRegularSection" class="space-y-4">

                        <div>

                            <label class="block text-sm font-medium text-slate-500 mb-2">Select Department</label>

                            <select id="scheduleDepartment"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">

                                <option value="">— Choose department —</option>

                                <option value="Specialists">Specialists</option>

                                <option value="Physiotherapy">Physiotherapy</option>

                                <option value="Biomechanics">Biomechanics</option>

                                <option value="S and C">S and C</option>

                                <option value="Physiology">Physiology</option>

                                <option value="Psychology">Psychology</option>

                                <option value="Nutrition">Nutrition</option>

                            </select>

                        </div>

                        <div id="allocateToDeptSection" class="hidden border-t border-white/50 pt-4 mt-4">

                            <p class="text-slate-500 text-sm mb-2">Or send to department queue for HOD to assign to a

                                specialist:</p>

                            <button type="button" id="allocateToDeptBtn"

                                class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white transition">Allocate

                                to department only</button>

                        </div>

                        <div id="scheduleDateTimeSection" class="hidden space-y-3">

                            <label class="block text-sm font-medium text-slate-500 mb-1">Appointment date</label>

                            <input type="date" id="schedulePreferredDate"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">

                            <label class="block text-sm font-medium text-slate-500 mb-1">Appointment time</label>

                            <input type="time" id="schedulePreferredTime"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                step="300">

                        </div>

                        <div id="inOfficeSection" class="hidden">

                            <label class="block text-sm font-medium text-slate-500 mb-2">Specialists in office and

                                available for chosen slot (click to select)</label>

                            <div id="inOfficeList"

                                class="space-y-2 max-h-40 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 border border-slate-200 shadow-inner">

                            </div>

                            <p id="inOfficeNone" class="text-slate-500 text-sm mt-2 hidden">No one in office in this

                                department for the chosen date/time, or pick date & time above.</p>

                        </div>

                        <div id="dateTimeSection" class="hidden">

                            <label class="block text-sm font-medium text-slate-500 mb-2">Date</label>

                            <input type="date" id="scheduleDate"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none mb-3" />

                            <div class="flex items-center justify-between mb-2">

                                <label class="block text-sm font-medium text-slate-500">Time slot</label>

                                <label

                                    class="flex items-center gap-2 text-[10px] font-bold text-slate-500 cursor-pointer hover:text-blue-500 transition">

                                    <input type="checkbox" id="scheduleUnlock" onchange="loadScheduleSlots()"

                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                    Unlock Previous Slots

                                </label>

                            </div>

                            <div id="scheduleSlots" class="flex flex-wrap gap-2"></div>

                            <p id="slotsNone" class="text-slate-500 text-sm hidden">No slots available. Pick another

                                date.</p>

                        </div>

                    </div>
                        <!-- Video Call Appointments Tab Content -->
                        <div id="scheduleVideoSection" class="space-y-4 hidden">
                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Select Department</label>
                                <select id="scheduleVideoDept" onchange="onScheduleVideoDeptChange()"
                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                                    <option value="">— All / Any Department —</option>
                                    <option value="Specialists">Specialists</option>
                                    <option value="Physiotherapy">Physiotherapy</option>
                                    <option value="Biomechanics">Biomechanics</option>
                                    <option value="S and C">S and C</option>
                                    <option value="Physiology">Physiology</option>
                                    <option value="Psychology">Psychology</option>
                                    <option value="Nutrition">Nutrition</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Select Specialist <span class="text-red-500">*</span></label>
                                <select id="scheduleVideoStaff" onchange="loadScheduleVideoSlots()"
                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                                    <option value="">— Choose Specialist —</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Appointment Date <span class="text-red-500">*</span></label>
                                <input type="date" id="scheduleVideoDate" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>"
                                    onchange="loadScheduleVideoSlots()"
                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Available Video Call Slots</label>
                                <div id="scheduleVideoSlots" class="flex flex-wrap gap-2 max-h-48 overflow-y-auto rounded-lg border border-slate-300 p-2.5 bg-slate-50 shadow-inner">
                                    <p class="text-xs text-slate-400 p-2">Select a specialist and date to view available video call slots.</p>
                                </div>
                                <p id="scheduleVideoSlotsNone" class="text-slate-500 text-xs mt-2 hidden">No video call slots configured or available for this specialist on the selected date.</p>
                            </div>

                            <div id="scheduleVideoPreviewWrap" class="hidden p-4 rounded-xl bg-blue-50/70 border border-blue-200 space-y-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Selected Video Slot</span>
                                    <span id="scheduleVideoPlatformBadge" class="px-2 py-0.5 rounded text-xs font-bold bg-blue-100 text-blue-700">Google Meet</span>
                                </div>
                                <div class="text-sm font-bold text-slate-800" id="scheduleVideoTimeLabel">10:00 AM - 10:30 AM</div>
                                <div class="text-xs font-semibold text-indigo-700 flex items-center gap-1.5" id="scheduleVideoHostWrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200">👑 Meeting Host:</span>
                                    <span id="scheduleVideoHostLabel" class="font-bold">Specialist</span>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-600 mb-1">Athlete Email for Meeting Link <span class="text-red-500">*</span></label>
                                    <input type="email" id="scheduleVideoEmail" placeholder="athlete@example.com"
                                        class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                                    <p class="text-[11px] text-slate-500 mt-1">The Google Meet meeting link will be automatically sent to this address.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-6 border-t border-white/50 flex justify-end gap-2">

                        <button type="button" onclick="closeScheduleModal()"

                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Cancel</button>

                        <button type="button" id="bookBtn" onclick="bookAppointment()" disabled

                            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">Book</button>

                    </div>

                </div>

            </div>

        </div>



        <div id="expressBypassModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">

            <div class="flex min-h-full items-center justify-center p-4">

                <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeExpressBypassModal()"></div>

                <div

                    class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">

                    <div class="p-6 border-b border-white/50">

                        <h3 class="text-xl font-bold">Same-Day Walk-In Assignment</h3>

                        <p id="expressRegName" class="text-slate-500 text-sm mt-1"></p>

                        <div class="mt-4 p-3 bg-amber-50 border border-amber-200 rounded-lg">

                            <p class="text-[11px] text-amber-800 leading-relaxed">

                                <strong>Disclaimer:</strong> Use this Appointment Booking Module only to book

                                appointments for people who have not yet been assigned to a specialist or in case of an

                                emergency.

                            </p>

                            <p class="text-[11px] text-amber-800 leading-relaxed mt-2">

                                <strong>Note:</strong> By making use of this module to book appointement , you are

                                assigning a specialist to the person without HOD intervention.

                            </p>

                        </div>

                    </div>

                    <div class="p-6 space-y-4">

                        <div class="flex gap-2 border-b border-slate-200">

                            <button type="button" id="expressTabInfoBtn"

                                class="px-3 py-2 text-sm font-semibold border-b-2 border-blue-600 text-blue-700">Book

                                Appointment</button>

                        </div>

                        <div id="expressTabInfo" class="space-y-3">

                            <input type="hidden" id="expressDate">

                            <input type="hidden" id="expressSpecialistName">

                            <div class="flex items-center justify-between">

                                <label class="block text-sm font-medium text-slate-500 mb-1">Select department</label>

                                <label

                                    class="flex items-center gap-2 text-[10px] font-bold text-slate-500 cursor-pointer hover:text-blue-500 transition">

                                    <input type="checkbox" id="expressUnlock" onchange="toggleExpressUnlockSlots()"

                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                    Unlock Previous Slots

                                </label>

                            </div>

                            <div>

                                <select id="expressDepartment"

                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                    onchange="onExpressDepartmentChange()">

                                    <option value="">— Choose department —</option>

                                    <?php foreach ($dept_durations as $dname => $dur): ?>

                                        <option value="<?php echo htmlspecialchars($dname); ?>">

                                            <?php echo htmlspecialchars($dname); ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div>

                                <label class="block text-sm font-medium text-slate-500 mb-1">Select time slot</label>

                                <div id="expressTimeSlots"

                                    class="grid grid-cols-4 gap-2 max-h-40 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 shadow-inner">

                                    <div class="col-span-4 text-center text-slate-400 text-[10px] py-4">Please select a

                                        department to see slots</div>

                                </div>

                                <div class="mt-2">

                                    <label

                                        class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Confirm/Edit

                                        Start Time</label>

                                    <input type="time" id="expressTime"

                                        class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                        onchange="onExpressTimeChange();">

                                </div>

                            </div>

                            <div>

                                <label class="block text-sm font-medium text-slate-500 mb-1">Available

                                    specialists</label>

                                <div id="expressSpecialists"

                                    class="space-y-2 max-h-40 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 shadow-inner">

                                </div>

                                <p id="expressSpecialistsNone" class="text-slate-500 text-sm mt-2 hidden">No available

                                    specialists for this department and time slot.</p>

                            </div>

                        </div>

                    </div>

                    <div class="p-6 border-t border-white/50 flex justify-end gap-2">

                        <button type="button" onclick="closeExpressBypassModal()"

                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Cancel</button>

                        <button type="button" id="expressAssignBtn" onclick="submitExpressBypass()" disabled

                            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">Book

                            Appointment</button>

                    </div>

                </div>

            </div>

        </div>



        <div id="counsellorModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">

            <div class="flex min-h-full items-center justify-center p-4">

                <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeCounsellorModal()"></div>

                <div

                    class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">

                    <div class="p-6 border-b border-white/50">

                        <h3 class="text-xl font-bold">Assign for counselling</h3>

                        <p id="counsellorRegName" class="text-slate-500 text-sm mt-1"></p>

                    </div>

                    <div class="p-6 space-y-4 overflow-y-auto flex-1">

                        <div>

                            <label class="block text-sm font-medium text-slate-500 mb-1">Counselling date</label>

                            <input type="date" id="counsellorDate"

                                class="w-full max-w-xs bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-indigo-500 outline-none">

                        </div>

                        <div>

                            <label class="block text-sm font-medium text-slate-500 mb-2">Select specialist

                                (counsellor)</label>

                            <select id="counsellorStaffId"

                                class="w-full max-w-md bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-indigo-500 outline-none">

                                <option value="">— Choose specialist —</option>

                            </select>

                            <p id="counsellorListHint" class="text-slate-500 text-xs mt-2">Only specialists marked

                                <strong>In Office</strong> today are listed.

                            </p>

                            <p id="counsellorListNone" class="text-amber-400/90 text-xs mt-2 hidden">No specialists in

                                office today.</p>

                        </div>

                        <div id="counsellorSlotSection" class="hidden">

                            <label class="block text-sm font-medium text-slate-500 mb-2">Time slot <span

                                    class="text-red-400">*</span></label>

                            <label class="flex items-center gap-2 mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg cursor-pointer">

                                <input type="checkbox" id="counsellorUnlockPreviousSlots"

                                    class="w-4 h-4 rounded border-amber-300 text-amber-600 focus:ring-amber-500" />

                                <span class="text-sm font-medium text-amber-800">Unlock Previous Slots</span>

                            </label>

                            <div id="counsellorSlotGrid"

                                class="grid grid-cols-3 gap-3 max-h-56 overflow-y-auto rounded-lg border border-slate-300 p-3 bg-slate-50 border border-slate-200 shadow-inner">

                            </div>

                            <p id="counsellorSlotNone" class="text-slate-500 text-sm mt-2 hidden">No available slots for

                                this date. Past and already booked slots are hidden.</p>

                            <p class="text-slate-500 text-xs mt-2">30-minute slots, 5-min break. For today, only slots

                                after the current time are shown.</p>

                        </div>

                    </div>

                    <div class="p-6 border-t border-white/50 flex justify-end gap-2">

                        <button type="button" onclick="closeCounsellorModal()"

                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Cancel</button>

                        <button type="button" id="assignCounsellorBtn" onclick="assignCounsellor()"

                            class="px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-500 transition disabled:opacity-50 disabled:cursor-not-allowed"

                            disabled>Assign</button>

                    </div>

                </div>

            </div>

        </div>



        <div id="notesModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">

            <div class="flex min-h-full items-center justify-center p-4">

                <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeNotesModal()"></div>

                <div

                    class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">

                    <div class="p-6 border-b border-white/50 flex justify-between items-center">

                        <div>

                            <h3 class="text-xl font-bold">Counselling notes</h3>

                            <p id="notesModalRegName" class="text-slate-500 text-sm mt-1"></p>

                        </div>

                        <button type="button" onclick="closeNotesModal()"

                            class="text-slate-500 hover:text-white p-1 rounded">✕</button>

                    </div>

                    <div id="notesModalContent" class="p-6 overflow-y-auto flex-1">

                        <p class="text-slate-500">Loading…</p>

                    </div>

                    <div class="p-4 border-t border-white/50">

                        <button type="button" onclick="closeNotesModal()"

                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Close</button>

                    </div>

                </div>

            </div>

        </div>



        <div id="bookAgainModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">

            <div class="flex min-h-full items-center justify-center p-4">

                <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeBookAgainModal()"></div>

                <div

                    class="relative bg-white/80 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">

                    <div class="p-6 border-b border-white/50">

                        <h3 class="text-xl font-bold">Book Again</h3>

                        <p id="bookAgainRegName" class="text-slate-500 text-sm mt-1"></p>

                    </div>

                    <!-- Appointment Type Tabs -->
                    <div class="px-6 pt-3 pb-0 border-b border-slate-200 bg-slate-50/50">
                        <div class="flex gap-2">
                            <button type="button" id="tabBookAgainRegular" onclick="switchBookAgainTab('regular')"
                                class="pb-2.5 px-3.5 text-xs uppercase tracking-wider font-extrabold border-b-2 border-blue-600 text-blue-600 transition flex items-center gap-1.5">
                                <span>🏢</span> Regular Appointments
                            </button>
                            <button type="button" id="tabBookAgainVideoCall" onclick="switchBookAgainTab('video_call')"
                                class="pb-2.5 px-3.5 text-xs uppercase tracking-wider font-extrabold border-b-2 border-transparent text-slate-500 hover:text-blue-600 transition flex items-center gap-1.5">
                                <span>📹</span> Video Call Appointments
                            </button>
                        </div>
                    </div>

                    <div class="p-6 space-y-4">
                        <!-- Regular Book Again Section -->
                        <div id="bookAgainRegularSection" class="space-y-4">

                        <div>

                            <label class="block text-sm font-medium text-slate-500 mb-2">Department</label>

                            <select id="bookAgainDepartment"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                onchange="onBookAgainDepartmentChange()">

                                <option value="">— Choose department —</option>

                                <?php foreach ($dept_options as $d): ?>

                                    <option value="<?php echo htmlspecialchars($d['name'], ENT_QUOTES); ?>"

                                        data-department-id="<?php echo (int) ($d['id'] ?? 0); ?>">

                                        <?php echo htmlspecialchars($d['name']); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div>

                            <label class="block text-sm font-medium text-slate-500 mb-2">Assigned specialist</label>

                            <input type="text" id="bookAgainAssignedSpecialist"

                                class="w-full bg-slate-100 border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm outline-none"

                                readonly>

                            <p id="bookAgainAssignedHint" class="text-slate-500 text-xs mt-2">HOD-assigned specialist is

                                required before booking.</p>

                            <div id="bookAgainSpecialistStatus"

                                class="hidden mt-2 p-2 rounded-lg text-[10px] font-bold bg-red-50 text-red-600 border border-red-200">

                                Assigned specialist is absent today

                            </div>

                        </div>

                        <div id="bookAgainAltSection" class="hidden">

                            <label class="block text-sm font-medium text-slate-500 mb-2">Select alternative specialist

                                (In Office)</label>

                            <select id="bookAgainAltSpecialist"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                onchange="updateBookAgainStaffId()">

                                <option value="">— Choose specialist —</option>

                            </select>

                        </div>

                        <div class="flex items-center justify-between">

                            <label class="block text-sm font-medium text-slate-500 mb-2">Date</label>

                            <label

                                class="flex items-center gap-2 text-[10px] font-bold text-slate-500 cursor-pointer hover:text-blue-500 transition">

                                <input type="checkbox" id="bookAgainUnlock" onchange="onBookAgainDateChange()"

                                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                Unlock Previous Slots

                            </label>

                        </div>

                        <div>

                            <input type="date" id="bookAgainDate"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                onchange="onBookAgainDateChange()">

                        </div>

                        <div>

                            <label class="block text-sm font-medium text-slate-500 mb-2">Time slots</label>

                            <div id="bookAgainSlots"

                                class="flex flex-wrap gap-2 max-h-48 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 shadow-inner">

                            </div>

                            <p id="bookAgainSlotsNone" class="text-slate-500 text-sm mt-2 hidden">No available slots for

                                selected date.</p>

                        </div>

                        <div>

                            <label

                                class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Confirm/Edit

                                Start Time</label>

                            <input type="time" id="bookAgainTime"

                                class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"

                                onchange="onBookAgainTimeChange();">

                        </div>

                    </div>
                        <!-- Video Call Book Again Section -->
                        <div id="bookAgainVideoSection" class="space-y-4 hidden">
                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Department</label>
                                <select id="bookAgainVideoDept" onchange="onBookAgainVideoDeptChange()"
                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                                    <option value="">— All / Any Department —</option>
                                    <?php foreach ($dept_options as $d): ?>
                                        <option value="<?php echo htmlspecialchars($d['name'], ENT_QUOTES); ?>" data-department-id="<?php echo (int) ($d['id'] ?? 0); ?>">
                                            <?php echo htmlspecialchars($d['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Specialist <span class="text-red-500">*</span></label>
                                <select id="bookAgainVideoStaff" onchange="loadBookAgainVideoSlots()"
                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                                    <option value="">— Choose Specialist —</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Date <span class="text-red-500">*</span></label>
                                <input type="date" id="bookAgainVideoDate" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>"
                                    onchange="loadBookAgainVideoSlots()"
                                    class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-500 mb-2">Available Video Call Slots</label>
                                <div id="bookAgainVideoSlots" class="flex flex-wrap gap-2 max-h-48 overflow-y-auto rounded-lg border border-slate-300 p-2.5 bg-slate-50 shadow-inner">
                                    <p class="text-xs text-slate-400 p-2">Select specialist and date to view available slots.</p>
                                </div>
                                <p id="bookAgainVideoSlotsNone" class="text-slate-500 text-xs mt-2 hidden">No available video call slots for the selected date.</p>
                            </div>

                            <div id="bookAgainVideoPreviewWrap" class="hidden p-4 rounded-xl bg-blue-50/70 border border-blue-200 space-y-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Selected Video Slot</span>
                                    <span id="bookAgainVideoPlatformBadge" class="px-2 py-0.5 rounded text-xs font-bold bg-blue-100 text-blue-700">Google Meet</span>
                                </div>
                                <div class="text-sm font-bold text-slate-800" id="bookAgainVideoTimeLabel">10:00 AM - 10:30 AM</div>
                                <div class="text-xs font-semibold text-indigo-700 flex items-center gap-1.5" id="bookAgainVideoHostWrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200">👑 Meeting Host:</span>
                                    <span id="bookAgainVideoHostLabel" class="font-bold">Specialist</span>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-600 mb-1">Athlete Email for Meeting Link <span class="text-red-500">*</span></label>
                                    <input type="email" id="bookAgainVideoEmail" placeholder="athlete@example.com"
                                        class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-[#0a192f] shadow-sm focus:border-blue-500 outline-none">
                                    <p class="text-[11px] text-slate-500 mt-1">The meeting link will be emailed to this address.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-6 border-t border-white/50 flex justify-end gap-2">

                        <button type="button" onclick="closeBookAgainModal()"

                            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Cancel</button>

                        <button type="button" id="bookAgainBtn" onclick="submitBookAgain()" disabled

                            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">Book

                            Appointment</button>

                    </div>

                </div>

                <script>

                    var canBackdate = <?php echo json_encode(in_array($active_role, ['Admin', 'Frontdesk', 'Front Desk', 'Admin/Frontdesk', 'Admin / Front Desk', 'Super Admin', 'Director'], true)); ?>;

                    const deptDurations = <?php echo json_encode($dept_durations); ?>;

                    const deptIdsByName = <?php echo json_encode(array_column($dept_options, 'id', 'name')); ?>;

                    // --- Group Session Booking (Frontdesk): search & select multiple people, then book
                    // them all into one department/specialist/date/slot — mirrors how a specialist books
                    // their own group session on specialist_book_appointment.php.
                    (function () {
                        var groupSearchTimer = null;
                        var groupSearchInput = document.getElementById('groupClientSearch');
                        if (!groupSearchInput) return; // panel not present for this role

                        var groupResultsEl = document.getElementById('groupClientResults');
                        var groupDeptEl = document.getElementById('groupDepartment');
                        var groupDateEl = document.getElementById('groupDate');
                        var groupUnlockEl = document.getElementById('groupUnlockSlots');
                        var groupSpecialistsWrap = document.getElementById('groupSpecialistsWrap');
                        var groupSpecialistsHint = document.getElementById('groupSpecialistsHint');
                        var groupSlotsWrap = document.getElementById('groupSlotsWrap');
                        var groupSlotsHint = document.getElementById('groupSlotsHint');
                        var groupTimeEl = document.getElementById('groupSelectedTime');
                        var groupSubmitBtn = document.getElementById('groupBookSubmitBtn');
                        var groupMsgEl = document.getElementById('groupBookMsg');

                        var groupMembers = [];
                        var groupSelectedStaffId = 0;
                        var groupSelectedStaffName = '';
                        var groupLoadedSlots = [];

                        function gParseTimeToMinutes(timeStr) {
                            if (!timeStr) return 0;
                            var ampmMatch = timeStr.match(/^(\d+):(\d+)\s*(AM|PM)$/i);
                            if (ampmMatch) {
                                var hours = parseInt(ampmMatch[1], 10);
                                var minutes = parseInt(ampmMatch[2], 10);
                                var ampm = ampmMatch[3].toUpperCase();
                                if (ampm === 'PM' && hours < 12) hours += 12;
                                if (ampm === 'AM' && hours === 12) hours = 0;
                                return hours * 60 + minutes;
                            }
                            var hmMatch = timeStr.match(/^(\d+):(\d+)/);
                            if (hmMatch) return parseInt(hmMatch[1], 10) * 60 + parseInt(hmMatch[2], 10);
                            return 0;
                        }

                        function gMinutesToHHMM(mins) {
                            var h = Math.floor(mins / 60) % 24;
                            var m = mins % 60;
                            return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
                        }

                        function gMinutesToAP(mins) {
                            var h = Math.floor(mins / 60) % 24;
                            var m = mins % 60;
                            var ampm = h >= 12 ? 'PM' : 'AM';
                            var displayH = h % 12;
                            if (displayH === 0) displayH = 12;
                            return displayH + ':' + (m < 10 ? '0' : '') + m + ' ' + ampm;
                        }

                        function gShiftSlots(anchorIndex, newStartMins) {
                            if (!groupLoadedSlots || groupLoadedSlots.length === 0) return;
                            var anchorSlot = groupLoadedSlots[anchorIndex];
                            anchorSlot.startMins = newStartMins;
                            anchorSlot.endMins = newStartMins + anchorSlot.duration;
                            for (var j = anchorIndex + 1; j < groupLoadedSlots.length; j++) {
                                var prevSlot = groupLoadedSlots[j - 1];
                                var currSlot = groupLoadedSlots[j];
                                var gap = currSlot.originalStartMins - prevSlot.originalEndMins;
                                currSlot.startMins = prevSlot.endMins + gap;
                                currSlot.endMins = currSlot.startMins + currSlot.duration;
                            }
                            groupSlotsWrap.querySelectorAll('.g-slot-btn').forEach(function (btn) {
                                var idx = parseInt(btn.dataset.index, 10);
                                var slot = groupLoadedSlots[idx];
                                if (slot) {
                                    btn.dataset.time = gMinutesToHHMM(slot.startMins);
                                    btn.textContent = gMinutesToAP(slot.startMins) + ' - ' + gMinutesToAP(slot.endMins);
                                }
                            });
                        }

                        function showGroupMsg(text, ok) {
                            groupMsgEl.textContent = text;
                            groupMsgEl.className = 'rounded-xl px-4 py-3 text-sm font-medium whitespace-pre-line ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
                            groupMsgEl.classList.remove('hidden');
                        }

                        function renderGroupMembers() {
                            var listEl = document.getElementById('groupMembersList');
                            var placeholder = document.getElementById('groupNoMembersPlaceholder');
                            if (!listEl) return;
                            listEl.querySelectorAll('.g-member-badge').forEach(function (el) { el.remove(); });
                            if (groupMembers.length === 0) {
                                if (placeholder) placeholder.classList.remove('hidden');
                                return;
                            }
                            if (placeholder) placeholder.classList.add('hidden');
                            groupMembers.forEach(function (m) {
                                var badge = document.createElement('span');
                                badge.className = 'g-member-badge inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold';
                                badge.textContent = m.name;
                                var removeBtn = document.createElement('button');
                                removeBtn.type = 'button';
                                removeBtn.className = 'text-blue-400 hover:text-blue-600 focus:outline-none ml-1';
                                removeBtn.textContent = '✕';
                                removeBtn.addEventListener('click', function () {
                                    groupMembers = groupMembers.filter(function (x) { return x.id !== m.id; });
                                    renderGroupMembers();
                                    updateGroupSubmitState();
                                });
                                badge.appendChild(removeBtn);
                                listEl.appendChild(badge);
                            });
                        }

                        function updateGroupSubmitState() {
                            groupSubmitBtn.disabled = !(groupMembers.length > 0 && groupDeptEl.value && groupSelectedStaffId > 0 && groupDateEl.value && groupTimeEl.value);
                        }

                        groupSearchInput.addEventListener('input', function () {
                            var q = groupSearchInput.value.trim();
                            if (q.length < 2) {
                                groupResultsEl.classList.add('hidden');
                                groupResultsEl.innerHTML = '';
                                return;
                            }
                            clearTimeout(groupSearchTimer);
                            groupSearchTimer = setTimeout(function () {
                                fetch('api_frontdesk_bookable_clients.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                                    .then(function (r) { return r.json(); })
                                    .then(function (d) {
                                        groupResultsEl.innerHTML = '';
                                        var list = d.clients || [];
                                        if (!list.length) {
                                            groupResultsEl.classList.add('hidden');
                                            return;
                                        }
                                        list.forEach(function (c) {
                                            var li = document.createElement('li');
                                            li.className = 'px-4 py-2.5 hover:bg-blue-50 cursor-pointer text-sm border-b border-slate-100 last:border-0';
                                            var label = c.full_name + (c.category ? ' (' + c.category + ')' : '');
                                            li.textContent = label;
                                            li.addEventListener('click', function () {
                                                var exists = groupMembers.some(function (m) { return m.id === c.id; });
                                                if (!exists) {
                                                    groupMembers.push({ id: c.id, name: c.full_name });
                                                    renderGroupMembers();
                                                }
                                                groupSearchInput.value = '';
                                                groupResultsEl.classList.add('hidden');
                                                updateGroupSubmitState();
                                            });
                                            groupResultsEl.appendChild(li);
                                        });
                                        groupResultsEl.classList.remove('hidden');
                                    });
                            }, 280);
                        });

                        function clearGroupSpecialists() {
                            groupSpecialistsWrap.innerHTML = '';
                            groupSelectedStaffId = 0;
                            groupSelectedStaffName = '';
                            updateGroupSubmitState();
                        }

                        function clearGroupSlots() {
                            groupSlotsWrap.innerHTML = '';
                            groupTimeEl.value = '';
                            groupLoadedSlots = [];
                            updateGroupSubmitState();
                        }

                        function loadGroupSpecialists() {
                            clearGroupSpecialists();
                            clearGroupSlots();
                            var deptOpt = groupDeptEl.options[groupDeptEl.selectedIndex];
                            var deptName = deptOpt ? (deptOpt.getAttribute('data-name') || '') : '';
                            var deptId = groupDeptEl.value;
                            var date = groupDateEl.value;
                            if (!deptName || !date) {
                                groupSpecialistsHint.textContent = 'Choose department and date to load available specialists.';
                                return;
                            }
                            groupSpecialistsHint.textContent = 'Loading specialists…';
                            // Intentionally does NOT pass include_all/unlock here: a specialist who hasn't
                            // marked themselves In Office today must never be bookable, regardless of the
                            // "unlock closed/past slots" checkbox (that only affects slot timing, below).
                            var url = 'get_in_office_specialists.php?department_id=' + encodeURIComponent(deptId)
                                + '&department=' + encodeURIComponent(deptName)
                                + '&date=' + encodeURIComponent(date);
                            fetch(url, { credentials: 'same-origin' })
                                .then(function (r) { return r.json(); })
                                .then(function (d) {
                                    var list = (d && d.specialists) || [];
                                    if (!d || !d.ok || !list.length) {
                                        groupSpecialistsHint.textContent = 'No specialists are marked In Office for this department right now.';
                                        return;
                                    }
                                    groupSpecialistsHint.textContent = 'Select a specialist:';
                                    list.forEach(function (s) {
                                        var btn = document.createElement('button');
                                        btn.type = 'button';
                                        btn.className = 'g-slot-btn px-3 py-2 rounded-lg border border-slate-300 text-sm font-semibold text-slate-600 hover:border-blue-500 hover:bg-blue-50 transition';
                                        btn.textContent = s.full_name;
                                        btn.addEventListener('click', function () {
                                            groupSpecialistsWrap.querySelectorAll('.g-slot-btn').forEach(function (b) {
                                                b.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                                b.classList.add('border-slate-300', 'text-slate-600');
                                            });
                                            btn.classList.remove('border-slate-300', 'text-slate-600');
                                            btn.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                            groupSelectedStaffId = s.staff_id;
                                            groupSelectedStaffName = s.full_name;
                                            loadGroupSlots();
                                        });
                                        groupSpecialistsWrap.appendChild(btn);
                                    });
                                })
                                .catch(function () { groupSpecialistsHint.textContent = 'Could not load specialists.'; });
                        }

                        function loadGroupSlots() {
                            clearGroupSlots();
                            var date = groupDateEl.value;
                            if (!date || groupSelectedStaffId <= 0) {
                                groupSlotsHint.textContent = 'Choose a specialist to load available slots.';
                                return;
                            }
                            groupSlotsHint.textContent = 'Loading slots…';
                            var unlock = groupUnlockEl.checked ? '1' : '0';
                            var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(String(groupSelectedStaffId))
                                + '&date=' + encodeURIComponent(date)
                                + '&override_same_day_deadline=' + unlock;
                            fetch(url, { credentials: 'same-origin' })
                                .then(function (r) { return r.json(); })
                                .then(function (d) {
                                    if (d && d.in_office_required) {
                                        groupSlotsHint.textContent = 'This specialist is not marked In Office. Check "Unlock" above to include them, or pick another date.';
                                        return;
                                    }
                                    var slots = (d && d.slots) || [];
                                    if (!slots.length) {
                                        groupSlotsHint.textContent = 'No slots available for this date. Try another date or unlock closed slots.';
                                        return;
                                    }
                                    groupSlotsHint.textContent = 'Select a time slot:';
                                    groupLoadedSlots = [];
                                    slots.forEach(function (s, index) {
                                        var parts = s.label.split('-');
                                        var startStr = parts[0].trim();
                                        var endStr = parts[1].trim();
                                        var startMins = gParseTimeToMinutes(startStr);
                                        var endMins = gParseTimeToMinutes(endStr);
                                        groupLoadedSlots.push({
                                            index: index,
                                            originalStartMins: startMins,
                                            originalEndMins: endMins,
                                            startMins: startMins,
                                            endMins: endMins,
                                            duration: endMins - startMins,
                                            time: s.time
                                        });
                                        var btn = document.createElement('button');
                                        btn.type = 'button';
                                        btn.className = 'g-slot-btn px-3 py-2 rounded-lg border border-slate-300 text-sm font-semibold text-slate-600 hover:border-blue-500 hover:bg-blue-50 transition';
                                        btn.textContent = s.label || s.time;
                                        btn.dataset.time = s.time;
                                        btn.dataset.index = index;
                                        btn.addEventListener('click', function () {
                                            groupSlotsWrap.querySelectorAll('.g-slot-btn').forEach(function (b) {
                                                b.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                                b.classList.add('border-slate-300', 'text-slate-600');
                                            });
                                            btn.classList.remove('border-slate-300', 'text-slate-600');
                                            btn.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                            groupTimeEl.value = btn.dataset.time.slice(0, 5);
                                            updateGroupSubmitState();
                                        });
                                        groupSlotsWrap.appendChild(btn);
                                    });
                                })
                                .catch(function () { groupSlotsHint.textContent = 'Could not load slots.'; });
                        }

                        groupTimeEl.addEventListener('input', function () {
                            var val = groupTimeEl.value;
                            if (!val) {
                                groupSlotsWrap.querySelectorAll('.g-slot-btn').forEach(function (btn) {
                                    btn.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                    btn.classList.add('border-slate-300', 'text-slate-600');
                                });
                                updateGroupSubmitState();
                                return;
                            }
                            var selectedBtn = groupSlotsWrap.querySelector('.g-slot-btn.border-blue-500');
                            var anchorIndex = 0;
                            if (selectedBtn && selectedBtn.dataset.index !== undefined) {
                                anchorIndex = parseInt(selectedBtn.dataset.index, 10);
                            } else {
                                var firstBtn = groupSlotsWrap.querySelector('.g-slot-btn');
                                if (firstBtn && firstBtn.dataset.index !== undefined) {
                                    firstBtn.classList.remove('border-slate-300', 'text-slate-600');
                                    firstBtn.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                    anchorIndex = parseInt(firstBtn.dataset.index, 10);
                                } else {
                                    updateGroupSubmitState();
                                    return;
                                }
                            }
                            var newStartMins = gParseTimeToMinutes(val);
                            gShiftSlots(anchorIndex, newStartMins);
                            groupSlotsWrap.querySelectorAll('.g-slot-btn').forEach(function (btn) {
                                var btnTime = btn.dataset.time;
                                if (btnTime === val || (btnTime && btnTime.slice(0, 5) === val)) {
                                    btn.classList.remove('border-slate-300', 'text-slate-600');
                                    btn.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                } else {
                                    btn.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800');
                                    btn.classList.add('border-slate-300', 'text-slate-600');
                                }
                            });
                            updateGroupSubmitState();
                        });

                        groupDeptEl.addEventListener('change', loadGroupSpecialists);
                        groupDateEl.addEventListener('change', loadGroupSpecialists);
                        groupUnlockEl.addEventListener('change', function () {
                            // Unlock only affects slot timing (below), never which specialists are listed,
                            // so just refresh the already-selected specialist's slots if one is chosen.
                            if (groupSelectedStaffId > 0) {
                                loadGroupSlots();
                            }
                        });

                        groupSubmitBtn.addEventListener('click', async function () {
                            if (groupSubmitBtn.disabled) return;
                            groupSubmitBtn.disabled = true;

                            var deptId = groupDeptEl.value;
                            var dateVal = groupDateEl.value;
                            var timeVal = groupTimeEl.value;
                            var unlockChecked = groupUnlockEl.checked;
                            var staffIdVal = groupSelectedStaffId;
                            var staffNameVal = groupSelectedStaffName;
                            var membersSnapshot = groupMembers.slice();

                            var groupName = 'Group Session - ' + dateVal + ' ' + timeVal;
                            showGroupMsg('Creating group session...', true);

                            var fdGroup = new FormData();
                            fdGroup.append('group_name', groupName);
                            fdGroup.append('scheduled_date', dateVal);
                            membersSnapshot.forEach(function (m) { fdGroup.append('athlete_ids[]', String(m.id)); });

                            var groupSessionId = 0;
                            try {
                                let r = await fetch('create_group_session.php', { method: 'POST', body: fdGroup, credentials: 'same-origin' });
                                let d = await r.json();
                                if (d.ok && d.group_session_id) {
                                    groupSessionId = parseInt(d.group_session_id, 10);
                                } else {
                                    showGroupMsg(d.message || 'Could not create group session.', false);
                                    groupSubmitBtn.disabled = false;
                                    return;
                                }
                            } catch (e) {
                                showGroupMsg('Network error creating group session. Please try again.', false);
                                groupSubmitBtn.disabled = false;
                                return;
                            }

                            var successCount = 0;
                            var errors = [];
                            for (var i = 0; i < membersSnapshot.length; i++) {
                                var member = membersSnapshot[i];
                                showGroupMsg('Booking session for ' + member.name + ' (' + (i + 1) + '/' + membersSnapshot.length + ')...', true);

                                var fd = new FormData();
                                fd.append('registration_id', String(member.id));
                                fd.append('staff_id', String(staffIdVal));
                                fd.append('department_id', deptId);
                                fd.append('appointment_date', dateVal);
                                fd.append('appointment_time', timeVal);
                                fd.append('allow_group_double_booking', '1');
                                fd.append('group_session_id', String(groupSessionId));
                                fd.append('group_name', groupName);
                                if (unlockChecked) fd.append('override_same_day_deadline', '1');

                                try {
                                    let r = await fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                                    let d = await r.json();
                                    if (d.ok) {
                                        successCount++;
                                    } else {
                                        errors.push(member.name + ': ' + (d.message || 'Failed'));
                                    }
                                } catch (e) {
                                    errors.push(member.name + ': Network error');
                                }
                            }

                            if (successCount === membersSnapshot.length) {
                                showGroupMsg('Successfully booked ' + successCount + ' group appointment(s) with ' + staffNameVal + '!', true);
                                groupMembers = [];
                                renderGroupMembers();
                                setTimeout(function () { window.location.reload(); }, 1500);
                            } else {
                                showGroupMsg('Booked ' + successCount + ' of ' + membersSnapshot.length + ' sessions.\n' + errors.join('\n'), false);
                                groupSubmitBtn.disabled = false;
                                updateGroupSubmitState();
                            }
                        });
                    })();




                    var scheduleRegId = 0;

                    var counsellorRegId = 0;

                    var scheduleStaffId = 0;

                    var scheduleStaffName = '';

                    var scheduleTime = '';

                    var schedulePackage = null;



                    // Schedule Appointment Functions

                    
                    // --- VIDEO CALL APPOINTMENTS SUPPORT (Front Desk) ---
                    var scheduleActiveTab = 'regular';
                    var selectedScheduleVideoSlot = null;
                    var bookAgainActiveTab = 'regular';
                    var selectedBookAgainVideoSlot = null;

                    function fetchAthleteEmailForModal(regId, targetInputId) {
                        if (!regId || regId <= 0) return;
                        var inp = document.getElementById(targetInputId);
                        if (!inp) return;
                        fetch('ajax_get_registration_details.php?registration_id=' + encodeURIComponent(regId))
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                if (d && d.success && d.registration && d.registration.email) {
                                    inp.value = d.registration.email;
                                }
                            })
                            .catch(function() {});
                    }

                    function switchScheduleTab(tab) {
                        scheduleActiveTab = tab;
                        var tabReg = document.getElementById('tabScheduleRegular');
                        var tabVid = document.getElementById('tabScheduleVideoCall');
                        var secReg = document.getElementById('scheduleRegularSection');
                        var secVid = document.getElementById('scheduleVideoSection');
                        var bookBtn = document.getElementById('bookBtn');

                        if (tab === 'video_call') {
                            if (tabVid) {
                                tabVid.classList.add('border-blue-600', 'text-blue-600');
                                tabVid.classList.remove('border-transparent', 'text-slate-500');
                            }
                            if (tabReg) {
                                tabReg.classList.remove('border-blue-600', 'text-blue-600');
                                tabReg.classList.add('border-transparent', 'text-slate-500');
                            }
                            if (secReg) secReg.classList.add('hidden');
                            if (secVid) secVid.classList.remove('hidden');

                            if (bookBtn) {
                                bookBtn.textContent = 'Book Video Call';
                                bookBtn.disabled = !selectedScheduleVideoSlot;
                            }

                            loadScheduleVideoSpecialists();
                            fetchAthleteEmailForModal(scheduleRegId, 'scheduleVideoEmail');
                        } else {
                            if (tabReg) {
                                tabReg.classList.add('border-blue-600', 'text-blue-600');
                                tabReg.classList.remove('border-transparent', 'text-slate-500');
                            }
                            if (tabVid) {
                                tabVid.classList.remove('border-blue-600', 'text-blue-600');
                                tabVid.classList.add('border-transparent', 'text-slate-500');
                            }
                            if (secReg) secReg.classList.remove('hidden');
                            if (secVid) secVid.classList.add('hidden');

                            if (bookBtn) bookBtn.textContent = 'Book';
                            if (typeof updateScheduleBookButtonState === 'function') updateScheduleBookButtonState();
                        }
                    }

                    function onScheduleVideoDeptChange() {
                        loadScheduleVideoSpecialists();
                    }

                    function loadScheduleVideoSpecialists() {
                        var dept = document.getElementById('scheduleVideoDept') ? document.getElementById('scheduleVideoDept').value : '';
                        var select = document.getElementById('scheduleVideoStaff');
                        if (!select) return;

                        var curVal = select.value;
                        select.innerHTML = '<option value="">Loading specialists...</option>';

                        var url = 'ajax_video_call_slots.php?action=get_specialists';
                        if (dept && dept !== 'Specialists') {
                            url += '&department_name=' + encodeURIComponent(dept);
                        }

                        fetch(url)
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                select.innerHTML = '<option value="">— Choose Specialist —</option>';
                                if (d.ok && d.specialists && d.specialists.length > 0) {
                                    d.specialists.forEach(function(s) {
                                        var opt = document.createElement('option');
                                        opt.value = s.staff_id;
                                        opt.textContent = s.full_name + (s.department_name ? ' (' + s.department_name + ')' : '');
                                        select.appendChild(opt);
                                    });
                                    if (curVal) select.value = curVal;
                                }
                                loadScheduleVideoSlots();
                            })
                            .catch(function() {
                                select.innerHTML = '<option value="">— Choose Specialist —</option>';
                            });
                    }

                    function loadScheduleVideoSlots() {
                        var staffSelect = document.getElementById('scheduleVideoStaff');
                        var staffId = staffSelect ? parseInt(staffSelect.value, 10) : 0;
                        var dateInput = document.getElementById('scheduleVideoDate');
                        var date = dateInput ? dateInput.value : '';
                        var container = document.getElementById('scheduleVideoSlots');
                        var noneP = document.getElementById('scheduleVideoSlotsNone');
                        var preview = document.getElementById('scheduleVideoPreviewWrap');
                        var bookBtn = document.getElementById('bookBtn');

                        selectedScheduleVideoSlot = null;
                        if (preview) preview.classList.add('hidden');
                        if (noneP) noneP.classList.add('hidden');
                        if (scheduleActiveTab === 'video_call' && bookBtn) bookBtn.disabled = true;

                        if (!container) return;

                        if (staffId <= 0 || !date) {
                            container.innerHTML = '<p class="text-xs text-slate-400 p-2">Select a specialist and date to view available video call slots.</p>';
                            return;
                        }

                        container.innerHTML = '<p class="text-xs text-slate-400 p-2">Loading available slots...</p>';

                        fetch('ajax_video_call_slots.php?action=get_available_slots&staff_id=' + staffId + '&date=' + encodeURIComponent(date))
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                container.innerHTML = '';
                                if (d.ok && d.slots && d.slots.length > 0) {
                                    d.slots.forEach(function(slot) {
                                        var btn = document.createElement('button');
                                        btn.type = 'button';
                                        btn.className = 'video-slot-pill px-3 py-2 rounded-lg border border-slate-300 hover:border-blue-500 hover:bg-blue-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition';
                                        
                                        var icon = (slot.platform && slot.platform.toLowerCase().indexOf('zoom') !== -1) ? '🟦' : '📹';
                                        btn.innerHTML = '<span>' + icon + '</span> <span>' + slot.formatted_time + '</span>';
                                        
                                        btn.onclick = function() {
                                            container.querySelectorAll('.video-slot-pill').forEach(function(b) {
                                                b.classList.remove('border-blue-600', 'bg-blue-100', 'text-blue-900', 'ring-2', 'ring-blue-300');
                                                b.classList.add('border-slate-300', 'text-slate-700');
                                            });
                                            this.classList.remove('border-slate-300', 'text-slate-700');
                                            this.classList.add('border-blue-600', 'bg-blue-100', 'text-blue-900', 'ring-2', 'ring-blue-300');
                                            
                                            selectedScheduleVideoSlot = slot;
                                            
                                            if (preview) {
                                                preview.classList.remove('hidden');
                                                document.getElementById('scheduleVideoPlatformBadge').textContent = slot.platform || 'Google Meet';
                                                document.getElementById('scheduleVideoTimeLabel').textContent = slot.formatted_time;
                                                var hostLbl = document.getElementById('scheduleVideoHostLabel');
                                                if (hostLbl) hostLbl.textContent = slot.specialist_name || 'Assigned Specialist';
                                            }
                                            if (bookBtn) bookBtn.disabled = false;
                                        };
                                        container.appendChild(btn);
                                    });
                                } else {
                                    if (noneP) noneP.classList.remove('hidden');
                                    container.innerHTML = '<p class="text-xs text-slate-400 p-2">No available video call slots found.</p>';
                                }
                            })
                            .catch(function(err) {
                                container.innerHTML = '<p class="text-xs text-red-400 p-2">Error loading slots.</p>';
                            });
                    }

                    // Book Again Video Call Support
                    function switchBookAgainTab(tab) {
                        bookAgainActiveTab = tab;
                        var tabReg = document.getElementById('tabBookAgainRegular');
                        var tabVid = document.getElementById('tabBookAgainVideoCall');
                        var secReg = document.getElementById('bookAgainRegularSection');
                        var secVid = document.getElementById('bookAgainVideoSection');
                        var bookBtn = document.getElementById('bookAgainBtn');

                        if (tab === 'video_call') {
                            if (tabVid) {
                                tabVid.classList.add('border-blue-600', 'text-blue-600');
                                tabVid.classList.remove('border-transparent', 'text-slate-500');
                            }
                            if (tabReg) {
                                tabReg.classList.remove('border-blue-600', 'text-blue-600');
                                tabReg.classList.add('border-transparent', 'text-slate-500');
                            }
                            if (secReg) secReg.classList.add('hidden');
                            if (secVid) secVid.classList.remove('hidden');

                            if (bookBtn) {
                                bookBtn.textContent = 'Book Video Call';
                                bookBtn.disabled = !selectedBookAgainVideoSlot;
                            }

                            loadBookAgainVideoSpecialists();
                            fetchAthleteEmailForModal(bookAgainRegId, 'bookAgainVideoEmail');
                        } else {
                            if (tabReg) {
                                tabReg.classList.add('border-blue-600', 'text-blue-600');
                                tabReg.classList.remove('border-transparent', 'text-slate-500');
                            }
                            if (tabVid) {
                                tabVid.classList.remove('border-blue-600', 'text-blue-600');
                                tabVid.classList.add('border-transparent', 'text-slate-500');
                            }
                            if (secReg) secReg.classList.remove('hidden');
                            if (secVid) secVid.classList.add('hidden');

                            if (bookBtn) {
                                bookBtn.textContent = 'Book Appointment';
                                var timeInput = document.getElementById('bookAgainTime');
                                bookBtn.disabled = !(timeInput && timeInput.value && bookAgainStaffId > 0);
                            }
                        }
                    }

                    function onBookAgainVideoDeptChange() {
                        loadBookAgainVideoSpecialists();
                    }

                    function loadBookAgainVideoSpecialists() {
                        var dept = document.getElementById('bookAgainVideoDept') ? document.getElementById('bookAgainVideoDept').value : '';
                        var select = document.getElementById('bookAgainVideoStaff');
                        if (!select) return;

                        var curVal = select.value;
                        select.innerHTML = '<option value="">Loading specialists...</option>';

                        var url = 'ajax_video_call_slots.php?action=get_specialists';
                        if (dept) {
                            url += '&department_name=' + encodeURIComponent(dept);
                        }

                        fetch(url)
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                select.innerHTML = '<option value="">— Choose Specialist —</option>';
                                if (d.ok && d.specialists && d.specialists.length > 0) {
                                    d.specialists.forEach(function(s) {
                                        var opt = document.createElement('option');
                                        opt.value = s.staff_id;
                                        opt.textContent = s.full_name + (s.department_name ? ' (' + s.department_name + ')' : '');
                                        select.appendChild(opt);
                                    });
                                    if (curVal) select.value = curVal;
                                    if (!curVal && bookAgainStaffId > 0) select.value = bookAgainStaffId;
                                }
                                loadBookAgainVideoSlots();
                            })
                            .catch(function() {
                                select.innerHTML = '<option value="">— Choose Specialist —</option>';
                            });
                    }

                    function loadBookAgainVideoSlots() {
                        var staffSelect = document.getElementById('bookAgainVideoStaff');
                        var staffId = staffSelect ? parseInt(staffSelect.value, 10) : 0;
                        var dateInput = document.getElementById('bookAgainVideoDate');
                        var date = dateInput ? dateInput.value : '';
                        var container = document.getElementById('bookAgainVideoSlots');
                        var noneP = document.getElementById('bookAgainVideoSlotsNone');
                        var preview = document.getElementById('bookAgainVideoPreviewWrap');
                        var bookBtn = document.getElementById('bookAgainBtn');

                        selectedBookAgainVideoSlot = null;
                        if (preview) preview.classList.add('hidden');
                        if (noneP) noneP.classList.add('hidden');
                        if (bookAgainActiveTab === 'video_call' && bookBtn) bookBtn.disabled = true;

                        if (!container) return;

                        if (staffId <= 0 || !date) {
                            container.innerHTML = '<p class="text-xs text-slate-400 p-2">Select specialist and date to view available slots.</p>';
                            return;
                        }

                        container.innerHTML = '<p class="text-xs text-slate-400 p-2">Loading available slots...</p>';

                        fetch('ajax_video_call_slots.php?action=get_available_slots&staff_id=' + staffId + '&date=' + encodeURIComponent(date))
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                container.innerHTML = '';
                                if (d.ok && d.slots && d.slots.length > 0) {
                                    d.slots.forEach(function(slot) {
                                        var btn = document.createElement('button');
                                        btn.type = 'button';
                                        btn.className = 'ba-video-slot-pill px-3 py-2 rounded-lg border border-slate-300 hover:border-blue-500 hover:bg-blue-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition';
                                        
                                        var icon = (slot.platform && slot.platform.toLowerCase().indexOf('zoom') !== -1) ? '🟦' : '📹';
                                        btn.innerHTML = '<span>' + icon + '</span> <span>' + slot.formatted_time + '</span>';
                                        
                                        btn.onclick = function() {
                                            container.querySelectorAll('.ba-video-slot-pill').forEach(function(b) {
                                                b.classList.remove('border-blue-600', 'bg-blue-100', 'text-blue-900', 'ring-2', 'ring-blue-300');
                                                b.classList.add('border-slate-300', 'text-slate-700');
                                            });
                                            this.classList.remove('border-slate-300', 'text-slate-700');
                                            this.classList.add('border-blue-600', 'bg-blue-100', 'text-blue-900', 'ring-2', 'ring-blue-300');
                                            
                                            selectedBookAgainVideoSlot = slot;
                                            
                                            if (preview) {
                                                preview.classList.remove('hidden');
                                                document.getElementById('bookAgainVideoPlatformBadge').textContent = slot.platform || 'Google Meet';
                                                document.getElementById('bookAgainVideoTimeLabel').textContent = slot.formatted_time;
                                                var baHostLbl = document.getElementById('bookAgainVideoHostLabel');
                                                if (baHostLbl) baHostLbl.textContent = slot.specialist_name || 'Assigned Specialist';
                                            }
                                            if (bookBtn) bookBtn.disabled = false;
                                        };
                                        container.appendChild(btn);
                                    });
                                } else {
                                    if (noneP) noneP.classList.remove('hidden');
                                    container.innerHTML = '<p class="text-xs text-slate-400 p-2">No available video call slots found.</p>';
                                }
                            })
                            .catch(function(err) {
                                container.innerHTML = '<p class="text-xs text-red-400 p-2">Error loading slots.</p>';
                            });
                    }

                    function openScheduleModal(regId, regName) {
                        scheduleActiveTab = 'regular';
                        selectedScheduleVideoSlot = null;
                        if (typeof switchScheduleTab === 'function') switchScheduleTab('regular');

                        scheduleRegId = regId;

                        scheduleStaffId = 0;

                        scheduleStaffName = '';

                        scheduleTime = '';

                        schedulePackage = null;

                        document.getElementById('scheduleRegName').textContent = regName || ('Registration #' + regId);

                        var badgeEl = document.getElementById('schedulePackageBadge');

                        badgeEl.classList.add('hidden');

                        badgeEl.textContent = '';

                        document.getElementById('scheduleDepartment').value = '';

                        document.getElementById('inOfficeSection').classList.add('hidden');

                        document.getElementById('dateTimeSection').classList.add('hidden');

                        document.getElementById('bookBtn').disabled = true;

                        var allocateToDeptSection = document.getElementById('allocateToDeptSection');

                        if (allocateToDeptSection) allocateToDeptSection.classList.add('hidden');

                        document.getElementById('scheduleModal').classList.remove('hidden');

                        fetch('get_patient_package.php?registration_id=' + encodeURIComponent(regId))

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok && data.package) {

                                    schedulePackage = data.package;

                                    var p = data.package;

                                    var parts = ['Active Package: ' + (p.package_name || '—')];

                                    if (p.physio_total > 0) parts.push('Physio: ' + p.physio_used + '/' + p.physio_total + ' used');

                                    if (p.snc_total > 0) parts.push('S&C: ' + p.snc_used + '/' + p.snc_total + ' used');

                                    if (p.psych_total > 0) parts.push('Psych: ' + p.psych_used + '/' + p.psych_total + ' used');

                                    badgeEl.textContent = parts.join(' | ');

                                    badgeEl.classList.remove('hidden');

                                }

                                updateScheduleBookButtonState();

                            })

                            .catch(function () { });

                    }



                    function updateScheduleBookButtonState() {

                        var bookBtn = document.getElementById('bookBtn');

                        var dept = document.getElementById('scheduleDepartment').value;

                        if (!dept || dept === 'Specialists') {

                            if (scheduleStaffId > 0 && scheduleTime) bookBtn.disabled = false;

                            return;

                        }

                        var noCredits = false;

                        if (dept === 'Physiotherapy') {

                            if (!schedulePackage || schedulePackage.physio_total <= 0 || schedulePackage.physio_remaining <= 0) noCredits = true;

                        } else if (dept === 'S and C') {

                            if (!schedulePackage || schedulePackage.snc_total <= 0 || schedulePackage.snc_remaining <= 0) noCredits = true;

                        } else if (dept === 'Psychology') {

                            if (!schedulePackage || schedulePackage.psych_total <= 0 || schedulePackage.psych_remaining <= 0) noCredits = true;

                        }

                        if (noCredits) {

                            bookBtn.disabled = true;

                            return;

                        }

                        if (scheduleStaffId > 0 && scheduleTime) bookBtn.disabled = false;

                    }



                    function closeScheduleModal() {

                        document.getElementById('scheduleModal').classList.add('hidden');

                    }



                    function allocateToDepartmentOnly() {

                        var dept = document.getElementById('scheduleDepartment').value;

                        if (!dept || dept === 'Specialists') {

                            alert('Select a specific department (not Specialists) to allocate to department.');

                            return;

                        }

                        if (scheduleRegId <= 0) return;

                        var fd = new FormData();

                        fd.append('registration_id', scheduleRegId);

                        fd.append('department', dept);

                        fetch('send_to_department.php', { method: 'POST', body: fd })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok) {

                                    alert(data.message || 'Allocated to department.');

                                    closeScheduleModal();

                                    window.location.reload();

                                } else {

                                    alert(data.message || 'Failed.');

                                }

                            })

                            .catch(function () { alert('Request failed.'); });

                    }



                    var allocateToDeptBtn = document.getElementById('allocateToDeptBtn');

                    if (allocateToDeptBtn) allocateToDeptBtn.addEventListener('click', allocateToDepartmentOnly);



                    document.getElementById('scheduleDepartment').addEventListener('change', function () {

                        var dept = this.value;

                        document.getElementById('inOfficeList').innerHTML = '';

                        document.getElementById('inOfficeNone').classList.add('hidden');

                        document.getElementById('dateTimeSection').classList.add('hidden');

                        document.getElementById('bookBtn').disabled = true;

                        scheduleStaffId = 0;

                        scheduleStaffName = '';

                        scheduleTime = '';

                        var allocateToDeptSection = document.getElementById('allocateToDeptSection');

                        if (allocateToDeptSection) {

                            if (dept && dept !== 'Specialists') {

                                allocateToDeptSection.classList.remove('hidden');

                            } else {

                                allocateToDeptSection.classList.add('hidden');

                            }

                        }

                        if (!dept) {

                            document.getElementById('inOfficeSection').classList.add('hidden');

                            document.getElementById('scheduleDateTimeSection').classList.add('hidden');

                            return;

                        }

                        document.getElementById('scheduleDateTimeSection').classList.remove('hidden');

                        document.getElementById('inOfficeSection').classList.remove('hidden');

                        var today = new Date().toISOString().slice(0, 10);

                        document.getElementById('schedulePreferredDate').value = today;

                        if (!canBackdate) document.getElementById('schedulePreferredDate').min = today;

                        document.getElementById('schedulePreferredTime').value = '09:00';

                        loadScheduleSpecialists();

                    });

                    document.getElementById('schedulePreferredDate').addEventListener('change', loadScheduleSpecialists);

                    document.getElementById('schedulePreferredTime').addEventListener('change', loadScheduleSpecialists);



                    function loadScheduleSpecialists() {

                        var dept = document.getElementById('scheduleDepartment').value;

                        var date = document.getElementById('schedulePreferredDate').value;

                        var time = document.getElementById('schedulePreferredTime').value;

                        var list = document.getElementById('inOfficeList');

                        var noneEl = document.getElementById('inOfficeNone');

                        list.innerHTML = '';

                        noneEl.classList.add('hidden');

                        document.getElementById('bookBtn').disabled = true;

                        scheduleStaffId = 0;

                        scheduleStaffName = '';

                        scheduleTime = '';

                        if (!dept || !date || !time) return;

                        var url = 'get_in_office_specialists.php?department=' + encodeURIComponent(dept) + '&date=' + encodeURIComponent(date) + '&time=' + encodeURIComponent(time);

                        fetch(url)

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok && data.specialists && data.specialists.length > 0) {

                                    data.specialists.forEach(function (s) {

                                        var btn = document.createElement('button');

                                        btn.type = 'button';

                                        btn.className = 'block w-full text-left px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-900/20 text-slate-600 hover:text-green-300 transition';

                                        btn.textContent = s.full_name;

                                        btn.dataset.staffId = s.staff_id;

                                        btn.dataset.fullName = s.full_name;

                                        btn.onclick = function () {

                                            document.querySelectorAll('#inOfficeList button').forEach(function (b) { b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800'); b.classList.add('border-slate-300', 'text-slate-600'); });

                                            this.classList.remove('border-slate-300', 'text-slate-600'); this.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                                            scheduleStaffId = parseInt(this.dataset.staffId, 10);

                                            scheduleStaffName = this.dataset.fullName;

                                            scheduleTime = document.getElementById('schedulePreferredTime').value;

                                            updateScheduleBookButtonState();

                                        };

                                        list.appendChild(btn);

                                    });

                                } else {

                                    noneEl.classList.remove('hidden');

                                }

                            })

                            .catch(function () { noneEl.classList.remove('hidden'); });

                    }



                    function showDateTimeSection() {

                        var today = new Date().toISOString().slice(0, 10);

                        document.getElementById('scheduleDate').value = today;

                        if (!canBackdate) document.getElementById('scheduleDate').min = today;

                        document.getElementById('dateTimeSection').classList.remove('hidden');

                        loadSlots();

                    }



                    document.getElementById('scheduleDate').addEventListener('change', loadSlots);



                    function loadSlots() {

                        var date = document.getElementById('scheduleDate').value;

                        document.getElementById('scheduleSlots').innerHTML = '';

                        document.getElementById('slotsNone').classList.add('hidden');

                        document.getElementById('bookBtn').disabled = true;

                        scheduleTime = '';

                        if (!date || scheduleStaffId <= 0) return;

                        var unlock = document.getElementById('scheduleUnlock') && document.getElementById('scheduleUnlock').checked;

                        var url = 'get_available_slots.php?staff_id=' + scheduleStaffId + '&date=' + encodeURIComponent(date);

                        if (unlock) url += '&override_same_day_deadline=1';

                        fetch(url)

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                var container = document.getElementById('scheduleSlots');

                                if (data.ok && data.slots && data.slots.length > 0) {

                                    data.slots.forEach(function (slot) {

                                        var btn = document.createElement('button');

                                        btn.type = 'button';

                                        btn.className = 'px-3 py-2 rounded-lg border border-slate-300 hover:border-blue-500 hover:bg-blue-900/20 text-slate-600 hover:text-blue-300 transition';

                                        btn.textContent = slot.label;

                                        btn.dataset.time = slot.time;

                                        btn.onclick = function () {

                                            document.querySelectorAll('#scheduleSlots button').forEach(function (b) { b.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800'); b.classList.add('border-slate-300', 'text-slate-600'); });

                                            this.classList.remove('border-slate-300', 'text-slate-600'); this.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');

                                            scheduleTime = this.dataset.time;

                                            document.getElementById('bookBtn').disabled = false;

                                        };

                                        container.appendChild(btn);

                                    });

                                } else {

                                    document.getElementById('slotsNone').classList.remove('hidden');

                                }

                            });

                    }



                    function bookAppointment() {

                        if (scheduleActiveTab === 'video_call') {
                            if (scheduleRegId <= 0 || !selectedScheduleVideoSlot) {
                                alert('Please select an available video call slot.');
                                return;
                            }
                            var athleteEmail = document.getElementById('scheduleVideoEmail') ? document.getElementById('scheduleVideoEmail').value.trim() : '';

                            var fd = new FormData();
                            fd.append('registration_id', scheduleRegId);
                            fd.append('appointment_type', 'video_call');
                            fd.append('slot_id', selectedScheduleVideoSlot.id);
                            fd.append('staff_id', selectedScheduleVideoSlot.staff_id);
                            fd.append('department_id', selectedScheduleVideoSlot.department_id || 0);
                            fd.append('appointment_date', selectedScheduleVideoSlot.slot_date);
                            fd.append('appointment_time', selectedScheduleVideoSlot.start_time);
                            fd.append('meeting_platform', selectedScheduleVideoSlot.platform || 'Google Meet');
                            fd.append('meeting_link', selectedScheduleVideoSlot.meeting_link || '');
                            fd.append('athlete_email', athleteEmail);
                            fd.append('override_booking_lead_time', '1');
                            fd.append('override_same_day_deadline', '1');

                            var bBtn = document.getElementById('bookBtn');
                            bBtn.disabled = true;
                            bBtn.textContent = 'Booking Video Call...';

                            fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                .then(function (r) {
                                    return r.text().then(function (t) {
                                        try {
                                            return JSON.parse(t);
                                        } catch (e) {
                                            console.error('Server response:', t);
                                            return { ok: false, message: t || 'Invalid server response' };
                                        }
                                    });
                                })
                                .then(function (data) {
                                    bBtn.disabled = false;
                                    bBtn.textContent = 'Book Video Call';
                                    if (data && data.ok) {
                                        alert(data.message || 'Video call appointment booked successfully! Meeting link sent to athlete.');
                                        closeScheduleModal();
                                        window.location.reload();
                                    } else {
                                        alert((data && data.message) ? data.message : 'Booking failed.');
                                    }
                                })
                                .catch(function (err) {
                                    bBtn.disabled = false;
                                    bBtn.textContent = 'Book Video Call';
                                    alert((err && err.message) ? err.message : 'Request failed.');
                                });
                            return;
                        }

                        if (scheduleRegId <= 0 || scheduleStaffId <= 0 || !scheduleTime) return;

                        var date = document.getElementById('schedulePreferredDate').value;

                        var fd = new FormData();

                        fd.append('registration_id', scheduleRegId);

                        fd.append('staff_id', scheduleStaffId);

                        fd.append('appointment_date', date);

                        fd.append('appointment_time', scheduleTime);

                        var unlock = document.getElementById('scheduleUnlock') && document.getElementById('scheduleUnlock').checked;

                        if (unlock) {

                            fd.append('override_same_day_deadline', '1');

                            fd.append('override_booking_lead_time', '1');

                        }

                        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok) {

                                    alert(data.message || 'Appointment booked successfully.');

                                    closeScheduleModal();

                                    window.location.reload();

                                } else {

                                    alert(data.message || 'Booking failed.');

                                }

                            })

                            .catch(function () { alert('Request failed.'); });

                    }



                    // Express booking: Frontdesk books using HOD-assigned specialist.

                    var expressRegId = 0;

                    var expressStaffId = 0;

                    var expressBookedTimes = [];



                    function formatTimeLabel(h, m) {

                        var ampm = h >= 12 ? 'PM' : 'AM';

                        var h12 = h % 12;

                        if (h12 === 0) h12 = 12;

                        return h12 + ':' + (m < 10 ? '0' + m : m) + ' ' + ampm;

                    }



                    function getDepartmentSessionDurationMinutes(dept) {

                        var deptLower = String(dept || '').toLowerCase();

                        if (deptLower.indexOf('strength') !== -1 || deptLower.indexOf('conditioning') !== -1 || deptLower.indexOf('s&c') !== -1 || deptLower.indexOf('s & c') !== -1 || deptLower.indexOf('snc') !== -1) {

                            return 60;

                        }

                        if (deptLower.indexOf('psych') !== -1) {

                            return 45;

                        }

                        if (deptLower.indexOf('biomech') !== -1) {

                            return 60;

                        }

                        return 30;

                    }



                    function renderDynamicSlots(container, baseTime, bookedTimes, date, isToday, allowOverride, sessionMins, breakMins) {

                        if (!container) return;

                        container.innerHTML = '';

                        if (!baseTime || !Array.isArray(bookedTimes)) return;

                        var parts = baseTime.split(':');

                        if (parts.length < 2) return;

                        var startMins = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);

                        sessionMins = parseInt(sessionMins, 10);

                        if (!sessionMins || sessionMins <= 0) sessionMins = 30;

                        breakMins = parseInt(breakMins, 10);

                        if (isNaN(breakMins)) breakMins = 5;

                        var intervalMins = sessionMins + breakMins;

                        var endLimitMins = 19 * 60 + 5;

                        var now = new Date();

                        var nowMins = (now.getHours() * 60 + now.getMinutes()) + 15;

                        for (var mins = startMins; mins + sessionMins <= endLimitMins; mins += intervalMins) {

                            var h = Math.floor(mins / 60);

                            var m = mins % 60;

                            var timeStr = (h < 10 ? '0' + h : h) + ':' + (m < 10 ? '0' + m : m);

                            if (bookedTimes.indexOf(timeStr) !== -1) continue;

                            if (isToday && !allowOverride && mins <= nowMins) continue;

                            var eh = Math.floor((mins + sessionMins) / 60);

                            var em = (mins + sessionMins) % 60;

                            var btn = document.createElement('button');

                            btn.type = 'button';

                            btn.className = 'px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-100 text-slate-600 transition';

                            btn.textContent = formatTimeLabel(h, m) + ' - ' + formatTimeLabel(eh, em);

                            btn.dataset.time = timeStr;

                            btn.onclick = (function (ts, b) {

                                return function () {

                                    container.querySelectorAll('button').forEach(function (x) {

                                        x.classList.remove('border-green-500', 'bg-green-100', 'text-green-800');

                                        x.classList.add('border-slate-300', 'text-slate-600');

                                    });

                                    b.classList.remove('border-slate-300', 'text-slate-600');

                                    b.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                                    if (container.id === 'expressSlots') {

                                        var ti = document.getElementById('expressTime');

                                        if (ti) ti.value = ts;

                                        refreshExpressBookButton();

                                    } else if (container.id === 'bookAgainSlots') {

                                        var ti = document.getElementById('bookAgainTime');

                                        if (ti) ti.value = ts;

                                        refreshBookAgainButton();

                                    }

                                };

                            })(timeStr, btn);

                            container.appendChild(btn);

                        }

                    }



                    function renderExpressInfoSlots() {

                        var container = document.getElementById('expressTimeSlots');

                        if (!container) return;

                        var deptEl = document.getElementById('expressDepartment');

                        var selectedTimeEl = document.getElementById('expressTime');

                        var unlockEl = document.getElementById('expressUnlock');



                        var durs = getDepartmentDurations(deptEl ? deptEl.value : '');

                        var sessionMins = durs.session;

                        var breakMins = durs.break;



                        var selectedTime = selectedTimeEl ? String(selectedTimeEl.value || '').trim().slice(0, 5) : '';

                        var unlock = !!(unlockEl && unlockEl.checked);

                        var now = new Date();

                        var nowHm = now.getHours() * 60 + now.getMinutes();

                        var startMins = 9 * 60;

                        var endLimitMins = 19 * 60 + 5;

                        var intervalMins = sessionMins + breakMins;

                        var hasSelectedButton = false;



                        container.innerHTML = '';

                        for (var mins = startMins; mins + sessionMins <= endLimitMins; mins += intervalMins) {

                            var h = Math.floor(mins / 60);

                            var m = mins % 60;

                            var timeStr = (h < 10 ? '0' + h : h) + ':' + (m < 10 ? '0' + m : m);

                            var endMins = mins + sessionMins;

                            var eh = Math.floor(endMins / 60);

                            var em = endMins % 60;

                            var isPast = mins <= nowHm;

                            var btn = document.createElement('button');

                            btn.type = 'button';

                            btn.className = 'express-time-slot-btn px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-[10px] font-bold text-slate-600 hover:border-blue-500 hover:bg-blue-50 transition';

                            if (isPast) btn.classList.add('is-past-slot', 'opacity-60');

                            if (isPast && !unlock) btn.classList.add('hidden');

                            btn.textContent = formatTimeLabel(h, m) + ' - ' + formatTimeLabel(eh, em);

                            btn.dataset.time = timeStr;

                            btn.onclick = (function (ts, button) {

                                return function () {

                                    selectExpressTimeSlot(ts, button);

                                };

                            })(timeStr, btn);

                            if (selectedTime === timeStr) {

                                btn.classList.remove('border-slate-200', 'bg-white', 'text-slate-600');

                                btn.classList.add('border-blue-500', 'bg-blue-900/10', 'text-blue-600');

                                hasSelectedButton = true;

                            }

                            container.appendChild(btn);

                        }



                    }



                    function expressWalkInTimeFromInfo() {

                        var et = document.getElementById('expressTime');

                        return et ? String(et.value || '').trim() : '';

                    }

                    function setExpressSelectedSpecialistButton(list, button) {

                        if (!list || !button) return;

                        list.querySelectorAll('button').forEach(function (b) {

                            b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800');

                            b.classList.add('border-slate-300', 'text-slate-600');

                        });

                        button.classList.remove('border-slate-300', 'text-slate-600');

                        button.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                    }

                    /** Book is allowed with Appointment-tab slot OR with Info-tab time (same-day walk-in) when slots grid has no exact match. */

                    function refreshExpressBookButton() {

                        var btn = document.getElementById('expressAssignBtn');

                        if (!btn) return;

                        var dateEl = document.getElementById('expressDate');

                        var date = dateEl ? String(dateEl.value || '').trim() : '';

                        var expressTimeInput = document.getElementById('expressTime');

                        var apptTime = expressTimeInput ? expressTimeInput.value : '';

                        var ok = expressRegId > 0 && expressStaffId > 0 && date !== '' && apptTime !== '';

                        btn.disabled = !ok;



                        // Dynamic slot update

                        var today = new Date().toISOString().slice(0, 10);

                        var unlock = document.getElementById('expressUnlock') && document.getElementById('expressUnlock').checked;

                        if (apptTime && expressBookedTimes.length > 0) {

                            // We only want to trigger this if the change came from manual input, 

                            // but let's just always do it for consistency.

                            // Avoid recursion: only render if container is empty or we explicitly triggered it.

                            // Actually, we'll use a safer approach:

                        }

                    }



                    function onExpressTimeChange() {

                        var timeInput = document.getElementById('expressTime');

                        if (!timeInput) return;

                        timeInput.value = String(timeInput.value || '').trim().slice(0, 5);

                        renderExpressInfoSlots();

                        loadExpressSpecialists({ preserveSelectedSpecialist: true });

                        refreshExpressBookButton();

                    }

                    function setExpressActiveTab(tab) {

                        var infoBtn = document.getElementById('expressTabInfoBtn');

                        var infoTab = document.getElementById('expressTabInfo');

                        var isInfo = tab === 'info';

                        if (infoBtn) {

                            infoBtn.classList.toggle('border-blue-600', isInfo);

                            infoBtn.classList.toggle('text-blue-700', isInfo);

                            infoBtn.classList.toggle('border-transparent', !isInfo);

                            infoBtn.classList.toggle('text-slate-500', !isInfo);

                        }

                        if (infoTab) infoTab.classList.toggle('hidden', !isInfo);

                    }

                    function openExpressBypassModal(regId, regName) {

                        expressRegId = parseInt(regId, 10) || 0;

                        expressStaffId = 0;

                        document.getElementById('expressRegName').textContent = regName || ('Registration #' + regId);

                        var today = new Date().toISOString().slice(0, 10);

                        var d = document.getElementById('expressDate');

                        if (d) { d.value = today; if (!canBackdate) d.min = today; }

                        expressBookedTimes = [];

                        var et = document.getElementById('expressTime');

                        if (et) et.value = '';

                        var eu = document.getElementById('expressUnlock');

                        if (eu) eu.checked = false;

                        document.querySelectorAll('.express-time-slot-btn').forEach(function (b) {

                            b.classList.remove('border-blue-500', 'bg-blue-900/10', 'text-blue-600');

                            b.classList.add('border-slate-200', 'bg-white', 'text-slate-600');

                        });

                        var ed = document.getElementById('expressDepartment');

                        if (ed) ed.value = '';

                        var esp = document.getElementById('expressSpecialists');

                        if (esp) esp.innerHTML = '';

                        var espNone = document.getElementById('expressSpecialistsNone');

                        if (espNone) espNone.classList.add('hidden');

                        var es = document.getElementById('expressSpecialistName');

                        if (es) es.value = '';

                        var esl = document.getElementById('expressSlots');

                        if (esl) esl.innerHTML = '';

                        var esn = document.getElementById('expressSlotsNone');

                        if (esn) esn.classList.add('hidden');

                        document.getElementById('expressAssignBtn').disabled = true;

                        renderExpressInfoSlots();

                        setExpressActiveTab('info');

                        fetch('get_athlete_info.php?registration_id=' + encodeURIComponent(String(expressRegId)), { credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (!data || !data.ok || !data.athlete) return;

                                expressStaffId = parseInt(data.athlete.allotted_staff_id || '0', 10) || 0;

                                var specName = String(data.athlete.specialist_name || '').trim();

                                document.getElementById('expressSpecialistName').value = specName || (expressStaffId > 0 ? ('Staff #' + expressStaffId) : 'Not assigned by HOD');

                                if (expressStaffId > 0) loadExpressSlots();

                                refreshExpressBookButton();

                            })

                            .catch(function () { });

                        document.getElementById('expressBypassModal').classList.remove('hidden');

                    }

                    function onExpressDepartmentChange() {

                        loadExpressSpecialists();

                        renderExpressSlots();

                    }



                    function renderExpressSlots() {

                        const dept = document.getElementById('expressDepartment').value;

                        const container = document.getElementById('expressTimeSlots');

                        if (!container) return;



                        if (!dept || !deptDurations[dept]) {

                            container.innerHTML = '<div class="col-span-4 text-center text-slate-400 text-[10px] py-4">Please select a department to see slots</div>';

                            return;

                        }



                        const session = deptDurations[dept].session;

                        const bdur = deptDurations[dept].break;

                        const interval = session + bdur;



                        let html = '';

                        const now = new Date();

                        const nowH = now.getHours();

                        const nowM = now.getMinutes();

                        const nowHM = (nowH < 10 ? '0' : '') + nowH + ':' + (nowM < 10 ? '0' : '') + nowM;



                        // 9:00 AM to 7:00 PM

                        const startLimit = 9 * 60;

                        const endLimit = 19 * 60;



                        for (let mins = startLimit; mins + session <= endLimit + 5; mins += interval) {

                            const h = Math.floor(mins / 60);

                            const m = mins % 60;

                            const t = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;



                            const endMins = mins + session;

                            const eh = Math.floor(endMins / 60);

                            const em = endMins % 60;



                            const formatTime = (hh, mm) => {

                                const ampm = hh >= 12 ? 'PM' : 'AM';

                                const h12 = hh % 12 || 12;

                                return h12 + ':' + (mm < 10 ? '0' : '') + mm + ' ' + ampm;

                            };



                            const label = formatTime(h, m) + ' - ' + formatTime(eh, em);

                            const isPast = (t <= nowHM);



                            let btnClass = 'express-time-slot-btn px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-[10px] font-bold text-slate-600 hover:border-blue-500 hover:bg-blue-50 transition';

                            if (isPast) btnClass += ' is-past-slot hidden opacity-60';



                            html += `<button type="button" class="${btnClass}" onclick="selectExpressTimeSlot('${t}', this)">${label}</button>`;

                        }

                        container.innerHTML = html;

                        toggleExpressUnlockSlots(); // Ensure unlock logic applies if checked

                    }



                    function loadExpressSpecialists(options) {

                        options = options || {};

                        var dept = document.getElementById('expressDepartment').value;

                        var timeInput = document.getElementById('expressTime');

                        var time = timeInput ? String(timeInput.value || '').trim().slice(0, 5) : '';

                        var list = document.getElementById('expressSpecialists');

                        var noneEl = document.getElementById('expressSpecialistsNone');

                        var preserveSelectedSpecialist = options.preserveSelectedSpecialist !== false;

                        var previousStaffId = preserveSelectedSpecialist ? (parseInt(String(expressStaffId || '0'), 10) || 0) : 0;

                        var specialistNameEl = document.getElementById('expressSpecialistName');

                        renderExpressInfoSlots();

                        if (!list || !noneEl) return;

                        list.innerHTML = '';

                        noneEl.classList.add('hidden');

                        if (!dept || !time) {

                            if (!time && specialistNameEl) specialistNameEl.value = '';

                            if (!time) expressStaffId = 0;

                            refreshExpressBookButton();

                            return;

                        }

                        var unlock = document.getElementById('expressUnlock') && document.getElementById('expressUnlock').checked ? '1' : '0';

                        var today = new Date().toISOString().slice(0, 10);

                        var url = 'get_in_office_specialists.php?department=' + encodeURIComponent(dept) + '&date=' + encodeURIComponent(today) + '&time=' + encodeURIComponent(time) + '&override_same_day_deadline=' + unlock;

                        fetch(url, { credentials: 'same-origin', cache: 'no-store' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                var matchedSelectedButton = null;

                                if (data && data.ok && Array.isArray(data.specialists) && data.specialists.length > 0) {

                                    data.specialists.forEach(function (s) {

                                        var btn = document.createElement('button');

                                        var staffId = parseInt(String(s.staff_id || '0'), 10) || 0;

                                        btn.type = 'button';

                                        btn.className = 'block w-full text-left px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-100 text-slate-600 transition';

                                        btn.textContent = s.full_name;

                                        btn.dataset.staffId = String(staffId);

                                        btn.onclick = function () {

                                            setExpressSelectedSpecialistButton(list, btn);

                                            expressStaffId = parseInt(btn.dataset.staffId || '0', 10) || 0;

                                            if (specialistNameEl) specialistNameEl.value = btn.textContent || '';

                                            loadExpressSlots();

                                            refreshExpressBookButton();

                                        };

                                        if (preserveSelectedSpecialist && previousStaffId > 0 && staffId === previousStaffId) {

                                            matchedSelectedButton = btn;

                                        }

                                        list.appendChild(btn);

                                    });

                                    if (matchedSelectedButton) {

                                        setExpressSelectedSpecialistButton(list, matchedSelectedButton);

                                        expressStaffId = previousStaffId;

                                        if (specialistNameEl) specialistNameEl.value = matchedSelectedButton.textContent || '';

                                        loadExpressSlots();

                                    } else {

                                        expressStaffId = 0;

                                        if (specialistNameEl) specialistNameEl.value = '';

                                    }

                                } else {

                                    expressStaffId = 0;

                                    if (specialistNameEl) specialistNameEl.value = '';

                                    noneEl.classList.remove('hidden');

                                }

                                refreshExpressBookButton();

                            })

                            .catch(function () {

                                expressStaffId = 0;

                                if (specialistNameEl) specialistNameEl.value = '';

                                noneEl.classList.remove('hidden');

                                refreshExpressBookButton();

                            });

                    }



                    function toggleExpressUnlockSlots() {

                        var unlocked = document.getElementById('expressUnlock') && document.getElementById('expressUnlock').checked;

                        document.querySelectorAll('.is-past-slot').forEach(function (b) {

                            if (unlocked) {

                                b.classList.remove('hidden');

                            } else {

                                b.classList.add('hidden');

                            }

                        });

                        loadExpressSpecialists();

                    }



                    function closeExpressBypassModal() {

                        document.getElementById('expressBypassModal').classList.add('hidden');

                    }

                    function loadExpressSlots() {

                        var dateEl = document.getElementById('expressDate');

                        var date = dateEl ? dateEl.value : '';

                        var deptEl = document.getElementById('expressDepartment');

                        var dept = deptEl ? String(deptEl.value || '').trim() : '';

                        var list = document.getElementById('expressSlots');

                        var noneEl = document.getElementById('expressSlotsNone');

                        if (list) list.innerHTML = '';

                        if (noneEl) noneEl.classList.add('hidden');

                        expressBookedTimes = [];

                        if (!date || expressStaffId <= 0 || !list) {

                            refreshExpressBookButton();

                            return;

                        }

                        var unlock = document.getElementById('expressUnlock') && document.getElementById('expressUnlock').checked ? '1' : '0';

                        var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(String(expressStaffId)) + '&date=' + encodeURIComponent(date) + '&department=' + encodeURIComponent(dept) + '&override_same_day_deadline=' + unlock;

                        fetch(url, { credentials: 'same-origin', cache: 'no-store' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data && data.ok && Array.isArray(data.slots) && data.slots.length > 0) {

                                    expressBookedTimes = Array.isArray(data.booked_times) ? data.booked_times : [];

                                    data.slots.forEach(function (s) {

                                        var btn = document.createElement('button');

                                        btn.type = 'button';

                                        btn.className = 'block w-full text-left px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-100 text-slate-600 transition';

                                        btn.textContent = s.label || s.time;

                                        btn.dataset.time = s.time;

                                        btn.onclick = function () {

                                            list.querySelectorAll('button').forEach(function (b) {

                                                b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800');

                                                b.classList.add('border-slate-300', 'text-slate-600');

                                            });

                                            btn.classList.remove('border-slate-300', 'text-slate-600');

                                            btn.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                                            var timeInput = document.getElementById('expressTime');

                                            if (timeInput) timeInput.value = String(btn.dataset.time || '');

                                            refreshExpressBookButton();

                                            // Shift upcoming slots!

                                            var today = new Date().toISOString().slice(0, 10);

                                            var unlock = document.getElementById('expressUnlock') && document.getElementById('expressUnlock').checked;

                                            renderDynamicSlots(list, timeInput.value, expressBookedTimes, date, date === today, unlock, getDepartmentSessionDurationMinutes(dept));

                                            // Remark as active

                                            list.querySelectorAll('button').forEach(function (x) {

                                                if (x.dataset.time === timeInput.value) {

                                                    x.classList.remove('border-slate-300', 'text-slate-600');

                                                    x.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                                                }

                                            });

                                        };

                                        list.appendChild(btn);

                                    });

                                } else {

                                    if (noneEl) noneEl.classList.remove('hidden');

                                }

                                refreshExpressBookButton();

                            })

                            .catch(function () {

                                if (noneEl) noneEl.classList.remove('hidden');

                                refreshExpressBookButton();

                            });

                    }

                    function selectExpressTimeSlot(time, btn) {

                        var ti = document.getElementById('expressTime');

                        if (ti) ti.value = time;

                        document.querySelectorAll('.express-time-slot-btn').forEach(function (b) {

                            b.classList.remove('border-blue-500', 'bg-blue-900/10', 'text-blue-600');

                            b.classList.add('border-slate-200', 'bg-white', 'text-slate-600');

                        });

                        btn.classList.remove('border-slate-200', 'bg-white', 'text-slate-600');

                        btn.classList.add('border-blue-500', 'bg-blue-900/10', 'text-blue-600');

                        loadExpressSpecialists({ preserveSelectedSpecialist: true });

                    }

                    function submitExpressBypass() {

                        var date = document.getElementById('expressDate').value;

                        var apptTime = expressWalkInTimeFromInfo();

                        if (!date || !apptTime || expressRegId <= 0 || expressStaffId <= 0) {

                            alert('Choose department, walk-in time, and a specialist.');

                            return;

                        }

                        var fd = new FormData();

                        fd.append('registration_id', String(expressRegId));

                        fd.append('staff_id', String(expressStaffId));

                        fd.append('appointment_date', date);

                        fd.append('appointment_time', apptTime);

                        fd.append('express_booking', '1');

                        var unlock = document.getElementById('expressUnlock') && document.getElementById('expressUnlock').checked;

                        if (unlock) {

                            fd.append('override_same_day_deadline', '1');

                            fd.append('override_booking_lead_time', '1');

                        }

                        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data && data.ok) {

                                    alert(data.message || 'Appointment booked successfully.');

                                    closeExpressBypassModal();

                                    window.location.reload();

                                } else {

                                    alert((data && data.message) ? data.message : 'Booking failed.');

                                }

                            })

                            .catch(function () { alert('Request failed.'); });

                    }

                    if (document.getElementById('expressTabInfoBtn')) document.getElementById('expressTabInfoBtn').addEventListener('click', function () { setExpressActiveTab('info'); });

                    if (document.getElementById('expressDate')) document.getElementById('expressDate').addEventListener('change', loadExpressSlots);



                    var bookAgainRegId = 0;

                    var bookAgainStaffId = 0;

                    var bookAgainBookedTimes = [];

                    var bookAgainSpecialistRequestId = 0;

                    var bookAgainBulkRegIds = [];

                    var bookAgainBulkGroupName = '';

                    var bookAgainIsBulk = false;



                    function getBookAgainDepartmentId() {

                        var deptEl = document.getElementById('bookAgainDepartment');

                        if (!deptEl) return 0;

                        var opt = deptEl.selectedOptions && deptEl.selectedOptions.length ? deptEl.selectedOptions[0] : null;

                        var fromOption = opt ? parseInt(String(opt.getAttribute('data-department-id') || '0'), 10) || 0 : 0;

                        if (fromOption > 0) return fromOption;

                        var dept = String(deptEl.value || '').trim();

                        return parseInt(String(deptIdsByName[dept] || '0'), 10) || 0;

                    }



                    function setBookAgainDepartmentValue(departmentName) {

                        var deptEl = document.getElementById('bookAgainDepartment');

                        if (!deptEl) return;

                        var wanted = String(departmentName || '').trim();

                        deptEl.value = '';

                        if (!wanted) return;

                        Array.prototype.some.call(deptEl.options, function (opt) {

                            if (String(opt.value || '').trim().toLowerCase() === wanted.toLowerCase()) {

                                deptEl.value = opt.value;

                                return true;

                            }

                            return false;

                        });

                    }



                    function resetBookAgainSlotState() {

                        var slotsEl = document.getElementById('bookAgainSlots');

                        var noneEl = document.getElementById('bookAgainSlotsNone');

                        var timeInput = document.getElementById('bookAgainTime');

                        if (slotsEl) slotsEl.innerHTML = '';

                        if (noneEl) noneEl.classList.add('hidden');

                        if (timeInput) timeInput.value = '';

                        bookAgainBookedTimes = [];

                        refreshBookAgainButton();

                    }



                    function setBookAgainSelectedSpecialist(staffId, staffName) {

                        bookAgainStaffId = parseInt(String(staffId || '0'), 10) || 0;

                        var specialistEl = document.getElementById('bookAgainAssignedSpecialist');

                        var hintEl = document.getElementById('bookAgainAssignedHint');

                        if (specialistEl) specialistEl.value = bookAgainStaffId > 0 ? String(staffName || '').trim() : '';

                        if (hintEl) hintEl.classList.toggle('hidden', bookAgainStaffId > 0);

                        refreshBookAgainButton();

                    }



                    function onBookAgainDepartmentChange() {

                        setBookAgainSelectedSpecialist(0, '');

                        resetBookAgainSlotState();

                        loadBookAgainSpecialists(0, '');

                    }



                    function onBookAgainDateChange() {

                        resetBookAgainSlotState();

                        loadBookAgainSpecialists(bookAgainStaffId, document.getElementById('bookAgainAssignedSpecialist') ? document.getElementById('bookAgainAssignedSpecialist').value : '');

                    }



                    function refreshBookAgainButton() {

                        var btn = document.getElementById('bookAgainBtn');

                        if (!btn) return;

                        var timeInput = document.getElementById('bookAgainTime');

                        var time = timeInput ? timeInput.value : '';

                        btn.disabled = !(bookAgainStaffId > 0 && time !== '');

                    }



                    function onBookAgainTimeChange() {

                        var time = document.getElementById('bookAgainTime').value;

                        var container = document.getElementById('bookAgainSlots');

                        var date = document.getElementById('bookAgainDate').value;

                        var dept = document.getElementById('bookAgainDepartment').value;

                        var today = new Date().toISOString().slice(0, 10);

                        var unlock = document.getElementById('bookAgainUnlock') && document.getElementById('bookAgainUnlock').checked;

                        renderDynamicSlots(container, time, bookAgainBookedTimes, date, date === today, unlock, getDepartmentSessionDurationMinutes(dept));

                        refreshBookAgainButton();

                    }



                    function updateBookAgainStaffId() {

                        var altSelect = document.getElementById('bookAgainAltSpecialist');

                        if (altSelect && altSelect.value) {

                            var opt = altSelect.selectedOptions && altSelect.selectedOptions.length ? altSelect.selectedOptions[0] : null;

                            setBookAgainSelectedSpecialist(parseInt(altSelect.value, 10), opt ? opt.textContent : '');

                            resetBookAgainSlotState();

                            loadBookAgainSlots();

                        } else {

                            setBookAgainSelectedSpecialist(0, '');

                            resetBookAgainSlotState();

                        }

                    }



                    function checkBookAgainSpecialistAttendance() {

                        var dept = document.getElementById('bookAgainDepartment').value;

                        var date = document.getElementById('bookAgainDate').value;

                        var today = new Date().toISOString().slice(0, 10);



                        var statusEl = document.getElementById('bookAgainSpecialistStatus');

                        var altSection = document.getElementById('bookAgainAltSection');

                        var altSelect = document.getElementById('bookAgainAltSpecialist');



                        if (date !== today || !dept) {

                            if (statusEl) statusEl.classList.add('hidden');

                            if (altSection) altSection.classList.add('hidden');

                            return;

                        }



                        // Fetch in-office specialists for the department

                        var url = 'get_in_office_specialists.php?department=' + encodeURIComponent(dept) + '&date=' + encodeURIComponent(date);

                        fetch(url, { credentials: 'same-origin', cache: 'no-store' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok && Array.isArray(data.specialists)) {

                                    var inOffice = false;

                                    altSelect.innerHTML = '<option value="">— Choose specialist —</option>';

                                    data.specialists.forEach(function (s) {

                                        if (parseInt(s.staff_id, 10) === bookAgainStaffId) {

                                            inOffice = true;

                                        }

                                        var opt = document.createElement('option');

                                        opt.value = s.staff_id;

                                        opt.textContent = s.full_name;

                                        if (parseInt(s.staff_id, 10) === bookAgainStaffId) opt.selected = true;

                                        altSelect.appendChild(opt);

                                    });



                                    if (!inOffice && bookAgainStaffId > 0) {

                                        if (statusEl) statusEl.classList.remove('hidden');

                                        if (altSection) altSection.classList.remove('hidden');

                                    } else {

                                        if (statusEl) statusEl.classList.add('hidden');

                                        if (altSection) altSection.classList.remove('hidden'); // Always allow selection? 

                                        // The prompt says "also the frontdesk should be able to select some other specialist"

                                        // So I'll keep it visible if department is selected.

                                    }

                                }

                            })

                            .catch(function () { });

                    }



                    function loadBookAgainSpecialists(preferredStaffId, preferredStaffName) {

                        var dept = document.getElementById('bookAgainDepartment').value;

                        var date = document.getElementById('bookAgainDate').value;

                        var today = new Date().toISOString().slice(0, 10);

                        var preferredId = parseInt(String(preferredStaffId || '0'), 10) || 0;

                        var statusEl = document.getElementById('bookAgainSpecialistStatus');

                        var altSection = document.getElementById('bookAgainAltSection');

                        var altSelect = document.getElementById('bookAgainAltSpecialist');

                        var unlock = document.getElementById('bookAgainUnlock') && document.getElementById('bookAgainUnlock').checked;



                        if (statusEl) statusEl.classList.add('hidden');

                        if (altSelect) altSelect.innerHTML = '<option value="">â€” Choose specialist â€”</option>';

                        if (altSection) altSection.classList.toggle('hidden', !dept);

                        if (!dept || !date || !altSelect) return;



                        var requestId = ++bookAgainSpecialistRequestId;

                        var includeAll = (date !== today || unlock) ? '1' : '0';

                        var url = 'get_in_office_specialists.php?department=' + encodeURIComponent(dept) + '&date=' + encodeURIComponent(date) + '&include_all=' + includeAll;

                        fetch(url, { credentials: 'same-origin', cache: 'no-store' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (requestId !== bookAgainSpecialistRequestId) return;

                                if (data.ok && Array.isArray(data.specialists)) {

                                    var matched = null;

                                    data.specialists.forEach(function (s) {

                                        var sid = parseInt(s.staff_id, 10) || 0;

                                        if (sid === preferredId) matched = s;

                                        var opt = document.createElement('option');

                                        opt.value = s.staff_id;

                                        opt.textContent = s.full_name;

                                        if (sid === preferredId) opt.selected = true;

                                        altSelect.appendChild(opt);

                                    });

                                    if (matched) {

                                        setBookAgainSelectedSpecialist(preferredId, matched.full_name || preferredStaffName || '');

                                    } else if (preferredId > 0 && date === today && !unlock) {

                                        setBookAgainSelectedSpecialist(0, '');

                                        if (statusEl) statusEl.classList.remove('hidden');

                                    } else {

                                        setBookAgainSelectedSpecialist(0, '');

                                    }

                                    loadBookAgainSlots();

                                }

                            })

                            .catch(function () { });

                    }



                    function checkBookAgainSpecialistAttendance() {

                        loadBookAgainSpecialists(bookAgainStaffId, document.getElementById('bookAgainAssignedSpecialist') ? document.getElementById('bookAgainAssignedSpecialist').value : '');

                    }



                    function openBookAgainModal(regId, regName, defaultDepartment, assignedStaffId, assignedStaffName) {
                        bookAgainActiveTab = 'regular';
                        selectedBookAgainVideoSlot = null;
                        if (typeof switchBookAgainTab === 'function') switchBookAgainTab('regular');

                        bookAgainRegId = parseInt(regId, 10) || 0;

                        bookAgainBulkRegIds = [];

                        bookAgainBulkGroupName = '';

                        bookAgainIsBulk = false;

                        bookAgainStaffId = 0;

                        document.getElementById('bookAgainRegName').textContent = regName || ('Registration #' + regId);

                        var deptEl = document.getElementById('bookAgainDepartment');

                        var dateEl = document.getElementById('bookAgainDate');

                        var specialistEl = document.getElementById('bookAgainAssignedSpecialist');

                        var slotsEl = document.getElementById('bookAgainSlots');

                        var noneEl = document.getElementById('bookAgainSlotsNone');

                        var hintEl = document.getElementById('bookAgainAssignedHint');

                        var btn = document.getElementById('bookAgainBtn');

                        var today = new Date().toISOString().slice(0, 10);

                        setBookAgainDepartmentValue(defaultDepartment || '');

                        if (dateEl) {

                            if (!canBackdate) dateEl.min = today;

                            dateEl.value = today;

                        }

                        setBookAgainSelectedSpecialist(parseInt(assignedStaffId, 10) || 0, assignedStaffName || '');

                        if (slotsEl) slotsEl.innerHTML = '';

                        if (noneEl) noneEl.classList.add('hidden');

                        var statusEl = document.getElementById('bookAgainSpecialistStatus');

                        if (statusEl) statusEl.classList.add('hidden');

                        var altSection = document.getElementById('bookAgainAltSection');

                        if (altSection) altSection.classList.add('hidden');

                        var altSelect = document.getElementById('bookAgainAltSpecialist');

                        if (altSelect) altSelect.innerHTML = '<option value="">— Choose specialist —</option>';

                        bookAgainBookedTimes = [];

                        var bu = document.getElementById('bookAgainUnlock');

                        if (bu) bu.checked = false;

                        var timeInput = document.getElementById('bookAgainTime');

                        if (timeInput) timeInput.value = '';

                        if (btn) btn.disabled = true;

                        if (bookAgainRegId > 0) {

                            fetch('get_athlete_info.php?registration_id=' + encodeURIComponent(String(bookAgainRegId)), { credentials: 'same-origin', cache: 'no-store' })

                                .then(function (r) { return r.json(); })

                                .then(function (data) {

                                    if (!data || !data.ok || !data.athlete) {

                                        loadBookAgainSpecialists(bookAgainStaffId, specialistEl ? specialistEl.value : '');

                                        return;

                                    }

                                    var ath = data.athlete || {};

                                    var sid = parseInt(ath.allotted_staff_id || '0', 10) || 0;

                                    var sname = String(ath.specialist_name || '').trim();

                                    var deptName = String(ath.allotted_department_name || ath.department_name || '').trim();

                                    if (deptName !== '') {

                                        setBookAgainDepartmentValue(deptName);

                                    }

                                    setBookAgainSelectedSpecialist(sid, sname);

                                    loadBookAgainSpecialists(sid, sname);

                                })

                                .catch(function () {

                                    loadBookAgainSpecialists(bookAgainStaffId, specialistEl ? specialistEl.value : '');

                                });

                        } else {

                            loadBookAgainSpecialists(bookAgainStaffId, specialistEl ? specialistEl.value : '');

                        }

                        document.getElementById('bookAgainModal').classList.remove('hidden');

                    }


                    function closeBookAgainModal() {

                        document.getElementById('bookAgainModal').classList.add('hidden');

                        bookAgainRegId = 0;

                        bookAgainBulkRegIds = [];

                        bookAgainBulkGroupName = '';

                        bookAgainIsBulk = false;

                        setBookAgainSelectedSpecialist(0, '');

                        if (document.getElementById('bookAgainDepartment')) document.getElementById('bookAgainDepartment').value = '';

                        resetBookAgainSlotState();

                    }



                    function getDepartmentDurations(dept) {

                        if (dept && deptDurations[dept]) {

                            return deptDurations[dept];

                        }

                        return { session: 30, break: 5 }; // Default fallback

                    }

                    function loadBookAgainSlots() {

                        var dept = document.getElementById('bookAgainDepartment').value;

                        var date = document.getElementById('bookAgainDate').value;

                        var list = document.getElementById('bookAgainSlots');

                        var noneEl = document.getElementById('bookAgainSlotsNone');

                        list.innerHTML = '';

                        noneEl.classList.add('hidden');

                        bookAgainBookedTimes = [];

                        var timeInput = document.getElementById('bookAgainTime');

                        if (timeInput) timeInput.value = '';

                        document.getElementById('bookAgainBtn').disabled = true;



                        if (!dept || !date || bookAgainStaffId <= 0) return;

                        var unlock = document.getElementById('bookAgainUnlock') && document.getElementById('bookAgainUnlock').checked ? '1' : '0';

                        var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(String(bookAgainStaffId)) + '&date=' + encodeURIComponent(date) + '&department=' + encodeURIComponent(dept) + '&override_same_day_deadline=' + unlock;

                        fetch(url, { credentials: 'same-origin', cache: 'no-store' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data && data.ok && Array.isArray(data.slots) && data.slots.length > 0) {

                                    bookAgainBookedTimes = Array.isArray(data.booked_times) ? data.booked_times : [];

                                    data.slots.forEach(function (s) {

                                        var btn = document.createElement('button');

                                        btn.type = 'button';

                                        btn.className = 'px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-100 text-slate-600 transition';

                                        btn.textContent = s.label || s.time;

                                        btn.dataset.time = String(s.time || '');

                                        btn.onclick = function () {

                                            list.querySelectorAll('button').forEach(function (b) {

                                                b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800');

                                                b.classList.add('border-slate-300', 'text-slate-600');

                                            });

                                            btn.classList.remove('border-slate-300', 'text-slate-600');

                                            btn.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                                            var timeInput = document.getElementById('bookAgainTime');

                                            if (timeInput) timeInput.value = String(btn.dataset.time || '');

                                            refreshBookAgainButton();

                                            // Shift upcoming slots!

                                            var today = new Date().toISOString().slice(0, 10);

                                            var unlock = document.getElementById('bookAgainUnlock') && document.getElementById('bookAgainUnlock').checked;

                                            var durs = getDepartmentDurations(dept);

                                            renderDynamicSlots(list, timeInput.value, bookAgainBookedTimes, date, date === today, unlock, durs.session, durs.break);

                                            // Remark as active

                                            list.querySelectorAll('button').forEach(function (x) {

                                                if (x.dataset.time === timeInput.value) {

                                                    x.classList.remove('border-slate-300', 'text-slate-600');

                                                    x.classList.add('border-green-500', 'bg-green-100', 'text-green-800');

                                                }

                                            });

                                        };

                                        list.appendChild(btn);

                                    });

                                } else {

                                    noneEl.classList.remove('hidden');

                                }

                            })

                            .catch(function () {

                                noneEl.classList.remove('hidden');

                            });

                    }

                    function submitBookAgain() {

                        if (bookAgainActiveTab === 'video_call') {
                            if (bookAgainRegId <= 0 || !selectedBookAgainVideoSlot) {
                                alert('Please select an available video call slot.');
                                return;
                            }
                            var athleteEmail = document.getElementById('bookAgainVideoEmail') ? document.getElementById('bookAgainVideoEmail').value.trim() : '';

                            var fd = new FormData();
                            fd.append('registration_id', bookAgainRegId);
                            fd.append('appointment_type', 'video_call');
                            fd.append('slot_id', selectedBookAgainVideoSlot.id);
                            fd.append('staff_id', selectedBookAgainVideoSlot.staff_id);
                            fd.append('department_id', selectedBookAgainVideoSlot.department_id || 0);
                            fd.append('appointment_date', selectedBookAgainVideoSlot.slot_date);
                            fd.append('appointment_time', selectedBookAgainVideoSlot.start_time);
                            fd.append('meeting_platform', selectedBookAgainVideoSlot.platform || 'Google Meet');
                            fd.append('meeting_link', selectedBookAgainVideoSlot.meeting_link || '');
                            fd.append('athlete_email', athleteEmail);
                            fd.append('override_booking_lead_time', '1');
                            fd.append('override_same_day_deadline', '1');

                            var baBtn = document.getElementById('bookAgainBtn');
                            baBtn.disabled = true;
                            baBtn.textContent = 'Booking Video Call...';

                            fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                .then(function (r) {
                                    return r.text().then(function (t) {
                                        try {
                                            return JSON.parse(t);
                                        } catch (e) {
                                            console.error('Server response:', t);
                                            return { ok: false, message: t || 'Invalid server response' };
                                        }
                                    });
                                })
                                .then(function (data) {
                                    baBtn.disabled = false;
                                    baBtn.textContent = 'Book Video Call';
                                    if (data && data.ok) {
                                        alert(data.message || 'Video call appointment booked successfully! Meeting link sent to athlete.');
                                        closeBookAgainModal();
                                        window.location.reload();
                                    } else {
                                        alert((data && data.message) ? data.message : 'Booking failed.');
                                    }
                                })
                                .catch(function (err) {
                                    baBtn.disabled = false;
                                    baBtn.textContent = 'Book Video Call';
                                    alert((err && err.message) ? err.message : 'Request failed.');
                                });
                            return;
                        }

                        var dept = document.getElementById('bookAgainDepartment').value;

                        var date = document.getElementById('bookAgainDate').value;

                        var timeInput = document.getElementById('bookAgainTime');

                        var time = timeInput ? timeInput.value : '';

                        if (!dept || !date || !time || bookAgainStaffId <= 0) {

                            alert('Please select department, date, and a time slot. HOD-assigned specialist is required.');

                            return;

                        }



                        var unlock = document.getElementById('bookAgainUnlock') && document.getElementById('bookAgainUnlock').checked;



                        function buildFd(regId) {

                            var fd = new FormData();

                            fd.append('registration_id', String(regId));

                            fd.append('staff_id', String(bookAgainStaffId));

                            fd.append('department_id', String(getBookAgainDepartmentId()));

                            fd.append('department', dept);

                            fd.append('appointment_date', date);

                            fd.append('appointment_time', time);

                            if (unlock) {

                                fd.append('override_same_day_deadline', '1');

                                fd.append('override_booking_lead_time', '1');

                            }

                            // Mark as explicit group booking so backend can safely allow same-slot multi-booking.

                            if (bookAgainIsBulk) {

                                fd.append('allow_group_double_booking', '1');

                                if (bookAgainBulkGroupName) fd.append('group_name', bookAgainBulkGroupName);

                            }

                            return fd;

                        }



                        // Bulk booking: book all athletes in the group into same slot.

                        if (bookAgainIsBulk && Array.isArray(bookAgainBulkRegIds) && bookAgainBulkRegIds.length > 0) {

                            var btn = document.getElementById('bookAgainBtn');

                            if (btn) btn.disabled = true;



                            var promises = bookAgainBulkRegIds.map(function (rid) {

                                return fetch('book_appointment.php', { method: 'POST', body: buildFd(rid), credentials: 'same-origin' })

                                    .then(function (r) { return r.json(); })

                                    .then(function (data) {

                                        return { rid: rid, ok: !!(data && data.ok), message: (data && data.message) ? data.message : '' };

                                    })

                                    .catch(function () { return { rid: rid, ok: false, message: 'Request failed' }; });

                            });



                            Promise.all(promises).then(function (results) {

                                var failed = results.filter(function (x) { return !x.ok; });

                                if (failed.length === 0) {

                                    alert('Group booked successfully (' + results.length + ' athletes).');

                                    closeBookAgainModal();

                                    window.location.reload();

                                    return;

                                }

                                var lines = failed.slice(0, 8).map(function (f) {

                                    return 'Registration #' + f.rid + ': ' + (f.message || 'Booking failed');

                                });

                                var more = failed.length > 8 ? ('\n...and ' + (failed.length - 8) + ' more') : '';

                                alert('Some bookings failed:\n\n' + lines.join('\n') + more);

                                if (btn) btn.disabled = false;

                            });

                            return;

                        }



                        if (bookAgainRegId <= 0) {

                            alert('No athlete selected for booking.');

                            return;

                        }



                        var fd = buildFd(bookAgainRegId);

                        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data && data.ok) {

                                    alert(data.message || 'Appointment booked successfully.');

                                    setBookAgainSelectedSpecialist(0, '');

                                    if (document.getElementById('bookAgainDepartment')) document.getElementById('bookAgainDepartment').value = '';

                                    resetBookAgainSlotState();

                                    closeBookAgainModal();

                                    window.location.reload();

                                } else {

                                    alert((data && data.message) ? data.message : 'Booking failed.');

                                }

                            })

                            .catch(function () { alert('Request failed.'); });

                    }



                    // Counsellor Assignment

                    var counsellorSelectedTime = '';

                    function openCounsellorModal(regId, regName) {

                        counsellorRegId = regId;

                        counsellorSelectedTime = '';

                        document.getElementById('counsellorRegName').textContent = regName || ('Registration #' + regId);

                        document.getElementById('counsellorStaffId').value = '';

                        document.getElementById('counsellorUnlockPreviousSlots').checked = false;

                        var today = new Date().toISOString().slice(0, 10);

                        document.getElementById('counsellorDate').value = today;

                        document.getElementById('counsellorListNone').classList.add('hidden');

                        document.getElementById('counsellorSlotSection').classList.add('hidden');

                        document.getElementById('counsellorSlotGrid').innerHTML = '';

                        document.getElementById('assignCounsellorBtn').disabled = true;

                        loadCounsellorList();

                        document.getElementById('counsellorModal').classList.remove('hidden');

                    }

                    function loadCounsellorList() {

                        var date = document.getElementById('counsellorDate').value || new Date().toISOString().slice(0, 10);

                        var sel = document.getElementById('counsellorStaffId');

                        var none = document.getElementById('counsellorListNone');

                        sel.innerHTML = '<option value="">— Choose specialist —</option>';

                        none.classList.add('hidden');

                        document.getElementById('counsellorSlotSection').classList.add('hidden');

                        document.getElementById('counsellorSlotGrid').innerHTML = '';

                        counsellorSelectedTime = '';

                        document.getElementById('assignCounsellorBtn').disabled = true;

                        fetch('get_in_office_counsellors.php?counselling_date=' + encodeURIComponent(date))

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok && data.counsellors && data.counsellors.length > 0) {

                                    data.counsellors.forEach(function (c) {

                                        var opt = document.createElement('option');

                                        opt.value = c.staff_id;

                                        var label = c.full_name || 'Specialist';

                                        if (c.department && String(c.department).trim() !== '') {

                                            label += ' – ' + String(c.department).trim();

                                        }

                                        opt.textContent = label;

                                        sel.appendChild(opt);

                                    });

                                } else {

                                    none.classList.remove('hidden');

                                }

                            })

                            .catch(function () { none.classList.remove('hidden'); });

                    }

                    function loadCounsellorSlots() {

                        var date = document.getElementById('counsellorDate').value;

                        var staffId = document.getElementById('counsellorStaffId').value;

                        var unlockPrevious = document.getElementById('counsellorUnlockPreviousSlots').checked ? '1' : '0';

                        var section = document.getElementById('counsellorSlotSection');

                        var grid = document.getElementById('counsellorSlotGrid');

                        var noneEl = document.getElementById('counsellorSlotNone');

                        counsellorSelectedTime = '';

                        document.getElementById('assignCounsellorBtn').disabled = true;

                        if (!date || !staffId) {

                            section.classList.add('hidden');

                            return;

                        }

                        grid.innerHTML = '<p class="text-slate-500 col-span-3 py-4">Loading slots…</p>';

                        section.classList.remove('hidden');

                        noneEl.classList.add('hidden');

                        var now = new Date();

                        var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');

                        var nowParam = (date === todayStr && unlockPrevious === '0') ? ('&now=' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0')) : '';

                        fetch('get_counselling_available_slots.php?date=' + encodeURIComponent(date) + '&staff_id=' + encodeURIComponent(staffId) + '&unlock_previous=' + encodeURIComponent(unlockPrevious) + nowParam)

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                grid.innerHTML = '';

                                if (data.ok && data.slots && data.slots.length > 0) {

                                    data.slots.forEach(function (slot) {

                                        var card = document.createElement('button');

                                        card.type = 'button';

                                        card.className = 'counsellor-slot-card text-left px-4 py-3 rounded-xl border border-white/50 bg-white/50 hover:border-indigo-500 hover:bg-indigo-900/20 text-slate-600 hover:text-[#0a192f] transition flex flex-col gap-1';

                                        card.dataset.start = slot.start;

                                        card.dataset.end = slot.end;

                                        var durLabel = '30 minutes';

                                        if (deptDurations['Counselling']) {

                                            durLabel = deptDurations['Counselling'].session + ' minutes';

                                        }

                                        card.innerHTML = '<span class="font-bold text-sm flex items-center justify-between"><span>' + (slot.label || slot.start + ' – ' + slot.end) + '</span><span class="text-slate-500">🕐</span></span><span class="text-xs text-slate-500">' + durLabel + '</span>';

                                        card.onclick = function () {

                                            document.querySelectorAll('.counsellor-slot-card').forEach(function (c) {

                                                c.classList.remove('border-indigo-500', 'bg-indigo-100', 'text-indigo-800', 'ring-2', 'ring-indigo-500');

                                                c.classList.add('border-slate-300', 'text-slate-600');

                                            });

                                            this.classList.remove('border-slate-300', 'text-slate-600');

                                            this.classList.add('border-indigo-500', 'bg-indigo-100', 'text-indigo-800', 'ring-2', 'ring-indigo-500');

                                            counsellorSelectedTime = this.dataset.start;

                                            document.getElementById('assignCounsellorBtn').disabled = false;

                                        };

                                        grid.appendChild(card);

                                    });

                                } else {

                                    noneEl.classList.remove('hidden');

                                }

                            })

                            .catch(function () { noneEl.classList.remove('hidden'); grid.innerHTML = ''; });

                    }



                    document.getElementById('counsellorDate').addEventListener('change', function () {

                        loadCounsellorList();

                        if (document.getElementById('counsellorStaffId').value) loadCounsellorSlots();

                    });



                    document.getElementById('counsellorStaffId').addEventListener('change', function () {

                        if (!document.getElementById('counsellorDate').value || !this.value) {

                            document.getElementById('counsellorSlotSection').classList.add('hidden');

                            return;

                        }

                        loadCounsellorSlots();

                    });



                    document.getElementById('counsellorUnlockPreviousSlots').addEventListener('change', function () {

                        if (document.getElementById('counsellorStaffId').value && document.getElementById('counsellorDate').value) {

                            loadCounsellorSlots();

                        }

                    });



                    function closeCounsellorModal() {

                        document.getElementById('counsellorModal').classList.add('hidden');

                    }



                    function assignCounsellor() {

                        var staffId = document.getElementById('counsellorStaffId').value;

                        if (!staffId || counsellorRegId <= 0) {

                            alert('Please select a specialist.');

                            return;

                        }

                        if (!counsellorSelectedTime) {

                            alert('Please select a time slot.');

                            return;

                        }

                        var fd = new FormData();

                        fd.append('registration_id', counsellorRegId);

                        fd.append('counsellor_staff_id', staffId);

                        fd.append('counselling_date', document.getElementById('counsellorDate').value || new Date().toISOString().slice(0, 10));

                        fd.append('counselling_time', counsellorSelectedTime);

                        fetch('assign_counsellor.php', { method: 'POST', body: fd })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data.ok) {

                                    alert(data.message || 'Assigned.');

                                    closeCounsellorModal();

                                    window.location.reload();

                                } else {

                                    alert(data.message || 'Failed.');

                                }

                            })

                            .catch(function () { alert('Request failed.'); });

                    }



                    // Notes Modal Functions

                    function openNotesModal(regId, regName) {

                        document.getElementById('notesModalRegName').textContent = regName || ('Registration #' + regId);

                        document.getElementById('notesModalContent').innerHTML = '<p class="text-slate-500">Loading…</p>';

                        document.getElementById('notesModal').classList.remove('hidden');

                        fetch('get_registration_notes.php?registration_id=' + encodeURIComponent(regId))

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                var el = document.getElementById('notesModalContent');

                                if (!data.ok) {

                                    el.innerHTML = '<p class="text-red-400">' + (data.message || 'Could not load notes.') + '</p>';

                                    return;

                                }

                                var notes = data.notes || [];

                                var reg = data.registration || null;

                                function esc(s) { return String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

                                function nl(s) { return esc(s).replace(/\n/g, '<br>'); }

                                function hasVipFlag(notesArr) {

                                    if (!Array.isArray(notesArr)) return false;

                                    for (var i = 0; i < notesArr.length; i++) {

                                        var n = notesArr[i] || {};

                                        var fd = n.form_data;

                                        if (fd && typeof fd === 'object' && String(fd.vip || '') === '1') return true;

                                    }

                                    return false;

                                }

                                var vipBadge = '<span title="VIP" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 border border-amber-300 text-[10px] font-black uppercase tracking-wider">👑 VIP</span>';

                                var notesNameEl = document.getElementById('notesModalRegName');

                                var baseRegName = regName || ('Registration #' + regId);

                                var anyVip = hasVipFlag(notes);

                                if (notesNameEl) {

                                    notesNameEl.innerHTML = esc(baseRegName) + (anyVip ? (' ' + vipBadge) : '');

                                }

                                var html = '';

                                if (reg) {

                                    html += '<div class="mb-6 p-4 bg-slate-50 border border-slate-200 shadow-inner border border-slate-300 rounded-xl text-sm">';

                                    html += '<div class="font-medium text-slate-500 uppercase tracking-wider mb-2">Registration</div>';

                                    html += '<div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-slate-600">';

                                    if (reg.category) html += '<div><span class="text-slate-500">Category:</span> ' + esc(reg.category) + '</div>';

                                    if (reg.sport_type) html += '<div><span class="text-slate-500">Sport:</span> ' + esc(reg.sport_type) + '</div>';

                                    if (reg.visit_purpose) html += '<div><span class="text-slate-500">Visit purpose:</span> ' + esc(reg.visit_purpose) + '</div>';

                                    if (reg.referred_to_department) html += '<div><span class="text-cyan-400">Referred to:</span> ' + esc(reg.referred_to_department) + '</div>';

                                    html += '</div></div>';

                                }

                                if (notes.length === 0) {

                                    el.innerHTML = html + '<p class="text-slate-500">No counselling notes yet for this registration.</p>';

                                    return;

                                }

                                html += '<div class="space-y-4">';

                                notes.forEach(function (n) {

                                    var dateStr = n.note_date ? new Date(n.note_date).toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' }) : '—';

                                    var specialist = esc(n.specialist_name || '—');

                                    var referDept = esc(n.refer_to_department || '');

                                    var text = nl(n.note_text || '');

                                    var referLine = referDept ? '<div class="text-cyan-400 text-sm mb-2 font-medium">Referred to: ' + referDept + '</div>' : '';

                                    var formBlock = '';

                                    if (n.form_data && typeof n.form_data === 'object') {

                                        var fd = n.form_data;

                                        var packageVal = '';

                                        var packageBreakdown = n.package_breakdown && typeof n.package_breakdown === 'object' ? n.package_breakdown : null;

                                        if (fd.selected_package) {

                                            if (fd.selected_package === 'Custom_Package') {

                                                var cname = fd.custom_package_name && String(fd.custom_package_name).trim() ? String(fd.custom_package_name).trim() : 'Custom package';

                                                var cp = parseInt(fd.custom_physio_total, 10) || 0;

                                                var cs = parseInt(fd.custom_snc_total, 10) || 0;

                                                var cy = parseInt(fd.custom_psych_total, 10) || 0;

                                                var cd = parseInt(fd.custom_package_validity_days, 10) || 30;

                                                packageVal = cname + ' — Physio ' + cp + ', S&C ' + cs + ', Psych ' + cy + ' (' + cd + ' days)';

                                            } else {

                                                packageVal = String(fd.selected_package).replace(/_/g, ' ');

                                            }

                                        }

                                        formBlock = '<div class="mt-3 pt-3 border-t border-slate-200 text-sm space-y-2">';

                                        if (packageVal) {

                                            formBlock += '<div class="p-4 rounded-lg bg-amber-900/30 border-2 border-amber-500/60"><div class="text-amber-300 font-bold uppercase tracking-wider text-xs mb-1">Recommended package</div><div class="text-white font-semibold text-base">' + esc(packageVal) + '</div></div>';

                                        }

                                        if (packageBreakdown) {

                                            var pbPhys = parseInt(packageBreakdown.physio, 10) || 0;

                                            var pbSnc = parseInt(packageBreakdown.snc, 10) || 0;

                                            var pbPsych = parseInt(packageBreakdown.psych, 10) || 0;

                                            var pbTotal = parseInt(packageBreakdown.total, 10) || (pbPhys + pbSnc + pbPsych);

                                            var pbLabel = packageBreakdown.package_label ? esc(packageBreakdown.package_label) : '';

                                            var pbValidity = parseInt(packageBreakdown.validity_days, 10) || 0;



                                            formBlock += '<div class="p-4 rounded-lg bg-white border border-slate-200">';

                                            formBlock += '<div class="text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Package Session Breakdown</div>';

                                            if (pbLabel) {

                                                formBlock += '<div class="text-sm font-semibold text-slate-700 mb-3">' + pbLabel + '</div>';

                                            }

                                            formBlock += '<div class="grid grid-cols-1 sm:grid-cols-3 gap-2">';

                                            formBlock += '<div class="rounded-md border border-slate-200 px-3 py-2"><div class="text-[10px] uppercase tracking-wide text-slate-500">Physiotherapy</div><div class="text-base font-black text-slate-800">' + pbPhys + '</div></div>';

                                            formBlock += '<div class="rounded-md border border-slate-200 px-3 py-2"><div class="text-[10px] uppercase tracking-wide text-slate-500">Strength & Conditioning</div><div class="text-base font-black text-slate-800">' + pbSnc + '</div></div>';

                                            formBlock += '<div class="rounded-md border border-slate-200 px-3 py-2"><div class="text-[10px] uppercase tracking-wide text-slate-500">Psychology</div><div class="text-base font-black text-slate-800">' + pbPsych + '</div></div>';

                                            formBlock += '</div>';

                                            formBlock += '<div class="mt-3 text-xs text-slate-600"><span class="font-semibold">Total sessions:</span> ' + pbTotal + (pbValidity > 0 ? (' <span class="ml-2"><span class="font-semibold">Validity:</span> ' + pbValidity + ' day(s)</span>') : '') + '</div>';

                                            formBlock += '</div>';

                                        }

                                        var labels = { occupation: 'Occupation', other_occupation: 'Other occupation', department: 'Target department', physio_complaint: 'Chief complaint', problem_type: 'Type of problem', pain_area: 'Pain area', medical_history: 'Medical history', bio_assessment_category: 'Biomechanics category', snc_category: 'S&C category', snc_goals: 'S&C goals', integrated_goals: 'Integrated goals', referred_to: 'Referred to department', counsellor_remarks: 'Counsellor remarks', financial_consent: 'Financial consent', vip: 'VIP', vip_referred_by: 'VIP referred by' };

                                        ['occupation', 'other_occupation', 'department', 'physio_complaint', 'problem_type', 'pain_area', 'medical_history', 'bio_assessment_category', 'snc_category', 'snc_goals', 'integrated_goals', 'referred_to', 'counsellor_remarks'].forEach(function (k) {

                                            if (k === 'selected_package') return;

                                            var v = fd[k];

                                            if (v === undefined || v === null) return;

                                            if (Array.isArray(v)) v = v.join(', ');

                                            v = String(v).trim();

                                            if (v === '' || v === '0') return;

                                            var label = labels[k] || k;

                                            formBlock += '<div><span class="text-slate-500">' + esc(label) + ':</span> <span class="text-slate-600">' + nl(v) + '</span></div>';

                                        });

                                        if (fd.bio_tests && fd.bio_tests.length) formBlock += '<div><span class="text-slate-500">Bio tests:</span> <span class="text-slate-600">' + esc(fd.bio_tests.join(', ')) + '</span></div>';

                                        if (fd.psych_params && fd.psych_params.length) formBlock += '<div><span class="text-slate-500">Psychology params:</span> <span class="text-slate-600">' + esc(fd.psych_params.join(', ')) + '</span></div>';

                                        formBlock += '</div>';

                                    }

                                    html += '<div class="border border-slate-300 rounded-lg p-4 bg-slate-50 border border-slate-200 shadow-inner"><div class="flex justify-between text-sm text-slate-500 mb-2"><span>' + dateStr + '</span><span>' + specialist + '</span></div>' + referLine + '<div class="text-slate-600 text-sm">' + (text || '—') + '</div>' + formBlock + '</div>';

                                });

                                html += '</div>';

                                el.innerHTML = html;

                            })

                            .catch(function () {

                                document.getElementById('notesModalContent').innerHTML = '<p class="text-red-400">Request failed.</p>';

                            });

                    }



                    function closeNotesModal() {

                        document.getElementById('notesModal').classList.add('hidden');

                    }



                    function escapeHtml(s) {

                        if (s == null) return '';

                        var d = document.createElement('div');

                        d.textContent = s;

                        return d.innerHTML;

                    }



                    function formatDate(str) {

                        if (!str) return '—';

                        var d = new Date(str);

                        return isNaN(d.getTime()) ? str : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });

                    }



                    function formatDateTime(str) {

                        if (!str) return '';

                        var d = new Date(str);

                        return isNaN(d.getTime()) ? str : d.toLocaleString('en-IN', { dateStyle: 'short', timeStyle: 'short' });

                    }



                    // Frontdesk tabs: Walk-ins, Group Sessions, Reschedule

                    (function () {

                        var tabButtons = document.querySelectorAll('.frontdesk-tab-btn');

                        var walkinsPanel = document.getElementById('frontdeskWalkinsPanel');

                        var groupsPanel = document.getElementById('frontdeskGroupsPanel');

                        var reschedulePanel = document.getElementById('frontdeskReschedulePanel');

                        if (!tabButtons.length || !walkinsPanel || !groupsPanel || !reschedulePanel) return;



                        function setActiveTab(tab) {

                            var t = tab || 'walkins';

                            walkinsPanel.classList.toggle('hidden', t !== 'walkins');

                            groupsPanel.classList.toggle('hidden', t !== 'groups');

                            reschedulePanel.classList.toggle('hidden', t !== 'reschedule');



                            tabButtons.forEach(function (btn) {

                                var isActive = btn.getAttribute('data-tab') === t;

                                btn.classList.toggle('bg-[#005af5]', isActive);

                                btn.classList.toggle('text-white', isActive);

                                btn.classList.toggle('shadow-sm', isActive);

                                btn.classList.toggle('text-slate-600', !isActive);

                                btn.classList.toggle('hover:text-[#005af5]', !isActive);

                                btn.classList.toggle('hover:bg-white/80', !isActive);

                            });

                        }



                        tabButtons.forEach(function (btn) {

                            btn.addEventListener('click', function () {

                                setActiveTab(btn.getAttribute('data-tab') || 'walkins');

                            });

                        });



                        setActiveTab('walkins');

                    })();

                </script>



                <!-- Quick Reschedule modal (date + slots + confirm) -->

                <script>

                    var quickResRegId = 0;

                    var quickResStaffId = 0;

                    var quickResDefaultTime = '';

                    var quickResSelectedTime = '';



                    function closeQuickRescheduleModal() {

                        var modal = document.getElementById('quickRescheduleModal');

                        if (modal) {

                            modal.classList.add('hidden');

                            modal.style.display = 'none';

                        }

                    }



                    function openQuickRescheduleModal(regId, staffId, defaultDate, defaultTime, athleteName, reasonLabel) {

                        quickResRegId = parseInt(regId, 10) || 0;

                        quickResStaffId = parseInt(staffId, 10) || 0;

                        quickResDefaultTime = defaultTime || '';

                        quickResSelectedTime = '';



                        var modal = document.getElementById('quickRescheduleModal');

                        if (!modal) return;



                        var nameEl = document.getElementById('quickRescheduleAthleteName');

                        if (nameEl) nameEl.textContent = athleteName || ('Registration #' + regId);



                        var reasonEl = document.getElementById('quickRescheduleReason');

                        if (reasonEl) reasonEl.textContent = reasonLabel ? String(reasonLabel) : '';



                        var dateInput = document.getElementById('quickResDate');

                        var slotsEl = document.getElementById('quickResSlots');

                        var confirmBtn = document.getElementById('quickResConfirm');

                        if (!dateInput || !slotsEl || !confirmBtn) return;



                        var today = new Date().toISOString().slice(0, 10);

                        if (!canBackdate) dateInput.min = today;



                        if (defaultDate && String(defaultDate) >= today) {

                            dateInput.value = String(defaultDate);

                        } else {

                            dateInput.value = today;

                        }



                        confirmBtn.disabled = true;

                        slotsEl.innerHTML = '<p class="text-xs text-slate-500">Loading slots…</p>';



                        // Force-show in case CSS class toggling is disrupted for any reason.

                        modal.classList.remove('hidden');

                        modal.style.display = 'block';

                        loadQuickRescheduleSlots();

                    }



                    function loadQuickRescheduleSlots() {

                        var dateInput = document.getElementById('quickResDate');

                        var slotsEl = document.getElementById('quickResSlots');

                        var confirmBtn = document.getElementById('quickResConfirm');

                        if (!dateInput || !slotsEl || !confirmBtn) return;



                        var date = dateInput.value;

                        confirmBtn.disabled = true;

                        quickResSelectedTime = '';



                        if (!quickResStaffId || !date) {

                            slotsEl.innerHTML = '<p class="text-xs text-slate-500">Select a date.</p>';

                            return;

                        }



                        slotsEl.innerHTML = '<p class="text-xs text-slate-500">Loading slots…</p>';



                        var unlock = document.getElementById('quickResUnlock') && document.getElementById('quickResUnlock').checked;

                        var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(quickResStaffId) + '&date=' + encodeURIComponent(date);

                        if (unlock) url += '&override_same_day_deadline=1';

                        fetch(url, { credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (!data || !data.ok) {

                                    slotsEl.innerHTML = '<p class="text-xs text-red-500">Could not load slots.</p>';

                                    return;

                                }



                                var slots = data.slots || [];

                                if (slots.length === 0) {

                                    slotsEl.innerHTML = '<p class="text-xs text-slate-500">No slots available.</p>';

                                    return;

                                }



                                var wrap = document.createElement('div');

                                wrap.className = 'flex flex-wrap gap-2 justify-end';



                                slots.forEach(function (slot) {

                                    var btn = document.createElement('button');

                                    btn.type = 'button';

                                    btn.className = 'quick-res-slot-btn px-2 py-1 rounded-lg border border-slate-300 bg-white/60 hover:bg-blue-900/20 hover:border-blue-500 text-slate-600 text-xs transition';

                                    btn.textContent = slot.label;

                                    btn.dataset.time = slot.time;

                                    btn.onclick = function () {

                                        wrap.querySelectorAll('button[data-time]').forEach(function (b) {

                                            b.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800');

                                            b.classList.add('border-slate-300', 'text-slate-600');

                                        });

                                        btn.classList.remove('border-slate-300', 'text-slate-600');

                                        btn.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');

                                        quickResSelectedTime = slot.time;

                                        confirmBtn.disabled = false;

                                    };

                                    wrap.appendChild(btn);

                                });



                                slotsEl.innerHTML = '';

                                slotsEl.appendChild(wrap);



                                if (quickResDefaultTime) {

                                    wrap.querySelectorAll('button[data-time]').forEach(function (b) {

                                        if (b.dataset.time === quickResDefaultTime) b.click();

                                    });

                                }

                            })

                            .catch(function () {

                                slotsEl.innerHTML = '<p class="text-xs text-red-500">Request failed.</p>';

                            });

                    }



                    function confirmQuickReschedule() {

                        var dateInput = document.getElementById('quickResDate');

                        var confirmBtn = document.getElementById('quickResConfirm');

                        if (!dateInput || !confirmBtn) return;



                        var date = dateInput.value;

                        var appointmentTime = quickResSelectedTime;



                        if (!quickResRegId || !quickResStaffId || !date || !appointmentTime) {

                            alert('Select a date and time slot first.');

                            return;

                        }



                        confirmBtn.disabled = true;



                        var fd = new FormData();

                        fd.append('registration_id', quickResRegId);

                        fd.append('staff_id', quickResStaffId);

                        fd.append('appointment_date', date);

                        fd.append('appointment_time', appointmentTime);

                        var unlock = document.getElementById('quickResUnlock') && document.getElementById('quickResUnlock').checked;

                        if (unlock) {

                            fd.append('override_same_day_deadline', '1');

                            fd.append('override_booking_lead_time', '1');

                        }



                        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data && data.ok) {

                                    window.location.reload();

                                } else {

                                    alert((data && data.message) ? data.message : 'Reschedule failed.');

                                    confirmBtn.disabled = false;

                                }

                            })

                            .catch(function () {

                                alert('Request failed.');

                                confirmBtn.disabled = false;

                            });

                    }



                    function revokeStoppedSession(regId, btn) {

                        var id = parseInt(regId, 10) || 0;

                        if (!id) return;

                        if (!confirm('Revoke this stopped session and restore the original slot?')) return;



                        if (btn) btn.disabled = true;

                        var fd = new FormData();

                        fd.append('registration_id', String(id));



                        fetch('revoke_stopped_session.php', { method: 'POST', body: fd, credentials: 'same-origin' })

                            .then(function (r) { return r.json(); })

                            .then(function (data) {

                                if (data && data.ok) {

                                    var row = document.getElementById('reschedule-row-' + String(id));

                                    if (row) row.remove();

                                    window.location.reload();

                                } else {

                                    alert((data && data.message) ? data.message : 'Could not revoke stop.');

                                    if (btn) btn.disabled = false;

                                }

                            })

                            .catch(function () {

                                alert('Request failed.');

                                if (btn) btn.disabled = false;

                            });

                    }



                    document.addEventListener('DOMContentLoaded', function () {

                        var dateInput = document.getElementById('quickResDate');

                        if (!dateInput) return;

                        dateInput.addEventListener('change', function () {

                            var modal = document.getElementById('quickRescheduleModal');

                            if (modal && !modal.classList.contains('hidden')) {

                                loadQuickRescheduleSlots();

                            }

                        });

                    });



                    var currentRegDetailsId = 0;

                    var currentRegIsVip = false;

                    var detailsModalNeedsReload = false;



                    function showRegistrationDetails(regId) {

                        var content = document.getElementById('regDetailsContent');

                        var title = document.getElementById('regDetailsTitle');

                        var pkgSelect = document.getElementById('assignPackageSelect');



                        content.innerHTML = '<div class="animate-pulse flex space-y-4 flex-col"><div class="h-4 bg-slate-200 rounded w-3/4"></div><div class="h-4 bg-slate-200 rounded"></div><div class="h-4 bg-slate-200 rounded w-5/6"></div></div>';



                        fetch('ajax_get_registration_details.php?registration_id=' + regId)

                            .then(r => r.json())

                            .then(data => {

                                if (data.success) {

                                    var reg = data.registration;

                                    title.textContent = reg.full_name;

                                    currentRegIsVip = !!reg.is_vip;



                                    updateVipButtonUI();



                                    pkgSelect.value = '';

                                    document.getElementById('customPkgName').value = '';

                                    document.getElementById('customPkgSessions').value = '10';

                                    document.getElementById('customPkgMonths').value = '1';

                                    document.getElementById('customPkgStartDate').value = '';

                                    document.getElementById('customPkgAmount').value = '';

                                    updateCustomPkgEndDate();



                                    // Trigger visibility of custom package fields

                                    var customFields = document.getElementById('customPackageFields');

                                    customFields.classList.add('hidden');

                                    

                                    // Reset package config fields

                                    var pkgCfgFields = document.getElementById('packageConfigFields');

                                    if (pkgCfgFields) pkgCfgFields.classList.add('hidden');

                                    document.getElementById('pkgCfgEditId').value = '0';

                                    var defaultStaff = (reg && reg.allotted_staff_id) ? String(reg.allotted_staff_id) : '';
                                    var customStaffEl = document.getElementById('customPkgStaffId');
                                    if (customStaffEl) customStaffEl.value = defaultStaff;
                                    var pkgStaffEl = document.getElementById('pkgCfgStaffId');
                                    if (pkgStaffEl) pkgStaffEl.value = defaultStaff;



                                    var pkgsHtml = '';

                                    if (reg.assigned_packages && reg.assigned_packages.length > 0) {

                                        pkgsHtml = `

                                            <div class="mt-6 border-t border-slate-100 pt-4">

                                                <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Assigned Packages</h4>

                                                <div class="overflow-x-auto">

                                                    <table class="min-w-full divide-y divide-slate-100 text-sm">

                                                        <thead>

                                                            <tr class="text-left text-xs font-bold text-slate-400 uppercase">

                                                                <th class="pb-2">Package Name</th>

                                                                <th class="pb-2 text-center">Specialist</th>

                                                                <th class="pb-2 text-center">Sessions (Total/Comp/Rem)</th>

                                                                <th class="pb-2 text-center">Price</th>

                                                                <th class="pb-2 text-center">Installments</th>

                                                                <th class="pb-2 text-center">Validity</th>

                                                                <th class="pb-2 text-right">Actions</th>

                                                            </tr>

                                                        </thead>

                                                        <tbody class="divide-y divide-slate-100">

                                        `;

                                        reg.assigned_packages.forEach(function(pkg) {

                                            var pName = (pkg.package_name === 'custom_package' && pkg.custom_package_name) ? pkg.custom_package_name : (pkg.package_display_name || pkg.package_name);

                                            var start = pkg.package_start_date ? pkg.package_start_date : '—';

                                            var end = pkg.package_end_date ? pkg.package_end_date : '—';

                                            var price = parseFloat(pkg.package_amount || 0).toFixed(2);

                                            var isInst = parseInt(pkg.is_installment || '0', 10) === 1 || parseInt(pkg.total_installments || '1', 10) > 1;
                                            var totalInst = Math.max(1, parseInt(pkg.total_installments || '1', 10));
                                            var compInst = Math.max(0, parseInt(pkg.completed_installments || '0', 10));

                                            var instBadge = '';
                                            if (isInst) {
                                                if (compInst >= totalInst) {
                                                    instBadge = `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                                        ${compInst}/${totalInst} Paid
                                                    </span>`;
                                                } else {
                                                    instBadge = `<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200 shadow-sm" title="${compInst} of ${totalInst} installments completed">
                                                        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                                                        ${compInst}/${totalInst}
                                                    </span>`;
                                                }
                                            } else {
                                                instBadge = `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium text-slate-400 bg-slate-50 border border-slate-200">—</span>`;
                                            }

                                            var payBtn = '';
                                            if (isInst) {
                                                if (compInst < totalInst) {
                                                    var nextPart = compInst + 1;
                                                    payBtn = `
                                                        <a href="billing.php?pay=${currentRegDetailsId}&package_id=${pkg.id}" class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-2.5 py-1 text-xs font-bold transition shadow-sm" title="Pay installment ${nextPart} of ${totalInst}">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                                                            Pay (${nextPart}/${totalInst})
                                                        </a>
                                                    `;
                                                } else {
                                                    payBtn = `
                                                        <span class="inline-flex items-center gap-1 text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-2.5 py-1 text-xs font-bold">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                                            Paid
                                                        </span>
                                                    `;
                                                }
                                            } else {
                                                payBtn = `
                                                    <a href="billing.php?pay=${currentRegDetailsId}&package_id=${pkg.id}" class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-2.5 py-1 text-xs font-bold transition shadow-sm" title="Pay for this package">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                                                        Pay
                                                    </a>
                                                `;
                                            }

                                            pkgsHtml += `

                                                <tr class="text-slate-700">

                                                    <td class="py-2.5 font-bold text-[#0a192f]">${pName}</td>

                                                    <td class="py-2.5 text-center text-xs font-semibold text-slate-700">${pkg.specialist_name ? escapeHtml(pkg.specialist_name) : '<span class="text-slate-400 italic">Unassigned</span>'}</td>

                                                    <td class="py-2.5 text-center font-semibold text-slate-600">${pkg.total_sessions} / <span class="text-blue-600">${pkg.completed_sessions}</span> / <span class="text-green-600">${pkg.remaining_sessions}</span></td>

                                                    <td class="py-2.5 text-center font-bold text-slate-700">Rs. ${price}</td>

                                                    <td class="py-2.5 text-center">${instBadge}</td>

                                                    <td class="py-2.5 text-center text-xs text-slate-500 font-medium">${start} to ${end}</td>

                                                    <td class="py-2.5 text-right space-x-1.5 whitespace-nowrap">
                                                        <button type="button" onclick='editAssignedPackage(${JSON.stringify(pkg)})' class="bg-blue-50 hover:bg-blue-100 text-blue-600 rounded-lg px-2.5 py-1 text-xs font-bold transition">Edit</button>
                                                        ${payBtn}
                                                        <button type="button" onclick="removeAssignedPackage(${pkg.id}, event)" class="bg-red-50 hover:bg-red-100 text-red-600 rounded-lg px-2.5 py-1 text-xs font-bold transition">Delete</button>
                                                    </td>

                                                </tr>

                                            `;

                                        });

                                        pkgsHtml += `

                                                        </tbody>

                                                    </table>

                                                </div>

                                            </div>

                                        `;

                                    } else {

                                        pkgsHtml = `

                                            <div class="mt-6 border-t border-slate-100 pt-4">

                                                <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-2">Assigned Packages</h4>

                                                <p class="text-xs text-slate-400 italic">No packages assigned to this user.</p>

                                            </div>

                                        `;

                                    }



                                    var html = `

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                                            <div class="space-y-4">

                                                <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider">Personal Information</h4>

                                                <div class="space-y-2 text-sm">

                                                    <p><span class="font-semibold text-slate-400">Category:</span> ${reg.category || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">Gender:</span> ${reg.gender || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">DOB:</span> ${reg.dob || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">Phone:</span> ${reg.phone || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">Email:</span> ${reg.email || '—'}</p>

                                                </div>

                                                

                                                <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider mt-6">Address</h4>

                                                <div class="space-y-2 text-sm text-slate-600">

                                                    <p>${reg.address || ''}</p>

                                                    <p>${reg.city || ''}${reg.state ? ', ' + reg.state : ''} ${reg.postal_code || ''}</p>

                                                </div>

                                            </div>

                                            

                                            <div class="space-y-4">

                                                <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider">Visit Information</h4>

                                                <div class="space-y-2 text-sm">

                                                    <p><span class="font-semibold text-slate-400">Purpose:</span> ${reg.visit_purpose || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">Sport:</span> ${reg.sport_type || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">Referred by:</span> ${reg.referred_by || '—'}</p>

                                                    <p><span class="font-semibold text-slate-400">Registered on:</span> ${formatDate(reg.reg_date)}</p>

                                                </div>



                                                <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider mt-6">Contacts</h4>

                                                <div class="space-y-3">

                                                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-100">

                                                        <p class="text-[10px] font-bold text-slate-400 uppercase">Coach</p>

                                                        <p class="text-sm font-semibold">${reg.coach_name || '—'}</p>

                                                        <p class="text-xs text-slate-500">${reg.coach_phone || ''} ${reg.coach_email ? ' | ' + reg.coach_email : ''}</p>

                                                    </div>

                                                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-100">

                                                        <p class="text-[10px] font-bold text-slate-400 uppercase">Coordinator</p>

                                                        <p class="text-sm font-semibold">${reg.coordinator_name || '—'}</p>

                                                        <p class="text-xs text-slate-500">${reg.coordinator_phone || ''} ${reg.coordinator_email ? ' | ' + reg.coordinator_email : ''}</p>

                                                    </div>

                                                </div>

                                            </div>

                                        </div>



                                        <div class="mt-6 border-t border-slate-100 pt-4">

                                            <h4 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-2">Detailed Info</h4>

                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">

                                                <div class="p-3 rounded-lg bg-blue-50/50 border border-blue-100">

                                                    <p class="text-[10px] font-bold text-blue-400 uppercase">Strong Areas</p>

                                                    <p class="text-slate-600">${reg.strong_areas || '—'}</p>

                                                </div>

                                                <div class="p-3 rounded-lg bg-amber-50/50 border border-amber-100">

                                                    <p class="text-[10px] font-bold text-amber-400 uppercase">Referred to Department</p>

                                                    <p class="text-slate-600">${reg.referred_to_department || '—'}</p>

                                                </div>

                                            </div>

                                        </div>



                                        ${pkgsHtml}

                                    `;

                                    content.innerHTML = html;

                                } else {

                                    content.innerHTML = '<p class="text-red-500">' + (data.message || 'Failed to load details.') + '</p>';

                                }

                            })

                            .catch(err => {

                                content.innerHTML = '<p class="text-red-500">Error loading details.</p>';

                            });

                    }



                    function openRegistrationDetailsModal(regId) {

                        currentRegDetailsId = regId;

                        detailsModalNeedsReload = false;

                        document.getElementById('registrationDetailsModal').classList.remove('hidden');

                        showRegistrationDetails(regId);

                    }



                    function closeRegistrationDetailsModal() {

                        document.getElementById('registrationDetailsModal').classList.add('hidden');

                        if (detailsModalNeedsReload) {

                            location.reload();

                        }

                    }

                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape') {
                            var rModal = document.getElementById('registrationDetailsModal');
                            if (rModal && !rModal.classList.contains('hidden')) {
                                closeRegistrationDetailsModal();
                            }
                        }
                    });



                    function updateVipButtonUI() {

                        var vipBtn = document.getElementById('markVipBtn');

                        if (currentRegIsVip) {

                            vipBtn.textContent = 'Remove VIP Status';

                            vipBtn.classList.remove('bg-amber-500', 'hover:bg-amber-600');

                            vipBtn.classList.add('bg-slate-500', 'hover:bg-slate-600');

                        } else {

                            vipBtn.textContent = 'Mark as VIP';

                            vipBtn.classList.remove('bg-slate-500', 'hover:bg-slate-600');

                            vipBtn.classList.add('bg-amber-500', 'hover:bg-amber-600');

                        }

                    }



                    function toggleVipStatus() {

                        var newStatus = !currentRegIsVip;

                        fetch('ajax_mark_vip.php', {

                            method: 'POST',

                            headers: { 'Content-Type': 'application/json' },

                            body: JSON.stringify({ registration_id: currentRegDetailsId, is_vip: newStatus })

                        })

                            .then(r => r.json())

                            .then(data => {

                                if (data.success) {

                                    currentRegIsVip = newStatus;

                                    updateVipButtonUI();

                                    // Optional: Update the UI in the background table if needed, 

                                    // but a simple reload or just modal update is fine for now.

                                    alert(data.message);

                                } else {

                                    alert(data.message || 'Operation failed');

                                }

                            });

                    }



                    function editAssignedPackage(pkg) {
                        // Set the package select to the assigned package
                        var pkgSelect = document.getElementById('assignPackageSelect');
                        pkgSelect.value = pkg.package_id;
                        
                        // Show config fields
                        var configFields = document.getElementById('packageConfigFields');
                        configFields.classList.remove('hidden');
                        
                        // Hide custom fields if visible
                        var customFields = document.getElementById('customPackageFields');
                        if (customFields) customFields.classList.add('hidden');
                        
                        // Set edit ID
                        document.getElementById('pkgCfgEditId').value = pkg.id;
                        
                        // Populate fields with existing data
                        document.getElementById('pkgCfgStartDate').value = pkg.package_start_date || '';
                        document.getElementById('pkgCfgMonths').value = pkg.custom_total_months || '1';
                        document.getElementById('pkgCfgSessions').value = pkg.total_sessions || '';
                        
                        // Calculate discount from base vs actual
                        var selectedOption = pkgSelect.options[pkgSelect.selectedIndex];
                        var basePrice = selectedOption ? parseFloat(selectedOption.getAttribute('data-price') || 0) : 0;
                        document.getElementById('pkgCfgBaseAmount').value = basePrice.toFixed(2);
                        
                        var actualAmount = parseFloat(pkg.package_amount || 0);
                        var discount = 0;
                        if (basePrice > 0 && actualAmount < basePrice) {
                            discount = ((basePrice - actualAmount) / basePrice * 100);
                        }
                        document.getElementById('pkgCfgDiscount').value = discount.toFixed(2);
                        document.getElementById('pkgCfgFinalAmount').value = actualAmount.toFixed(2);
                        
                        var optInstCheck = document.getElementById('pkgCfgOptInstallment');
                        var optInstWrap = document.getElementById('pkgCfgInstallmentWrap');
                        var totalInstInput = document.getElementById('pkgCfgTotalInstallments');
                        var isInst = parseInt(pkg.is_installment || '0', 10) === 1 || parseInt(pkg.total_installments || '1', 10) > 1;
                        if (optInstCheck) optInstCheck.checked = isInst;
                        if (optInstWrap) optInstWrap.classList.toggle('hidden', !isInst);
                        if (totalInstInput) totalInstInput.value = pkg.total_installments || '3';

                        var pkgStaffEl = document.getElementById('pkgCfgStaffId');
                        if (pkgStaffEl) pkgStaffEl.value = (pkg.staff_id && pkg.staff_id > 0) ? String(pkg.staff_id) : '';

                        // Update end date label
                        updatePkgCfgEndDate();
                        
                        // Scroll config into view
                        configFields.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }

                    function assignPackageFromDetails() {

                        var pkgSelect = document.getElementById('assignPackageSelect');

                        var pkgId = pkgSelect.value;

                        if (!pkgId) {

                            alert('Please select a package first.');

                            return;

                        }



                        var selectedOption = pkgSelect.options[pkgSelect.selectedIndex];

                        var isCustom = selectedOption && selectedOption.getAttribute('data-name') === 'custom_package';



                        var editId = parseInt(document.getElementById('pkgCfgEditId').value || '0', 10);

                        var payload = {

                            action: 'assign',

                            registration_id: currentRegDetailsId,

                            package_id: pkgId,

                            completed_sessions: 0,

                            remaining_sessions: 0

                        };

                        if (editId > 0) {
                            payload.user_package_id = editId;
                        }



                        if (isCustom) {

                            var customPkgName = document.getElementById('customPkgName').value.trim();

                            var customPkgSessions = parseInt(document.getElementById('customPkgSessions').value, 10);

                            var customPkgMonths = parseInt(document.getElementById('customPkgMonths').value, 10);

                            var customPkgStartDate = document.getElementById('customPkgStartDate').value;

                            var customPkgAmount = parseFloat(document.getElementById('customPkgAmount').value);



                            if (!customPkgName) {

                                alert('Please enter the Package Name.');

                                return;

                            }

                            if (isNaN(customPkgSessions) || customPkgSessions < 1) {

                                alert('Please enter a valid number of sessions (at least 1).');

                                return;

                            }

                            if (!customPkgStartDate) {

                                alert('Please select a Package Start Date.');

                                return;

                            }

                            if (isNaN(customPkgAmount) || customPkgAmount < 0) {

                                alert('Please enter a valid Package Amount (0 or greater).');

                                return;

                            }



                            payload.is_custom = true;

                            payload.custom_package_name = customPkgName;

                            payload.total_sessions = customPkgSessions;

                            payload.custom_total_months = customPkgMonths;

                            payload.package_start_date = customPkgStartDate;

                            payload.package_amount = customPkgAmount;

                            var customStaff = document.getElementById('customPkgStaffId') ? parseInt(document.getElementById('customPkgStaffId').value, 10) : 0;
                            if (!isNaN(customStaff) && customStaff > 0) {
                                payload.staff_id = customStaff;
                            }

                        }

                        // Apply package config fields for non-custom packages
                        var configFields = document.getElementById('packageConfigFields');
                        if (configFields && !configFields.classList.contains('hidden') && !isCustom) {
                            var cfgStartDate = document.getElementById('pkgCfgStartDate').value;
                            var cfgMonths = parseInt(document.getElementById('pkgCfgMonths').value, 10) || 1;
                            var cfgSessions = parseInt(document.getElementById('pkgCfgSessions').value, 10);
                            var cfgFinalAmount = parseFloat(document.getElementById('pkgCfgFinalAmount').value);
                            
                            if (cfgStartDate) payload.package_start_date = cfgStartDate;
                            payload.custom_total_months = cfgMonths;
                            if (!isNaN(cfgSessions) && cfgSessions > 0) payload.total_sessions = cfgSessions;
                            if (!isNaN(cfgFinalAmount) && cfgFinalAmount >= 0) payload.package_amount = cfgFinalAmount;

                            var optInstCheck = document.getElementById('pkgCfgOptInstallment');
                            var totalInstInput = document.getElementById('pkgCfgTotalInstallments');
                            if (optInstCheck && optInstCheck.checked) {
                                payload.is_installment = 1;
                                payload.total_installments = parseInt(totalInstInput ? totalInstInput.value : '3', 10) || 3;
                            } else {
                                payload.is_installment = 0;
                                payload.total_installments = 1;
                            }

                            var cfgStaff = document.getElementById('pkgCfgStaffId') ? parseInt(document.getElementById('pkgCfgStaffId').value, 10) : 0;
                            if (!isNaN(cfgStaff) && cfgStaff > 0) {
                                payload.staff_id = cfgStaff;
                            }
                        }



                        fetch('ajax_assign_user_package.php', {



                            method: 'POST',



                            headers: { 'Content-Type': 'application/json' },



                            body: JSON.stringify(payload)



                        })



                            .then(r => r.json())



                            .then(data => {



                                if (data.success) {



                                    detailsModalNeedsReload = true;



                                    alert(data.message || 'Package assigned successfully.');

                                    // Reset edit state
                                    document.getElementById('pkgCfgEditId').value = '0';
                                    var cfgF = document.getElementById('packageConfigFields');
                                    if (cfgF) cfgF.classList.add('hidden');

                                    showRegistrationDetails(currentRegDetailsId);



                                } else {



                                    alert(data.message || 'Failed to assign package.');



                                }



                            });



                        }



                        function removeAssignedPackage(userPackageId, event) {



                            if (event) event.preventDefault();



                            if (!confirm('Are you sure you want to remove this package assignment?')) {



                                return;



                            }



                            fetch('ajax_assign_user_package.php?action=delete', {



                                method: 'POST',



                                headers: { 'Content-Type': 'application/json' },



                                body: JSON.stringify({ user_package_id: userPackageId })



                            })



                            .then(r => r.json())



                            .then(data => {



                                if (data.success) {



                                    detailsModalNeedsReload = true;



                                    alert(data.message || 'Package removed successfully.');



                                    showRegistrationDetails(currentRegDetailsId);



                                } else {



                                    alert(data.message || 'Failed to remove package.');



                                }



                            })



                            .catch(err => {



                                alert('Error removing package.');



                            });

                    }



                    function refreshWalkinUrgencyUI() {

                        var nowSec = Math.floor(Date.now() / 1000);

                        var urgentCount = 0;

                        document.querySelectorAll('tr.walkin-reg-row').forEach(function (row) {

                            var unattended = row.getAttribute('data-unattended') === '1';

                            var apptTsRaw = row.getAttribute('data-selected-appt-ts');

                            var apptTs = apptTsRaw ? parseInt(apptTsRaw, 10) : NaN;

                            var regTsRaw = row.getAttribute('data-reg-ts');

                            var regTs = regTsRaw ? parseInt(regTsRaw, 10) : NaN;



                            var label = row.querySelector('.walkin-wait-label');

                            if (!unattended) {

                                if (label) { label.classList.add('hidden'); label.textContent = ''; }

                                row.classList.remove('urgent-glow');

                                return;

                            }



                            var baseTs = isFinite(apptTs) ? apptTs : regTs;

                            if (!isFinite(baseTs)) {

                                if (label) { label.classList.add('hidden'); label.textContent = ''; }

                                row.classList.remove('urgent-glow');

                                return;

                            }



                            var waitMins = Math.floor((nowSec - baseTs) / 60);

                            var isUrgent = waitMins > 10;

                            if (isUrgent) urgentCount++;



                            if (label) {

                                if (isUrgent) {

                                    label.classList.remove('hidden');

                                    label.textContent = '🕒 Waiting ' + waitMins + 'm';

                                } else {

                                    label.classList.add('hidden');

                                    label.textContent = '';

                                }

                            }

                            row.classList.toggle('urgent-glow', isUrgent);

                        });



                        var sidebarBadge = document.getElementById('registrationsUrgentBadge');

                        if (sidebarBadge) {

                            sidebarBadge.textContent = String(urgentCount);

                            sidebarBadge.classList.toggle('hidden', urgentCount <= 0);

                            sidebarBadge.classList.toggle('inline-flex', urgentCount > 0);

                        }

                        var tabBadge = document.getElementById('walkinsUrgentTabBadge');

                        if (tabBadge) {

                            tabBadge.textContent = String(urgentCount);

                            tabBadge.classList.toggle('hidden', urgentCount <= 0);

                            tabBadge.classList.toggle('inline-flex', urgentCount > 0);

                        }

                    }



                    function updateCustomPkgEndDate() {

                        var startDateVal = document.getElementById('customPkgStartDate').value;

                        var monthsVal = parseInt(document.getElementById('customPkgMonths').value, 10) || 1;

                        var label = document.getElementById('customPkgEndDateLabel');

                        if (!startDateVal) {

                            label.textContent = '—';

                            return;

                        }

                        var startDate = new Date(startDateVal);

                        if (isNaN(startDate.getTime())) {

                            label.textContent = '—';

                            return;

                        }

                        var endDate = new Date(startDate);

                        endDate.setMonth(startDate.getMonth() + monthsVal);

                        

                        var options = { year: 'numeric', month: 'long', day: 'numeric' };

                        label.textContent = endDate.toLocaleDateString('en-US', options);

                    }



                    function updatePkgCfgEndDate() {
                        var startDateVal = document.getElementById('pkgCfgStartDate').value;
                        var monthsVal = parseInt(document.getElementById('pkgCfgMonths').value, 10) || 1;
                        var label = document.getElementById('pkgCfgEndDateLabel');
                        if (!startDateVal) { label.textContent = '—'; return; }
                        var startDate = new Date(startDateVal);
                        if (isNaN(startDate.getTime())) { label.textContent = '—'; return; }
                        var endDate = new Date(startDate);
                        endDate.setMonth(startDate.getMonth() + monthsVal);
                        var options = { year: 'numeric', month: 'long', day: 'numeric' };
                        label.textContent = endDate.toLocaleDateString('en-US', options);
                    }

                    function recalcPkgCfgFinalAmount() {
                        var baseAmount = parseFloat(document.getElementById('pkgCfgBaseAmount').value) || 0;
                        var discount = parseFloat(document.getElementById('pkgCfgDiscount').value) || 0;
                        discount = Math.max(0, Math.min(100, discount));
                        var finalAmount = baseAmount - (baseAmount * discount / 100);
                        document.getElementById('pkgCfgFinalAmount').value = finalAmount.toFixed(2);
                    }

                    document.addEventListener('DOMContentLoaded', function () {

                        refreshWalkinUrgencyUI();

                        setInterval(refreshWalkinUrgencyUI, 20000);



                        var optInstEl = document.getElementById('pkgCfgOptInstallment');
                        var optInstWrapEl = document.getElementById('pkgCfgInstallmentWrap');
                        if (optInstEl && optInstWrapEl) {
                            optInstEl.addEventListener('change', function () {
                                optInstWrapEl.classList.toggle('hidden', !optInstEl.checked);
                            });
                        }
                        var assignPkgSelect = document.getElementById('assignPackageSelect');

                        var customFields = document.getElementById('customPackageFields');

                        var startDateInput = document.getElementById('customPkgStartDate');

                        var monthsSelect = document.getElementById('customPkgMonths');

                        var packageConfigFields = document.getElementById('packageConfigFields');



                        if (assignPkgSelect && customFields) {

                            assignPkgSelect.addEventListener('change', function () {

                                var selectedOption = assignPkgSelect.options[assignPkgSelect.selectedIndex];

                                var isCustom = selectedOption && selectedOption.getAttribute('data-name') === 'custom_package';

                                var pkgId = assignPkgSelect.value;

                                // Reset edit ID when changing dropdown manually
                                document.getElementById('pkgCfgEditId').value = '0';

                                if (isCustom) {

                                    customFields.classList.remove('hidden');

                                    if (packageConfigFields) packageConfigFields.classList.add('hidden');

                                    if (!startDateInput.value) {

                                        var today = new Date();

                                        var yyyy = today.getFullYear();

                                        var mm = String(today.getMonth() + 1).padStart(2, '0');

                                        var dd = String(today.getDate()).padStart(2, '0');

                                        startDateInput.value = yyyy + '-' + mm + '-' + dd;

                                    }

                                    updateCustomPkgEndDate();

                                } else if (pkgId) {

                                    customFields.classList.add('hidden');

                                    if (packageConfigFields) {
                                        packageConfigFields.classList.remove('hidden');
                                        
                                        // Pre-fill with package defaults
                                        var sessions = parseInt(selectedOption.getAttribute('data-sessions') || '0', 10);
                                        var price = parseFloat(selectedOption.getAttribute('data-price') || '0');
                                        
                                        document.getElementById('pkgCfgSessions').value = sessions;
                                        document.getElementById('pkgCfgBaseAmount').value = price.toFixed(2);
                                        document.getElementById('pkgCfgDiscount').value = '0';
                                        document.getElementById('pkgCfgFinalAmount').value = price.toFixed(2);
                                        
                                        // Set today as default start date
                                        var today2 = new Date();
                                        var y2 = today2.getFullYear();
                                        var m2 = String(today2.getMonth() + 1).padStart(2, '0');
                                        var d2 = String(today2.getDate()).padStart(2, '0');
                                        document.getElementById('pkgCfgStartDate').value = y2 + '-' + m2 + '-' + d2;
                                        
                                        // Guess months from duration_info
                                        var durInfo = (selectedOption.getAttribute('data-duration') || '').toLowerCase();
                                        var pkgNameLower = (selectedOption.getAttribute('data-name') || '').toLowerCase();
                                        var guessMonths = 1;
                                        var mMatch;
                                        if ((mMatch = durInfo.match(/(\d+)\s*month/)) || (mMatch = pkgNameLower.match(/(\d+)\s*month/)) || (mMatch = pkgNameLower.match(/(\d+)month/))) {
                                            guessMonths = parseInt(mMatch[1], 10);
                                        } else if (pkgNameLower.indexOf('1week') !== -1 || durInfo.indexOf('1 week') !== -1) {
                                            guessMonths = 1;
                                        } else if (pkgNameLower.indexOf('15day') !== -1 || durInfo.indexOf('15 day') !== -1) {
                                            guessMonths = 1;
                                        }
                                        document.getElementById('pkgCfgMonths').value = String(guessMonths);
                                        
                                        updatePkgCfgEndDate();
                                    }

                                } else {

                                    customFields.classList.add('hidden');

                                    if (packageConfigFields) packageConfigFields.classList.add('hidden');

                                }

                            });

                        }



                        if (startDateInput) {

                            startDateInput.addEventListener('change', updateCustomPkgEndDate);

                        }

                        if (monthsSelect) {

                            monthsSelect.addEventListener('change', updateCustomPkgEndDate);

                        }

                        // Package config fields event listeners
                        var pkgCfgStartDate = document.getElementById('pkgCfgStartDate');
                        var pkgCfgMonths = document.getElementById('pkgCfgMonths');
                        var pkgCfgDiscount = document.getElementById('pkgCfgDiscount');
                        var pkgCfgFinalAmount = document.getElementById('pkgCfgFinalAmount');

                        if (pkgCfgStartDate) pkgCfgStartDate.addEventListener('change', updatePkgCfgEndDate);
                        if (pkgCfgMonths) pkgCfgMonths.addEventListener('change', updatePkgCfgEndDate);
                        if (pkgCfgDiscount) pkgCfgDiscount.addEventListener('input', recalcPkgCfgFinalAmount);

                    });

                </script>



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



                            mobileMenuBtn.addEventListener('click', function (e) {

                                e.preventDefault();

                                e.stopPropagation();

                                toggleSidebar();

                            });

                            sidebarBackdrop.addEventListener('click', toggleSidebar);

                        }

                    });



                    function renewPackage(regId) {

                        if (!confirm('Are you sure you want to renew this package? A new bill will be created.')) return;



                        var fd = new FormData();

                        fd.append('registration_id', regId);



                        fetch('ajax_renew_package.php', { method: 'POST', body: fd })

                            .then(r => r.json())

                            .then(data => {

                                if (data.success) {

                                    window.location.href = 'billing.php?pay=' + data.new_id;

                                } else {

                                    alert(data.message || 'Renewal failed');

                                }

                            })

                            .catch(err => {

                                console.error(err);

                                alert('An error occurred during renewal');

                            });

                    }

                    function toggleUserPackageHistory(regId) {
                        var historyRow = document.getElementById('pkg-history-' + regId);
                        var chevron = document.getElementById('pkg-chevron-' + regId);
                        if (historyRow) {
                            historyRow.classList.toggle('hidden');
                            if (chevron) {
                                chevron.classList.toggle('rotate-180');
                            }
                        }
                    }

                    function filterUserPackagesTable() {
                        var input = document.getElementById('userPackageSearchInput');
                        if (!input) return;
                        var filter = input.value.toLowerCase().trim();
                        var userRows = document.querySelectorAll('.user-pkg-main-row');
                        
                        userRows.forEach(function(row) {
                            var regId = row.getAttribute('data-reg-id');
                            var historyRow = document.getElementById('pkg-history-' + regId);
                            var searchStr = row.getAttribute('data-search-text') || row.innerText.toLowerCase();
                            
                            if (searchStr.indexOf(filter) > -1) {
                                row.style.display = '';
                            } else {
                                row.style.display = 'none';
                                if (historyRow) {
                                    historyRow.classList.add('hidden');
                                    var chevron = document.getElementById('pkg-chevron-' + regId);
                                    if (chevron) chevron.classList.remove('rotate-180');
                                }
                            }
                        });
                    }



                    document.addEventListener('DOMContentLoaded', function () {

                        var kpiPackages = document.getElementById('kpi-packages-card');

                        if (kpiPackages) {

                            kpiPackages.addEventListener('click', function () {

                                var panel = document.getElementById('packagesPanel');

                                if (panel) {

                                    panel.classList.toggle('hidden');

                                    if (!panel.classList.contains('hidden')) {

                                        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });

                                    }

                                }

                            });

                        }

                    });



                    function filterWalkinTable() {

                        var input = document.getElementById('walkinSearchInput');

                        var filter = input.value.toLowerCase();

                        var rows = document.querySelectorAll('.walkin-reg-row');



                        rows.forEach(function (row) {

                            // Check Name, Phone, and Category cells (0, 3, 1 respectively)

                            var cells = row.getElementsByTagName('td');

                            if (cells.length > 0) {

                                var name = cells[0].textContent || cells[0].innerText;

                                var category = cells[1].textContent || cells[1].innerText;

                                var phone = cells[3].textContent || cells[3].innerText;



                                var query = (name + " " + category + " " + phone).toLowerCase();



                                if (query.indexOf(filter) > -1) {

                                    row.style.display = "";

                                } else {

                                    row.style.display = "none";

                                }

                            }

                        });

                    }

                </script>

</body>



</html>

<?php

if (isset($conn))

    $conn->close();

?>

