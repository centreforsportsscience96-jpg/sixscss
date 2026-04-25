<?php
ini_set('display_errors', 1);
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

$staff_id = null;
$is_physio_specialist = false;
$is_snc_specialist = false;
$is_biomech_specialist = false;
$is_psych_specialist = false;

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
        foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
            $dept_name = strtolower(trim((string) ($mapped_department['name'] ?? '')));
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
        }
    }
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
    $specialist_where = "COALESCE(r.appointment_status,'') IN ('Allotted','Extended')
        AND LOWER(TRIM(COALESCE(r.category,''))) != 'intern'
        AND r.allotted_staff_id = " . (int)$staff_id;
    $res = $conn->query("
        SELECT r.*, s.full_name AS specialist_name, s.department
        FROM registrations r
        LEFT JOIN staff s ON s.staff_id = r.allotted_staff_id
        WHERE {$specialist_where}
        ORDER BY r.appointment_date DESC, r.appointment_time DESC, r.reg_date DESC
    ");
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
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php
    $nav_active = 'reports';
    $has_internship_coordinator_permission = false;
    $can_mentor = false;
    include __DIR__ . '/includes/specialist_sidebar.php';
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Reports</h1>
                    <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest mt-1">Specialist</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="text-right hidden sm:block">
                    <p class="text-xs font-black text-slate-800 tracking-tight leading-tight"><?php echo htmlspecialchars($current_user_name); ?></p>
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

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50">
                    <h2 class="text-lg font-bold text-[#0a192f]">Clients Assigned to You</h2>
                    <p class="text-slate-500 text-sm mt-1">Open a record and click Fill Report to add session notes.</p>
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
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php if (!empty($specialist_list)): ?>
                                <?php foreach ($specialist_list as $row): ?>
                                    <?php
                                    $purpose = trim((string)($row['visit_purpose'] ?? ''));
                                    $sport = trim((string)($row['sport_type'] ?? ''));
                                    if ($sport !== '') {
                                        $purpose = $sport . ($purpose !== '' ? ' - ' . $purpose : '');
                                    }

                                    $reg_id = (int)($row['id'] ?? 0);
                                    $session_staff_id = (int) ($row['allotted_staff_id'] ?? 0);
                                    $session_assigned_dept_id = (int) ($row['allotted_department_id'] ?? 0);
                                    $session_dept_name = '';
                                    if ($session_staff_id > 0 && $session_assigned_dept_id > 0 && dept_session_staff_is_mapped_to_department($conn, $session_staff_id, $session_assigned_dept_id)) {
                                        $dnq = $conn->query('SELECT name FROM departments WHERE id = ' . $session_assigned_dept_id . ' LIMIT 1');
                                        if ($dnq && ($dnr = $dnq->fetch_assoc())) {
                                            $session_dept_name = trim((string) ($dnr['name'] ?? ''));
                                        }
                                    }
                                    if ($session_dept_name === '') {
                                        [, $session_dept_name] = dept_session_resolve_department($conn, $reg_id, $session_staff_id, 0);
                                    }
                                    $session_dept_name = strtolower(trim((string) $session_dept_name));
                                    if (strpos($session_dept_name, 'physio') !== false) {
                                        $fill_report_url = "specialist_clinical_workspace.php?registration_id=" . $reg_id . "&source=dashboard";
                                    } elseif (
                                        strpos($session_dept_name, 'strength') !== false
                                        || strpos($session_dept_name, 'conditioning') !== false
                                        || strpos($session_dept_name, 's&c') !== false
                                        || strpos($session_dept_name, 'snc') !== false
                                    ) {
                                        $fill_report_url = "snc_session_report.php?registration_id=" . $reg_id . "&source=dashboard";
                                    } elseif (strpos($session_dept_name, 'biomech') !== false) {
                                        $fill_report_url = "biomech_testing.php?registration_id=" . $reg_id;
                                    } elseif (strpos($session_dept_name, 'psych') !== false) {
                                        $fill_report_url = "psychology_session_report.php?registration_id=" . $reg_id . "&source=dashboard";
                                    } else {
                                        $fill_report_url = "view_profile.php?id=" . $reg_id;
                                    }

                                    $d = trim((string)($row['appointment_date'] ?? ''));
                                    $t = trim((string)($row['appointment_time'] ?? ''));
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
                                    <tr class="hover:bg-white/80 transition">
                                        <td class="p-4 font-bold text-[#0a192f]"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                        <td class="p-4 text-slate-600"><?php echo htmlspecialchars($purpose !== '' ? $purpose : '—'); ?></td>
                                        <td class="p-4 text-slate-600"><?php echo htmlspecialchars($session_label); ?></td>
                                        <td class="p-4 text-right">
                                            <a href="<?php echo htmlspecialchars($fill_report_url, ENT_QUOTES, 'UTF-8'); ?>" class="inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition">Fill Report</a>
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
</body>
</html>
<?php $conn->close(); ?>
