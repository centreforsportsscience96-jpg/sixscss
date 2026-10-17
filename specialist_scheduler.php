<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/scheduling_buffer_rules.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$active_role = rbac_session_effective_role();
$nav_active = 'scheduler';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$is_super_user_specialist_view = false;
$forced_hod_department_id = (int)($_GET['hod_department_id'] ?? ($_GET['active_hod_dept_id'] ?? ($_SESSION['active_hod_dept_id'] ?? 0)));
$can_mentor = false;
$has_internship_coordinator_permission = false;
$is_hod = false;
$hod_department_name = '';
$hod_department_id = 0;
$my_staff_id = 0;
$hod_dept_specialists = [];
$hod_department_options = [];
$my_specialist_name = '';

function specialist_scheduler_page_staff_for_department(mysqli $conn, int $department_id): array
{
    if ($department_id <= 0) {
        return [];
    }

    $staff = [];
    $add_staff = function ($sid, $name, $uid) use (&$staff) {
        $sid = (int)$sid;
        if ($sid <= 0) {
            return;
        }
        $staff[$sid] = [
            'staff_id' => $sid,
            'full_name' => (string)$name,
            'user_id' => (int)$uid,
        ];
    };

    $department_name = '';
    $dn = $conn->query("SELECT name FROM departments WHERE id = " . (int)$department_id . " LIMIT 1");
    if ($dn && ($dr = $dn->fetch_assoc())) {
        $department_name = trim((string)($dr['name'] ?? ''));
    }

    $st = $conn->prepare("SELECT s.staff_id, s.full_name, s.user_id FROM staff s INNER JOIN users u ON u.id = s.user_id WHERE LOWER(TRIM(u.role)) IN ('specialist', 'specialists', 'centre head', 'department head') AND u.department_id = ? ORDER BY s.full_name ASC");
    if ($st) {
        $st->bind_param("i", $department_id);
        if ($st->execute()) {
            $res = $st->get_result();
            while ($res && $row = $res->fetch_assoc()) {
                $add_staff($row['staff_id'] ?? 0, $row['full_name'] ?? '', $row['user_id'] ?? 0);
            }
        }
        $st->close();
    }

    $map = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map && $map->num_rows > 0) {
        $mst = $conn->prepare("
            SELECT s.staff_id, s.full_name, s.user_id
            FROM user_department_mapping udm
            INNER JOIN users u ON u.id = udm.user_id
            INNER JOIN staff s ON s.user_id = u.id
            WHERE LOWER(TRIM(u.role)) IN ('specialist', 'specialists', 'centre head', 'department head') AND udm.department_id = ?
            ORDER BY s.full_name ASC
        ");
        if ($mst) {
            $mst->bind_param("i", $department_id);
            if ($mst->execute()) {
                $res = $mst->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $add_staff($row['staff_id'] ?? 0, $row['full_name'] ?? '', $row['user_id'] ?? 0);
                }
            }
            $mst->close();
        }
    }

    if ($department_name !== '') {
        $dst = $conn->prepare("SELECT staff_id, full_name, user_id FROM staff WHERE department = ? ORDER BY full_name ASC");
        if ($dst) {
            $dst->bind_param("s", $department_name);
            if ($dst->execute()) {
                $res = $dst->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $add_staff($row['staff_id'] ?? 0, $row['full_name'] ?? '', $row['user_id'] ?? 0);
                }
            }
            $dst->close();
        }
    }

    uasort($staff, function ($a, $b) {
        return strcasecmp((string)$a['full_name'], (string)$b['full_name']);
    });

    return array_values($staff);
}

function specialist_scheduler_page_resolve_hod_context(mysqli $conn, int $user_id, int $preferred_department_id): array
{
    $candidates = [];
    $add_candidate = function ($dept_id, $dept_name, $is_primary) use (&$candidates) {
        $dept_id = (int)$dept_id;
        if ($dept_id <= 0) {
            return;
        }
        $candidates[$dept_id] = [
            'id' => $dept_id,
            'name' => trim((string)$dept_name),
            'is_primary' => !empty($is_primary),
        ];
    };

    $map = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map && $map->num_rows > 0) {
        $st = $conn->prepare("
            SELECT udm.department_id, COALESCE(d.name, '') AS dept_name, udm.is_primary
            FROM user_department_mapping udm
            LEFT JOIN departments d ON d.id = udm.department_id
            WHERE udm.user_id = ? AND udm.is_hod = 1
            ORDER BY udm.is_primary DESC, udm.department_id ASC
        ");
        if ($st) {
            $st->bind_param('i', $user_id);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $add_candidate($row['department_id'] ?? 0, $row['dept_name'] ?? '', $row['is_primary'] ?? 0);
                }
            }
            $st->close();
        }
    }

    $legacy = $conn->prepare("SELECT is_hod, role, department_id FROM users WHERE id = ? LIMIT 1");
    if ($legacy) {
        $legacy->bind_param('i', $user_id);
        if ($legacy->execute()) {
            $row = $legacy->get_result()->fetch_assoc();
            $legacy_is_hod = $row && (!empty($row['is_hod']) || in_array((string)($row['role'] ?? ''), ['Department Head', 'Centre Head'], true));
            $legacy_dept_id = (int)($row['department_id'] ?? 0);
            if ($legacy_is_hod && $legacy_dept_id > 0 && !isset($candidates[$legacy_dept_id])) {
                $dept_name = '';
                $dn = $conn->query("SELECT name FROM departments WHERE id = " . $legacy_dept_id . " LIMIT 1");
                if ($dn && ($dr = $dn->fetch_assoc())) {
                    $dept_name = (string)($dr['name'] ?? '');
                }
                $add_candidate($legacy_dept_id, $dept_name, true);
            }
        }
        $legacy->close();
    }

    if (empty($candidates)) {
        return [false, 0, ''];
    }

    if ($preferred_department_id > 0 && isset($candidates[$preferred_department_id])) {
        $chosen = $candidates[$preferred_department_id];
    } else {
        $chosen = null;
        foreach ($candidates as $candidate) {
            if (!empty($candidate['is_primary'])) {
                $chosen = $candidate;
                break;
            }
        }
        if (!$chosen) {
            $chosen = reset($candidates);
        }
    }

    return [true, (int)$chosen['id'], (string)$chosen['name']];
}

if ($user_id > 0) {
    $servername = "localhost";
    $username = "ilitmysport_admin";
    $password = "CSSsixs@123";
    $dbname = "ilitmysport_sportdb";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $perm_res = $conn->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = $user_id");
        if ($perm_res) {
            while ($row = $perm_res->fetch_assoc()) {
                if ($row['name'] === 'mentor') $can_mentor = true;
                if ($row['name'] === 'internship_coordinator') $has_internship_coordinator_permission = true;
            }
        }

        $stmt = $conn->prepare("SELECT u.is_hod, u.department_id, d.name AS dept_name FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            if ($stmt->execute()) {
                $hodFlag = null;
                $deptId = null;
                $deptName = null;
                $stmt->bind_result($hodFlag, $deptId, $deptName);
                if ($stmt->fetch()) {
                    $is_hod = !empty($hodFlag);
                    $hod_department_id = (int) $deptId;
                    $hod_department_name = (string) ($deptName ?? '');
                }
            }
            $stmt->close();
        }

        [$mapped_is_hod, $mapped_hod_department_id, $mapped_hod_department_name] = specialist_scheduler_page_resolve_hod_context($conn, $user_id, $forced_hod_department_id);
        if ($mapped_is_hod && $mapped_hod_department_id > 0) {
            $is_hod = true;
            $hod_department_id = $mapped_hod_department_id;
            $hod_department_name = $mapped_hod_department_name;
            $_SESSION['active_hod_dept_id'] = $hod_department_id;
        }

        $stf = $conn->prepare("SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1");
        if ($stf) {
            $stf->bind_param("i", $user_id);
            if ($stf->execute()) {
                $sid = null;
                $stf->bind_result($sid);
                if ($stf->fetch()) {
                    $my_staff_id = (int) $sid;
                }
            }
            $stf->close();
        }
        if ($my_staff_id <= 0) {
            $u_res = $conn->query("SELECT full_name, email FROM users WHERE id = $user_id LIMIT 1");
            if ($u_res && $u_row = $u_res->fetch_assoc()) {
                $u_name = trim((string)($u_row['full_name'] ?? ''));
                $u_email = trim((string)($u_row['email'] ?? ''));
                if ($u_name !== '') {
                    $stmt_sn = $conn->prepare("SELECT staff_id FROM staff WHERE LOWER(TRIM(full_name)) = LOWER(TRIM(?)) LIMIT 1");
                    if ($stmt_sn) {
                        $stmt_sn->bind_param("s", $u_name);
                        $stmt_sn->execute();
                        $rsn = $stmt_sn->get_result();
                        if ($rsn && $rsn->num_rows > 0) {
                            $my_staff_id = (int)$rsn->fetch_assoc()['staff_id'];
                            $conn->query("UPDATE staff SET user_id = $user_id WHERE staff_id = $my_staff_id AND (user_id IS NULL OR user_id = 0)");
                        }
                        $stmt_sn->close();
                    }
                }
                if ($my_staff_id <= 0 && $u_email !== '') {
                    $stmt_se = $conn->prepare("SELECT staff_id FROM staff WHERE LOWER(TRIM(email)) = LOWER(TRIM(?)) LIMIT 1");
                    if ($stmt_se) {
                        $stmt_se->bind_param("s", $u_email);
                        $stmt_se->execute();
                        $rse = $stmt_se->get_result();
                        if ($rse && $rse->num_rows > 0) {
                            $my_staff_id = (int)$rse->fetch_assoc()['staff_id'];
                            $conn->query("UPDATE staff SET user_id = $user_id WHERE staff_id = $my_staff_id AND (user_id IS NULL OR user_id = 0)");
                        }
                        $stmt_se->close();
                    }
                }
            }
        }

        if ($my_staff_id > 0) {
            $sn = $conn->prepare('SELECT full_name FROM staff WHERE staff_id = ? LIMIT 1');
            if ($sn) {
                $sn->bind_param('i', $my_staff_id);
                if ($sn->execute()) {
                    $rn = $sn->get_result();
                    if ($rn && ($rw = $rn->fetch_assoc())) {
                        $my_specialist_name = (string) ($rw['full_name'] ?? '');
                    }
                }
                $sn->close();
            }
        }

        if ($is_hod && $hod_department_id > 0) {
            $hod_department_options[] = ['id' => $hod_department_id, 'name' => $hod_department_name];
            $hod_dept_specialists = specialist_scheduler_page_staff_for_department($conn, (int)$hod_department_id);
        }

        if (!empty($my_specialist_name)) {
            $current_user_name = $my_specialist_name;
            if (empty($_SESSION['full_name'])) {
                $_SESSION['full_name'] = $my_specialist_name;
            }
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
    <title>Scheduler | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: #e2e8f0; }
        .fc .fc-button-primary { background: #005af5; border-color: #005af5; }
        .fc .fc-button-primary:hover { background: #0047cc; }
        .fc .fc-col-header-cell-cushion, .fc .fc-daygrid-day-number { color: #0a192f; text-decoration: none; }
        .fc-day-today { background: rgba(0, 90, 245, 0.06) !important; }
        .fc-timegrid-slot-label { color: #64748b; }
        .fc-event { cursor: pointer; }
        .fc .fc-toolbar-title { font-size: 1.25rem; color: #0a192f; }
        .fc .fc-button { background: #f1f5f9; border-color: #cbd5e1; color: #0a192f; }
        .fc .fc-button:hover { background: #e2e8f0; color: #0a192f; }
        .fc .fc-button-primary:not(:disabled).fc-button-active { background: #005af5; border-color: #005af5; }
        .fc .fc-timegrid-col.fc-day-today { background: rgba(0, 90, 245, 0.04); }
        .fc .fc-col-header-cell-cushion.fc-scrollgrid-sync-inner { padding: 10px 8px; font-weight: 500; font-size: 0.875rem; }
        .fc-direction-ltr .fc-timegrid-slot-label-frame { text-align: center; padding: 2px 4px; font-size: 0.75rem; color: #64748b; font-weight: 400; }
        .fc .fc-timegrid-slot { height: 56px; }
        #calendar { min-height: 0; }
        #calendar .fc { height: 100%; }
        .fc .fc-event .fc-event-main { padding: 4px 6px; }
        .fc .fc-event-title { font-weight: 600; font-size: 0.75rem; line-height: 1.2; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .fc .fc-event-title-container { padding: 0; }
        .fc .fc-event { border: 1px solid rgba(0, 0, 0, 0.1); }
        .fc .fc-daygrid-event { margin-bottom: 1px; }
        .fc .fc-timegrid-event { margin-right: 1px; border-radius: 3px; }
        .booking-input { width: 100%; padding: 10px 12px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; color: #0f172a; outline: none; }
        .booking-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,0.12); }
        .booking-label { display: block; color: #334155; font-size: 13px; margin-bottom: 6px; font-weight: 500; }
        /* Enhanced calendar event spacing and readability */
        .fc .fc-col-header-cell { padding: 5px 2px; background: #f8fafc; font-size: 0.8rem; font-weight: 500; line-height: 1.3; }
        .fc .fc-daygrid-day { min-height: 70px; padding: 0; }
        .fc .fc-daygrid-day-frame { min-height: 100%; }
        .fc .fc-daygrid-day-events { margin: 0; min-height: auto; padding: 0; }
        .fc .fc-daygrid-day-number { padding: 3px 3px; font-size: 0.8rem; font-weight: 500; }
        .fc-daygrid-event { margin: 0 1px 1px 1px; padding: 1px 2px; border-radius: 2px; font-size: 0.7rem; line-height: 1.1; }
        .fc-daygrid-event-harness { margin-bottom: 1px; }
        .fc-daygrid-event .fc-event-title { padding: 0; font-weight: 500; }
        .fc .fc-event-title { word-wrap: break-word; line-height: 1.1; overflow: hidden; white-space: normal; }
        .fc-timegrid-event .fc-event-title { white-space: normal; overflow: hidden; text-overflow: ellipsis; line-height: 1.2; }
        .fc-timegrid-event .fc-event-main { padding: 3px 5px; }
        .fc .fc-daygrid-body { border-top: 1px solid #e2e8f0; }
        .fc .fc-timegrid-body { border-top: 1px solid #e2e8f0; }
        .fc .fc-col-header { border-bottom: 2px solid #e2e8f0; background: #f8fafc; }
        .fc .fc-timegrid-slot-label { padding: 2px 3px; text-align: center; }
        .fc .fc-scrollgrid-sync-inner { padding: 5px 3px; }
        .fc-direction-ltr .fc-daygrid-body table { margin: 0; }
        .fc .fc-daygrid { margin: 0; }
        .fc-theme-standard .fc-scrollgrid { border-width: 0 0 1px 0; }
        .fc-h-event .fc-event-main { padding: 3px 4px; }
        .fc .fc-timegrid-event { border-radius: 2px; margin-right: 1px; }
        .fc .fc-button { font-size: 0.875rem; padding: 0.4rem 0.8rem; }
        .fc .fc-daygrid-day-other { background: #f8fafc; }
        .fc-popover { border-radius: 12px !important; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05) !important; border: 1px solid #e2e8f0 !important; }
        .fc-popover-header { background: #f8fafc !important; padding: 8px 12px !important; border-top-left-radius: 12px !important; border-top-right-radius: 12px !important; }
        .fc-popover-body { max-height: 400px; overflow-y: auto !important; padding: 8px !important; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body { padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom); padding-left: env(safe-area-inset-left); padding-right: env(safe-area-inset-right); }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Specialist Sidebar Include -->
    <?php
    $nav_active = 'scheduler';
    require __DIR__ . '/includes/specialist_sidebar.php';
    ?>
    <?php
    $workspace_href = 'specialist_dashboard.php';
    ?>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col h-full min-h-0 relative min-w-0">
        <!-- Top Header -->
        <header class="h-[100px] min-h-[100px] specialist-header bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-20 flex-shrink-0 px-6 flex justify-between items-center shrink-0" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center gap-4">
                <button type="button" id="mobile-menu-btn" class="md:hidden text-slate-500 hover:text-[#005af5] focus:outline-none" aria-label="Open menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Scheduler</h1>
                        <?php 
                        $sched_dept_text = ($is_hod && $hod_department_name !== '') ? ($hod_department_name . ' HOD') : ($specialist_display_dept_name ?? '');
                        if ($sched_dept_text !== ''): ?>
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-blue-50 text-[10px] font-black text-[#005af5] uppercase tracking-wide border border-blue-100">🏢 <?php echo htmlspecialchars($sched_dept_text); ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Calendar &amp; session schedule management</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="<?php echo htmlspecialchars($workspace_href); ?>" class="hidden md:inline-flex items-center gap-1 px-3 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition-colors">← Workspace</a>
                <button type="button" id="btnSchedulerNew" class="shrink-0 bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded-xl text-xs font-bold shadow-lg shadow-blue-600/20 transition-all flex items-center gap-1 group">
                    <span class="font-bold transition-transform group-hover:rotate-90">+</span>
                    New
                </button>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <!-- Compact Filter + Controls Bar -->
        <div class="bg-white/90 backdrop-blur-xl border-b border-slate-200 z-10 px-4 md:px-8 py-1.5 flex-shrink-0">
            <div class="flex items-center gap-2 w-full overflow-x-auto whitespace-nowrap">
                <div class="flex items-center gap-1 shrink-0">
                    <label for="schedulerDeptFilter" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Department</label>
                    <select id="schedulerDeptFilter" class="w-36 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all cursor-pointer disabled:bg-slate-50 disabled:text-slate-500" <?php echo $is_hod ? '' : 'disabled'; ?>>
                        <?php if ($hod_department_name !== ''): ?>
                            <option value="<?php echo (int) $hod_department_id; ?>"><?php echo htmlspecialchars($hod_department_name); ?></option>
                        <?php else: ?>
                            <option value="">All departments</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <label for="<?php echo $is_hod ? 'hodSpecialistFilter' : 'schedulerSpecialistDisplay'; ?>" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Specialist</label>
                    <?php if ($is_hod): ?>
                    <select id="hodSpecialistFilter" class="w-40 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all cursor-pointer">
                        <option value="">All specialists</option>
                        <?php foreach ($hod_dept_specialists as $spec): ?>
                        <option value="<?php echo (int) $spec['staff_id']; ?>"><?php echo htmlspecialchars($spec['full_name']); ?><?php echo ((int) $spec['user_id'] === $user_id) ? ' (me)' : ''; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php else: ?>
                    <select id="schedulerSpecialistDisplay" class="w-40 bg-slate-50 border border-slate-300 text-slate-500 text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none cursor-not-allowed" disabled>
                        <option value=""><?php echo htmlspecialchars($my_specialist_name !== '' ? $my_specialist_name : 'My schedule'); ?></option>
                    </select>
                    <?php endif; ?>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <label for="schedulerRoomFilter" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Room</label>
                    <select id="schedulerRoomFilter" class="w-32 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 pl-2 pr-6 appearance-none focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all cursor-pointer">
                        <option value="">All rooms</option>
                    </select>
                </div>
                <?php if ($is_hod): ?>
                <div class="flex items-center gap-1 shrink-0">
                    <label for="patientFilter" class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide leading-none">Athlete</label>
                    <input type="text" id="patientFilter" placeholder="Search name…" class="w-40 bg-white border border-slate-300 text-[#0a192f] text-xs rounded-md py-1.5 px-2 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none transition-all" autocomplete="off">
                </div>
                <?php endif; ?>
                <button type="button" id="schedulerClearFilters" class="h-8 px-3 rounded-md border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0">
                    Clear filters
                </button>
                <button type="button" id="calRefresh" class="h-8 px-3 bg-slate-100 border border-slate-300 rounded-md text-xs font-semibold text-[#0a192f] hover:bg-slate-200 transition-colors whitespace-nowrap shrink-0">Refresh</button>
                <div id="viewModeBar" class="ml-auto flex bg-slate-100 rounded-md border border-slate-300 overflow-hidden text-xs font-semibold shadow-sm shrink-0">
                    <button type="button" id="viewMonth" class="view-mode-btn px-2.5 py-1.5 transition-colors text-slate-600 hover:bg-slate-200 border-r border-slate-300" data-fc-view="dayGridMonth">Month</button>
                    <button type="button" id="viewWeek" class="view-mode-btn px-2.5 py-1.5 transition-colors bg-blue-100 text-[#005af5] border-r border-slate-300" data-fc-view="dayGridWeek">Week</button>
                    <button type="button" id="viewDay" class="view-mode-btn px-2.5 py-1.5 transition-colors text-slate-600 hover:bg-slate-200" data-fc-view="timeGridDay">Day</button>
                </div>
            </div>
        </div>

        <!-- Calendar Grid -->
        <div class="flex-1 min-h-0 flex flex-col overflow-hidden bg-white/60 relative p-2">
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 mb-2 shrink-0 px-2">
                <span class="font-semibold text-slate-700">Legend:</span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#2563eb]"></span><span>Appointment</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#059669]"></span><span>Allotted</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#7c3aed]"></span><span>Counselling</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#4b5563]"></span><span>Completed</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#dc2626]"></span><span>Cancelled</span></span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-[#991b1b]"></span><span>No-show</span></span>
            </div>
            <div id="calendar" class="flex-1 min-h-0 w-full bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mx-1 mb-1"></div>
        </div>
    </main>

    <?php if ($is_hod): ?>
    <div id="hodSlotModal" class="fixed inset-0 z-[95] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 js-close-hod-slot"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-lg border border-slate-200">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h2 class="text-lg font-bold text-slate-800">New entry</h2>
                    <button type="button" class="js-close-hod-slot text-slate-500 hover:text-slate-700 p-1" aria-label="Close">✕</button>
                </div>
                <div class="px-4 pt-3">
                    <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-xs font-bold tracking-wide">
                        <button type="button" id="hodTabAppointment" data-hod-tab="appointment" class="rounded-md px-3 py-1.5 bg-blue-600 text-white">Appointment</button>
                        <button type="button" id="hodTabMeeting" data-hod-tab="meeting" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100">Meeting</button>
                        <button type="button" id="hodTabActivity" data-hod-tab="activity" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100">Activity</button>
                    </div>
                </div>
                <div id="hodPaneAppointment" class="p-4">
                    <form id="hodAppointmentForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Start date & time</label>
                            <input id="hodAppointmentDateTime" type="datetime-local" required class="booking-input">
                        </div>
                        <div>
                            <label class="booking-label">Athlete</label>
                            <select id="hodAppointmentAthlete" required class="booking-input">
                                <option value="">Choose athlete</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="booking-label">Department</label>
                                <select id="hodAppointmentDepartment" class="booking-input" disabled>
                                    <?php foreach ($hod_department_options as $d): ?>
                                        <option value="<?php echo (int)($d['id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($d['name'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="booking-label">Specialist</label>
                                <select id="hodAppointmentStaff" required class="booking-input">
                                    <option value="">Choose specialist</option>
                                    <?php foreach ($hod_dept_specialists as $s): ?>
                                        <option value="<?php echo (int)($s['staff_id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($s['full_name'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <p id="hodAppointmentMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="js-close-hod-slot px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-medium">Create appointment</button>
                        </div>
                    </form>
                </div>
                <div id="hodPaneMeeting" class="hidden p-4">
                    <form id="hodMeetingForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Meeting title</label>
                            <input name="title" required class="booking-input" placeholder="e.g. Department sync">
                        </div>
                        <div>
                            <label class="booking-label">Scope</label>
                            <div class="flex flex-wrap gap-4 pt-1">
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="radio" name="scope" value="department" checked class="rounded border-slate-300"> Department</label>
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="radio" name="scope" value="user" class="rounded border-slate-300"> One person</label>
                            </div>
                        </div>
                        <div id="hodMeetingDeptWrap">
                            <label class="booking-label">Department</label>
                            <select name="department_id" class="booking-input">
                                <?php foreach ($hod_department_options as $d): ?>
                                    <option value="<?php echo (int)($d['id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($d['name'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="hodMeetingUserWrap" class="hidden">
                            <label class="booking-label">Team member</label>
                            <select name="target_user_id" class="booking-input">
                                <option value="0">Choose specialist</option>
                                <?php foreach ($hod_dept_specialists as $s): ?>
                                    <option value="<?php echo (int)($s['user_id'] ?? 0); ?>"><?php echo htmlspecialchars((string)($s['full_name'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="booking-label">Start date & time</label>
                                <input name="meeting_at" type="datetime-local" required class="booking-input">
                            </div>
                            <div>
                                <label class="booking-label">End date & time</label>
                                <input name="meeting_end" type="datetime-local" class="booking-input">
                            </div>
                        </div>
                        <div>
                            <label class="booking-label">Location (optional)</label>
                            <input name="location" class="booking-input" placeholder="Meeting room / online link">
                        </div>
                        <div>
                            <label class="booking-label">Notes (optional)</label>
                            <textarea name="notes" class="booking-input min-h-[90px]"></textarea>
                        </div>
                        <p id="hodMeetingMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="js-close-hod-slot px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg font-medium">Schedule meeting</button>
                        </div>
                    </form>
                </div>
                <div id="hodPaneActivity" class="hidden p-4">
                    <form id="hodActivityForm" class="space-y-3">
                        <div>
                            <label class="booking-label">Activity title</label>
                            <input name="title" required class="booking-input" placeholder="e.g. Documentation, team review, athlete follow-up">
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="booking-label">Start</label>
                                <input name="start_at" type="datetime-local" required class="booking-input">
                            </div>
                            <div>
                                <label class="booking-label">End</label>
                                <input name="end_at" type="datetime-local" required class="booking-input">
                            </div>
                        </div>
                        <div>
                            <label class="booking-label">Notes (optional)</label>
                            <textarea name="notes" class="booking-input min-h-[90px]" placeholder="Add notes"></textarea>
                        </div>
                        <p id="hodActivityMsg" class="hidden text-sm"></p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="js-close-hod-slot px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-500 text-white rounded-lg font-medium">Save activity</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div id="specialistActivityModal" class="fixed inset-0 z-[97] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60 js-close-specialist-activity"></div>
            <div class="relative z-10 bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                <div class="p-4 border-b border-slate-100 bg-slate-50 rounded-t-2xl flex justify-between items-center">
                    <h3 class="text-lg font-bold text-slate-800">Add activity</h3>
                    <button type="button" class="js-close-specialist-activity text-slate-500 hover:text-slate-800 p-1">✕</button>
                </div>
                <form id="specialistActivityForm" class="p-4 space-y-3">
                    <div>
                        <label class="booking-label">Activity title</label>
                        <input name="title" required class="booking-input" placeholder="e.g. Documentation, athlete follow-up">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="booking-label">Start</label>
                            <input name="start_at" type="datetime-local" required class="booking-input">
                        </div>
                        <div>
                            <label class="booking-label">End</label>
                            <input name="end_at" type="datetime-local" required class="booking-input">
                        </div>
                    </div>
                    <div>
                        <label class="booking-label">Notes (optional)</label>
                        <textarea name="notes" class="booking-input min-h-[90px]" placeholder="Add notes"></textarea>
                    </div>
                    <p id="specialistActivityMsg" class="hidden text-sm"></p>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" class="js-close-specialist-activity px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-500 text-white rounded-lg font-medium">Save activity</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Session allocation detail / cancel (must match CANCELLATION_CUTOFF_MINS_BEFORE_START in includes/scheduling_buffer_rules.php) -->
    <div id="allocationModal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 border border-slate-200">
            <h3 id="allocationModalTitle" class="text-lg font-bold text-slate-800">Session</h3>
            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1.5 text-sm text-slate-700">
                <p><span class="font-semibold text-slate-800">Athlete:</span> <span id="allocationAthleteName">—</span></p>
                <p><span class="font-semibold text-slate-800">Assigned Specialist:</span> <span id="allocationSpecialistName">—</span></p>
                <p><span class="font-semibold text-slate-800">Department:</span> <span id="allocationDepartmentName">—</span></p>
                <p><span class="font-semibold text-slate-800">Slot Date:</span> <span id="allocationSlotDate">—</span></p>
                <p><span class="font-semibold text-slate-800">Slot Time:</span> <span id="allocationSlotTime">—</span></p>
            </div>
            <p id="allocationModalMeta" class="text-sm text-slate-600 mt-2"></p>
            <p id="allocationModalExpired" class="text-xs text-red-600 mt-2 hidden"></p>
            <div class="mt-6 flex flex-wrap gap-2 justify-end">
                <button type="button" id="allocationModalClose" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold text-sm hover:bg-slate-50">Close</button>
                <button type="button" id="allocationModalCancel" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-500 text-white font-semibold text-sm disabled:opacity-50 disabled:cursor-not-allowed">Cancel session</button>
            </div>
        </div>
    </div>

    <div id="schedulerEventInfoModal" class="fixed inset-0 z-[101] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="schedulerEventInfoBackdrop" aria-label="Close"></div>
            <div class="relative z-10 bg-white rounded-2xl shadow-xl w-full max-w-md border border-slate-200">
                <div class="p-4 border-b border-slate-200 flex justify-between items-center">
                    <h3 id="schedulerEventInfoTitle" class="text-lg font-bold text-slate-800">Event details</h3>
                    <button type="button" id="schedulerEventInfoClose" class="text-slate-500 hover:text-slate-700 p-1" aria-label="Close">✕</button>
                </div>
                <div class="p-4 space-y-2">
                    <p id="schedulerEventInfoType" class="text-xs font-semibold uppercase tracking-wide text-indigo-600"></p>
                    <p id="schedulerEventInfoWhen" class="text-sm text-slate-700"></p>
                    <div id="schedulerEventInfoMeta" class="space-y-1 text-sm text-slate-600"></div>
                </div>
                <div class="p-4 border-t border-slate-200 flex justify-end gap-2">
                    <button type="button" id="schedulerEventInfoDelete" class="hidden px-4 py-2 rounded-lg bg-rose-600 text-white hover:bg-rose-500">Remove activity</button>
                    <button type="button" id="schedulerEventInfoDone" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var isHodScheduler = <?php echo $is_hod ? 'true' : 'false'; ?>;
            var hodDepartmentId = <?php echo (int)$hod_department_id; ?>;
            var hodDepartmentName = <?php echo json_encode((string)$hod_department_name); ?>;
            /** Same as central_scheduler / cancel_session_allocation.php */
            var CANCEL_CUTOFF_MINS_BEFORE_START = <?php echo (int) (defined('CANCELLATION_CUTOFF_MINS_BEFORE_START') ? CANCELLATION_CUTOFF_MINS_BEFORE_START : 51); ?>;
            function inferHodServiceAndDuration() {
                var n = (hodDepartmentName || '').toLowerCase();
                if (n.indexOf('strength') !== -1 || n.indexOf('conditioning') !== -1 || n.indexOf('s&c') !== -1 || n.indexOf('s & c') !== -1) return { service_type: 'snc_session', duration_mins: 60 };
                if (n.indexOf('psych') !== -1) return { service_type: 'psychology_session', duration_mins: 45 };
                if (n.indexOf('biomech') !== -1) return { service_type: 'biomechanics_assessment', duration_mins: 60 };
                return { service_type: 'physiotherapy', duration_mins: 30 };
            }

            function eventStartDate(infoEvent) {
                if (!infoEvent) return null;
                if (infoEvent.start) {
                    return infoEvent.start instanceof Date ? infoEvent.start : new Date(infoEvent.start);
                }
                return null;
            }

            function canCancelByTimeCutoff(startDate) {
                if (!startDate || isNaN(startDate.getTime())) return false;
                var deadline = new Date(startDate.getTime() - CANCEL_CUTOFF_MINS_BEFORE_START * 60000);
                return new Date() <= deadline;
            }

            function formatDeadline(startDate) {
                if (!startDate) return '—';
                var d = new Date(startDate.getTime() - CANCEL_CUTOFF_MINS_BEFORE_START * 60000);
                var h = d.getHours(), m = d.getMinutes();
                var am = h < 12;
                h = h % 12;
                if (h === 0) h = 12;
                return h + ':' + (m < 10 ? '0' : '') + m + ' ' + (am ? 'AM' : 'PM');
            }

            function escHtml(v) {
                return String(v == null ? '' : v)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function schedulerEventRangeLabel(ev) {
                if (!ev) return '—';
                var s = ev.start ? new Date(ev.start) : null;
                var e = ev.end ? new Date(ev.end) : null;
                if (ev.allDay) {
                    if (s && !isNaN(s.getTime())) {
                        return s.toLocaleDateString(undefined, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' });
                    }
                    return 'All day';
                }
                if (!s || isNaN(s.getTime())) return '—';
                var startLabel = s.toLocaleString(undefined, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
                if (e && !isNaN(e.getTime())) {
                    var endLabel = e.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                    return startLabel + ' - ' + endLabel;
                }
                return startLabel;
            }

            var allocationModal = document.getElementById('allocationModal');
            var allocationModalTitle = document.getElementById('allocationModalTitle');
            var allocationModalMeta = document.getElementById('allocationModalMeta');
            var allocationModalExpired = document.getElementById('allocationModalExpired');
            var allocationDeadlineLabel = document.getElementById('allocationDeadlineLabel');
            var allocationModalCancel = document.getElementById('allocationModalCancel');
            var allocationModalClose = document.getElementById('allocationModalClose');
            var allocationAthleteName = document.getElementById('allocationAthleteName');
            var allocationSpecialistName = document.getElementById('allocationSpecialistName');
            var allocationDepartmentName = document.getElementById('allocationDepartmentName');
            var allocationSlotDate = document.getElementById('allocationSlotDate');
            var allocationSlotTime = document.getElementById('allocationSlotTime');
            var schedulerEventInfoModal = document.getElementById('schedulerEventInfoModal');
            var schedulerEventInfoDelete = document.getElementById('schedulerEventInfoDelete');
            var specialistActivityModal = document.getElementById('specialistActivityModal');
            var pendingAllocation = null;
            var pendingSchedulerActivityId = 0;

            function closeAllocationModal() {
                if (allocationModal) allocationModal.classList.add('hidden');
                pendingAllocation = null;
            }

            function closeSchedulerEventInfoModal() {
                if (schedulerEventInfoModal) schedulerEventInfoModal.classList.add('hidden');
                pendingSchedulerActivityId = 0;
                if (schedulerEventInfoDelete) {
                    schedulerEventInfoDelete.classList.add('hidden');
                    schedulerEventInfoDelete.disabled = false;
                }
            }

            function invalidateSchedulerEventCache() {
                allEventsCache = null;
                allEventsCacheKey = '';
            }

            function resetSpecialistActivityForm(startSql) {
                var form = document.getElementById('specialistActivityForm');
                var msg = document.getElementById('specialistActivityMsg');
                if (!form) return;
                form.reset();
                if (msg) {
                    msg.className = 'hidden text-sm';
                    msg.textContent = '';
                }
                var startInput = form.querySelector('input[name="start_at"]');
                var endInput = form.querySelector('input[name="end_at"]');
                var st = startSql ? String(startSql).replace(' ', 'T').slice(0, 16) : '';
                if (!st) {
                    var now = new Date();
                    now.setSeconds(0, 0);
                    st = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0') + 'T' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
                }
                if (startInput) startInput.value = st;
                if (endInput) {
                    var ed = new Date(st);
                    if (!isNaN(ed.getTime())) {
                        ed = new Date(ed.getTime() + 60 * 60000);
                        endInput.value = ed.getFullYear() + '-' + String(ed.getMonth() + 1).padStart(2, '0') + '-' + String(ed.getDate()).padStart(2, '0') + 'T' + String(ed.getHours()).padStart(2, '0') + ':' + String(ed.getMinutes()).padStart(2, '0');
                    }
                }
            }

            function openSchedulerEventInfoModal(ev) {
                if (!schedulerEventInfoModal || !ev) return;
                var ep = ev.extendedProps || {};
                var type = String(ep.type || '');
                var titleEl = document.getElementById('schedulerEventInfoTitle');
                var typeEl = document.getElementById('schedulerEventInfoType');
                var whenEl = document.getElementById('schedulerEventInfoWhen');
                var metaEl = document.getElementById('schedulerEventInfoMeta');
                if (!titleEl || !typeEl || !whenEl || !metaEl) return;

                titleEl.textContent = ev.title || 'Event';
                whenEl.textContent = schedulerEventRangeLabel(ev);
                typeEl.textContent = type === 'approved_leave' ? 'Approved Leave' : (type === 'centre_head_meeting' ? 'Meeting' : (type === 'scheduler_activity' ? 'Activity' : 'Event'));

                var metaRows = [];
                if (type === 'approved_leave') {
                    if (ep.staffName) metaRows.push('<p><span class="font-semibold text-slate-700">Staff:</span> ' + escHtml(ep.staffName) + '</p>');
                    if (ep.leaveType) metaRows.push('<p><span class="font-semibold text-slate-700">Leave type:</span> ' + escHtml(ep.leaveType) + '</p>');
                    if (ep.leaveFrom && ep.leaveTo) metaRows.push('<p><span class="font-semibold text-slate-700">Duration:</span> ' + escHtml(ep.leaveFrom + ' to ' + ep.leaveTo) + '</p>');
                } else if (type === 'centre_head_meeting') {
                    var scopeLabel = String(ep.scope || '').toLowerCase() === 'user' ? 'One person' : 'Department';
                    metaRows.push('<p><span class="font-semibold text-slate-700">Scope:</span> ' + escHtml(scopeLabel) + '</p>');
                    if (ep.departmentName) metaRows.push('<p><span class="font-semibold text-slate-700">Department:</span> ' + escHtml(ep.departmentName) + '</p>');
                    if (ep.targetUserName) metaRows.push('<p><span class="font-semibold text-slate-700">With:</span> ' + escHtml(ep.targetUserName) + '</p>');
                    if (ep.location) metaRows.push('<p><span class="font-semibold text-slate-700">Location:</span> ' + escHtml(ep.location) + '</p>');
                    if (ep.notes) metaRows.push('<p><span class="font-semibold text-slate-700">Notes:</span> ' + escHtml(ep.notes) + '</p>');
                } else if (type === 'scheduler_activity') {
                    if (ep.createdByName) metaRows.push('<p><span class="font-semibold text-slate-700">By:</span> ' + escHtml(ep.createdByName) + '</p>');
                    if (ep.notes) metaRows.push('<p><span class="font-semibold text-slate-700">Notes:</span> ' + escHtml(ep.notes) + '</p>');
                    pendingSchedulerActivityId = parseInt(ep.activityId || '0', 10) || 0;
                    if (schedulerEventInfoDelete && pendingSchedulerActivityId > 0) schedulerEventInfoDelete.classList.remove('hidden');
                } else {
                    pendingSchedulerActivityId = 0;
                    if (schedulerEventInfoDelete) schedulerEventInfoDelete.classList.add('hidden');
                    metaRows.push('<p class="text-slate-600">No additional details available.</p>');
                }
                metaEl.innerHTML = metaRows.join('');
                schedulerEventInfoModal.classList.remove('hidden');
            }

            if (allocationModalClose) allocationModalClose.addEventListener('click', closeAllocationModal);
            if (allocationModal) allocationModal.addEventListener('click', function(e) {
                if (e.target === allocationModal) closeAllocationModal();
            });
            var schedulerEventInfoBackdrop = document.getElementById('schedulerEventInfoBackdrop');
            var schedulerEventInfoClose = document.getElementById('schedulerEventInfoClose');
            var schedulerEventInfoDone = document.getElementById('schedulerEventInfoDone');
            if (schedulerEventInfoBackdrop) schedulerEventInfoBackdrop.addEventListener('click', closeSchedulerEventInfoModal);
            if (schedulerEventInfoClose) schedulerEventInfoClose.addEventListener('click', closeSchedulerEventInfoModal);
            if (schedulerEventInfoDone) schedulerEventInfoDone.addEventListener('click', closeSchedulerEventInfoModal);
            if (schedulerEventInfoDelete) {
                schedulerEventInfoDelete.addEventListener('click', function() {
                    if (!pendingSchedulerActivityId) return;
                    if (!confirm('Remove this activity from the scheduler?')) return;
                    schedulerEventInfoDelete.disabled = true;
                    var fdDelete = new FormData();
                    fdDelete.append('activity_id', String(pendingSchedulerActivityId));
                    fetch('ajax_delete_scheduler_activity.php', { method: 'POST', body: fdDelete, credentials: 'same-origin' })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            schedulerEventInfoDelete.disabled = false;
                            if (data && data.ok) {
                                closeSchedulerEventInfoModal();
                                invalidateSchedulerEventCache();
                                if (window.calendarRef) window.calendarRef.refetchEvents();
                            } else {
                                alert((data && data.message) ? data.message : 'Could not remove activity.');
                            }
                        })
                        .catch(function() {
                            schedulerEventInfoDelete.disabled = false;
                            alert('Request failed.');
                        });
                });
            }

            function openSpecialistActivityModal(startSql) {
                if (!specialistActivityModal) return;
                resetSpecialistActivityForm(startSql);
                specialistActivityModal.classList.remove('hidden');
            }
            function closeSpecialistActivityModal() {
                if (specialistActivityModal) specialistActivityModal.classList.add('hidden');
                resetSpecialistActivityForm('');
            }
            document.querySelectorAll('.js-close-specialist-activity').forEach(function(el) {
                el.addEventListener('click', function(e) { e.preventDefault(); closeSpecialistActivityModal(); });
            });

            if (allocationModalCancel) allocationModalCancel.addEventListener('click', function() {
                if (!pendingAllocation || !pendingAllocation.registrationId) return;
                allocationModalCancel.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', String(pendingAllocation.registrationId));
                if (pendingAllocation.staffId) fd.append('staff_id', String(pendingAllocation.staffId));
                if (pendingAllocation.requestId) fd.append('request_id', String(pendingAllocation.requestId));
                if (pendingAllocation.appointmentId) fd.append('appointment_id', String(pendingAllocation.appointmentId));
                if (pendingAllocation.slotDate) fd.append('scheduled_date', String(pendingAllocation.slotDate));
                if (pendingAllocation.slotTime) fd.append('scheduled_time', String(pendingAllocation.slotTime));
                fetch('cancel_session_allocation.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        allocationModalCancel.disabled = false;
                        if (data.ok) {
                            closeAllocationModal();
                            if (window.calendarRef) window.calendarRef.refetchEvents();
                        } else {
                            alert(data.message || 'Could not cancel');
                        }
                    })
                    .catch(function() {
                        allocationModalCancel.disabled = false;
                        alert('Network error');
                    });
            });

            var calendarEl = document.getElementById('calendar');
            var allEventsCache = null;
            var allEventsCacheKey = '';
            var hodModalTab = 'appointment';
            var hodSelectedStartSql = '';

            function toLocalDatetimeValue(sql) {
                if (!sql) return '';
                return String(sql).replace(' ', 'T').slice(0, 16);
            }
            function toSqlDatetime(localVal) {
                if (!localVal) return '';
                return String(localVal).replace('T', ' ') + ':00';
            }
            function nowLocalInputValue() {
                var n = new Date();
                var y = n.getFullYear();
                var m = String(n.getMonth() + 1).padStart(2, '0');
                var d = String(n.getDate()).padStart(2, '0');
                var hh = String(n.getHours()).padStart(2, '0');
                var mm = String(n.getMinutes()).padStart(2, '0');
                return y + '-' + m + '-' + d + 'T' + hh + ':' + mm;
            }
            function isPastLocalDatetime(localVal) {
                if (!localVal) return true;
                var dt = new Date(localVal);
                if (isNaN(dt.getTime())) return true;
                return dt.getTime() < Date.now();
            }
            function applyHodDateTimeMins() {
                // Removed past date restriction to allow documenting past activities
                var apptStart = document.getElementById('hodAppointmentDateTime');
                var meetingStart = document.querySelector('#hodMeetingForm input[name="meeting_at"]');
                var meetingEnd = document.querySelector('#hodMeetingForm input[name="meeting_end"]');
                var activityStart = document.querySelector('#hodActivityForm input[name="start_at"]');
                var activityEnd = document.querySelector('#hodActivityForm input[name="end_at"]');
            }
            function setHodTab(tab) {
                if (!isHodScheduler) return;
                hodModalTab = tab === 'meeting' ? 'meeting' : (tab === 'activity' ? 'activity' : 'appointment');
                var appBtn = document.getElementById('hodTabAppointment');
                var meetBtn = document.getElementById('hodTabMeeting');
                var actBtn = document.getElementById('hodTabActivity');
                var appPane = document.getElementById('hodPaneAppointment');
                var meetPane = document.getElementById('hodPaneMeeting');
                var actPane = document.getElementById('hodPaneActivity');
                if (appBtn) appBtn.className = 'rounded-md px-3 py-1.5 ' + (hodModalTab === 'appointment' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
                if (meetBtn) meetBtn.className = 'rounded-md px-3 py-1.5 ' + (hodModalTab === 'meeting' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
                if (actBtn) actBtn.className = 'rounded-md px-3 py-1.5 ' + (hodModalTab === 'activity' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100');
                if (appPane) appPane.classList.toggle('hidden', hodModalTab !== 'appointment');
                if (meetPane) meetPane.classList.toggle('hidden', hodModalTab !== 'meeting');
                if (actPane) actPane.classList.toggle('hidden', hodModalTab !== 'activity');
            }
            function closeHodSlotModal() {
                var m = document.getElementById('hodSlotModal');
                if (m) m.classList.add('hidden');
                setHodTab('appointment');
            }
            function openHodSlotModal(startSql) {
                hodSelectedStartSql = startSql || '';
                var m = document.getElementById('hodSlotModal');
                var apptStart = document.getElementById('hodAppointmentDateTime');
                var meetStart = document.querySelector('#hodMeetingForm input[name="meeting_at"]');
                var actStart = document.querySelector('#hodActivityForm input[name="start_at"]');
                var actEnd = document.querySelector('#hodActivityForm input[name="end_at"]');
                applyHodDateTimeMins();
                var minVal = nowLocalInputValue();
                var slotLocal = toLocalDatetimeValue(hodSelectedStartSql);
                var chosen = slotLocal || minVal;
                if (apptStart) apptStart.value = chosen;
                if (meetStart) meetStart.value = chosen;
                if (actStart) actStart.value = chosen;
                if (actEnd) {
                    var ed = new Date(chosen);
                    if (!isNaN(ed.getTime())) {
                        ed = new Date(ed.getTime() + 60 * 60000);
                        actEnd.value = ed.getFullYear() + '-' + String(ed.getMonth() + 1).padStart(2, '0') + '-' + String(ed.getDate()).padStart(2, '0') + 'T' + String(ed.getHours()).padStart(2, '0') + ':' + String(ed.getMinutes()).padStart(2, '0');
                    }
                }
                setHodTab('appointment');
                if (m) m.classList.remove('hidden');
            }
            function toggleHodMeetingScope() {
                var scopeEl = document.querySelector('#hodMeetingForm input[name="scope"]:checked');
                var scope = scopeEl ? scopeEl.value : 'department';
                var deptWrap = document.getElementById('hodMeetingDeptWrap');
                var userWrap = document.getElementById('hodMeetingUserWrap');
                if (deptWrap) deptWrap.classList.toggle('hidden', scope !== 'department');
                if (userWrap) userWrap.classList.toggle('hidden', scope !== 'user');
            }

            fetch('get_scheduler_options.php', { credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    var roomSel = document.getElementById('schedulerRoomFilter');
                    if (roomSel && data && data.ok && Array.isArray(data.resources)) {
                        roomSel.innerHTML = '';
                        var oAll = document.createElement('option');
                        oAll.value = '';
                        oAll.textContent = 'All Facilities';
                        roomSel.appendChild(oAll);
                        data.resources.forEach(function(res) {
                            var o = document.createElement('option');
                            o.value = String(res.id || '');
                            o.textContent = res.display_label || res.name || ('Facility ' + res.id);
                            roomSel.appendChild(o);
                        });
                    }
                    if (!isHodScheduler) return;
                    var athleteSel = document.getElementById('hodAppointmentAthlete');
                    if (!athleteSel || !data || !data.ok || !Array.isArray(data.athletes)) return;
                    athleteSel.innerHTML = '<option value="">Choose athlete</option>';
                    data.athletes.forEach(function(a) {
                        var o = document.createElement('option');
                        o.value = String(a.id || '');
                        o.textContent = (a.full_name || '') + (a.email ? ' (' + a.email + ')' : '');
                        athleteSel.appendChild(o);
                    });
                });

            if (isHodScheduler) {
                document.querySelectorAll('[data-hod-tab]').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        setHodTab(btn.getAttribute('data-hod-tab'));
                    });
                });
                document.querySelectorAll('.js-close-hod-slot').forEach(function(el) {
                    el.addEventListener('click', function(e) {
                        e.preventDefault();
                        closeHodSlotModal();
                    });
                });
                document.querySelectorAll('#hodMeetingForm input[name="scope"]').forEach(function(el) {
                    el.addEventListener('change', toggleHodMeetingScope);
                });
                toggleHodMeetingScope();

                var hodAppointmentForm = document.getElementById('hodAppointmentForm');
                if (hodAppointmentForm) {
                    hodAppointmentForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        var msg = document.getElementById('hodAppointmentMsg');
                        var athlete = document.getElementById('hodAppointmentAthlete');
                        var staff = document.getElementById('hodAppointmentStaff');
                        var startLocal = document.getElementById('hodAppointmentDateTime');
                        var fd = new FormData();
                        fd.set('registration_id', athlete && athlete.value ? athlete.value : '');
                        fd.set('staff_id', staff && staff.value ? staff.value : '');
                        fd.set('department_id', String(hodDepartmentId || 0));
                        if (!startLocal || !startLocal.value) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Please choose a time slot.';
                            }
                            return;
                        }
                        fd.set('start_time', toSqlDatetime(startLocal.value));
                        var cfg = inferHodServiceAndDuration();
                        fd.set('service_type', cfg.service_type);
                        fd.set('duration_mins', String(cfg.duration_mins));
                        fd.set('resource_id', '0');
                        fetch('create_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                if (!msg) return;
                                msg.classList.remove('hidden');
                                if (data && data.ok) {
                                    msg.className = 'text-sm text-emerald-700';
                                    msg.textContent = (data.status || 'Approved') + ': ' + (data.message || 'Appointment created.');
                                    if (window.calendarRef) window.calendarRef.refetchEvents();
                                } else {
                                    msg.className = 'text-sm text-red-600';
                                    msg.textContent = (data && data.message) ? data.message : 'Could not create appointment.';
                                }
                            })
                            .catch(function() {
                                if (!msg) return;
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Request failed.';
                            });
                    });
                }

                var hodMeetingForm = document.getElementById('hodMeetingForm');
                if (hodMeetingForm) {
                    var meetStartInput = document.querySelector('#hodMeetingForm input[name="meeting_at"]');
                    var meetEndInput = document.querySelector('#hodMeetingForm input[name="meeting_end"]');
                    if (meetStartInput && meetEndInput) {
                        meetStartInput.addEventListener('change', function() {
                            meetEndInput.setAttribute('min', meetStartInput.value || nowLocalInputValue());
                        });
                    }
                    hodMeetingForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        var msg = document.getElementById('hodMeetingMsg');
                        var fd = new FormData(hodMeetingForm);
                        var startVal = (fd.get('meeting_at') || '').toString();
                        var endVal = (fd.get('meeting_end') || '').toString();
                        if (!startVal) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Start time is required.';
                            }
                            return;
                        }
                        if (endVal) {
                            var s = new Date(startVal);
                            var eDt = new Date(endVal);
                            if (isNaN(eDt.getTime()) || eDt.getTime() <= s.getTime()) {
                                if (msg) {
                                    msg.classList.remove('hidden');
                                    msg.className = 'text-sm text-red-600';
                                    msg.textContent = 'End time must be later than start time.';
                                }
                                return;
                            }
                        }
                        var scope = (fd.get('scope') || 'department').toString();
                        var payload = {
                            title: (fd.get('title') || '').toString(),
                            meeting_at: (fd.get('meeting_at') || '').toString(),
                            meeting_end: (fd.get('meeting_end') || '').toString(),
                            location: (fd.get('location') || '').toString(),
                            notes: (fd.get('notes') || '').toString(),
                            scope: scope,
                            department_id: scope === 'department' ? (parseInt(fd.get('department_id'), 10) || 0) : 0,
                            target_user_id: scope === 'user' ? (parseInt(fd.get('target_user_id'), 10) || 0) : 0
                        };
                        fetch('ajax_director_meeting.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify(payload)
                        })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!msg) return;
                            msg.classList.remove('hidden');
                            if (data && data.ok) {
                                msg.className = 'text-sm text-emerald-700';
                                msg.textContent = data.message || 'Meeting scheduled.';
                                if (window.calendarRef) window.calendarRef.refetchEvents();
                            } else {
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = (data && data.message) ? data.message : 'Could not schedule meeting.';
                            }
                        })
                        .catch(function() {
                            if (!msg) return;
                            msg.classList.remove('hidden');
                            msg.className = 'text-sm text-red-600';
                            msg.textContent = 'Request failed.';
                        });
                    });
                }
                var hodActivityForm = document.getElementById('hodActivityForm');
                if (hodActivityForm) {
                    hodActivityForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        var msg = document.getElementById('hodActivityMsg');
                        var fd = new FormData(hodActivityForm);
                        var startVal = (fd.get('start_at') || '').toString();
                        var endVal = (fd.get('end_at') || '').toString();
                        if (!startVal) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'Start time is required.';
                            }
                            return;
                        }
                        if (!endVal || new Date(endVal).getTime() <= new Date(startVal).getTime()) {
                            if (msg) {
                                msg.classList.remove('hidden');
                                msg.className = 'text-sm text-red-600';
                                msg.textContent = 'End time must be later than start time.';
                            }
                            return;
                        }
                        var payload = {
                            title: (fd.get('title') || '').toString(),
                            start_at: startVal,
                            end_at: endVal,
                            notes: (fd.get('notes') || '').toString(),
                            department_id: hodDepartmentId || 0
                        };
                        fetch('ajax_save_scheduler_activity.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            credentials: 'same-origin',
                            body: JSON.stringify(payload)
                        }).then(function(r) { return r.json(); })
                          .then(function(data) {
                              if (!msg) return;
                              msg.classList.remove('hidden');
                              if (data && data.ok) {
                                  msg.className = 'text-sm text-emerald-700';
                                  msg.textContent = data.message || 'Activity saved.';
                                  closeHodSlotModal();
                                  invalidateSchedulerEventCache();
                                  if (window.calendarRef) window.calendarRef.refetchEvents();
                              } else {
                                  msg.className = 'text-sm text-red-600';
                                  msg.textContent = (data && data.message) ? data.message : 'Could not save activity.';
                              }
                          }).catch(function() {
                              if (!msg) return;
                              msg.classList.remove('hidden');
                              msg.className = 'text-sm text-red-600';
                              msg.textContent = 'Request failed.';
                          });
                    });
                }
            }

            var specialistActivityForm = document.getElementById('specialistActivityForm');
            if (specialistActivityForm) {
                specialistActivityForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    var msg = document.getElementById('specialistActivityMsg');
                    var fd = new FormData(specialistActivityForm);
                    var startVal = (fd.get('start_at') || '').toString();
                    var endVal = (fd.get('end_at') || '').toString();
                    if (!startVal) {
                        if (msg) {
                            msg.classList.remove('hidden');
                            msg.className = 'text-sm text-red-600';
                            msg.textContent = 'Start time is required.';
                        }
                        return;
                    }
                    if (!endVal || new Date(endVal).getTime() <= new Date(startVal).getTime()) {
                        if (msg) {
                            msg.classList.remove('hidden');
                            msg.className = 'text-sm text-red-600';
                            msg.textContent = 'End time must be later than start time.';
                        }
                        return;
                    }
                    var payload = {
                        title: (fd.get('title') || '').toString(),
                        start_at: startVal,
                        end_at: endVal,
                        notes: (fd.get('notes') || '').toString()
                    };
                    fetch('ajax_save_scheduler_activity.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    }).then(function(r) { return r.json(); })
                      .then(function(data) {
                          if (!msg) return;
                          msg.classList.remove('hidden');
                          if (data && data.ok) {
                              msg.className = 'text-sm text-emerald-700';
                              msg.textContent = data.message || 'Activity saved.';
                              closeSpecialistActivityModal();
                              invalidateSchedulerEventCache();
                              if (window.calendarRef) window.calendarRef.refetchEvents();
                          } else {
                              msg.className = 'text-sm text-red-600';
                              msg.textContent = (data && data.message) ? data.message : 'Could not save activity.';
                          }
                      }).catch(function() {
                          if (!msg) return;
                          msg.classList.remove('hidden');
                          msg.className = 'text-sm text-red-600';
                          msg.textContent = 'Request failed.';
                      });
                });
            }
            
            function getSchedulerEventDisplayTitle(ev) {
                var ep = ev.extendedProps || {};
                var type = String(ep.type || '').toLowerCase();
                var raw = String(ev.title || '').trim();
                raw = raw.replace(/\s+\(\d{1,2}:\d{2}\s*(?:AM|PM)\s*-\s*\d{1,2}:\d{2}\s*(?:AM|PM)\)\s*$/i, '');
                if (type === 'cancelled') {
                    var pnCancel = ep.patientName ? String(ep.patientName).trim() : '';
                    return (pnCancel || raw) + ' - Cancelled';
                }
                if (type === 'appointment' || type === 'appointment_request') {
                    var pn = ep.patientName ? String(ep.patientName).trim() : '';
                    var sub = '';
                    if (type === 'appointment') {
                        sub = (ep.patientEmail ? String(ep.patientEmail).trim() : '')
                            || (ep.specialistName ? String(ep.specialistName).trim() : '')
                            || (ep.serviceType ? String(ep.serviceType).trim() : '');
                    } else {
                        sub = (ep.specialistName ? String(ep.specialistName).trim() : '')
                            || (ep.departmentName ? String(ep.departmentName).trim() : '');
                    }
                    if (pn && sub) return pn + ' - ' + sub;
                    return pn || raw;
                }
                return raw || 'Event';
            }

            function setViewBtnActive(viewName) {
                var map = { viewMonth: 'dayGridMonth', viewWeek: 'dayGridWeek', viewDay: 'timeGridDay' };
                ['viewMonth', 'viewWeek', 'viewDay'].forEach(function(id, idx) {
                    var btn = document.getElementById(id);
                    if (!btn) return;
                    var isActive = map[id] === viewName;
                    var borderClass = idx < 2 ? ' border-r border-slate-300' : '';
                    btn.className = 'view-mode-btn px-2.5 py-1.5 transition-colors text-xs font-semibold' + borderClass + ' ' + (isActive ? 'bg-blue-100 text-[#005af5]' : 'text-slate-600 hover:bg-slate-200');
                });
            }

            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridWeek',
                timeZone: 'local',
                headerToolbar: { left: 'prev,next today', center: 'title', right: '' },
                height: '100%',
                expandRows: true,
                slotMinTime: '08:00:00',
                slotMaxTime: '21:00:00',
                slotLabelFormat: { hour: 'numeric', minute: '2-digit', hour12: true },
                slotLabelInterval: '01:00:00',
                slotDuration: '00:30:00',
                allDaySlot: false,
                nowIndicator: true,
                slotEventOverlap: false,
                eventMaxStack: 3,
                eventMinHeight: 26,
                dayMaxEvents: false,
                views: {
                    dayGridMonth: { dayMaxEvents: 3 }
                },
                dayHeaderContent: function(arg) {
                    var d = arg.date;
                    var now = new Date();
                    var isToday = d.getDate() === now.getDate() && d.getMonth() === now.getMonth() && d.getFullYear() === now.getFullYear();
                    var api = arg.view && arg.view.calendar ? arg.view.calendar : calendar;
                    var label = api && api.formatDate ? api.formatDate(d, { weekday: 'short', month: 'numeric', day: 'numeric' }) : '';
                    var cls = isToday ? ' bg-blue-600/20 text-blue-700 rounded px-2 py-1 font-medium' : '';
                    return { html: '<div class="font-medium text-slate-500' + cls + '">' + label + '</div>' };
                },
                datesSet: function(arg) {
                    setViewBtnActive(arg.view.type);
                },
                eventContent: function(arg) {
                    var timeStr = '';
                    var eventDurationMins = 0;
                    var ep = arg.event.extendedProps || {};
                    var evType = String(ep.type || '').toLowerCase();
                    var showSingleLineOnly = evType === 'appointment' || evType === 'allotted' || evType === 'counselling';
                    if (arg.event.start && arg.event.end) {
                        var s = arg.event.start, e = arg.event.end;
                        eventDurationMins = Math.max(0, Math.round((e.getTime() - s.getTime()) / 60000));
                        timeStr = (s.getHours() % 12 || 12) + ':' + (s.getMinutes() < 10 ? '0' : '') + s.getMinutes() + (s.getHours() < 12 ? ' AM' : ' PM') + ' - ' + (e.getHours() % 12 || 12) + ':' + (e.getMinutes() < 10 ? '0' : '') + e.getMinutes() + (e.getHours() < 12 ? ' AM' : ' PM');
                    }
                    var wrap = document.createElement('div');
                    wrap.className = 'flex flex-col gap-0.5 overflow-hidden';
                    var t = document.createElement('span');
                    t.className = 'fc-event-title font-semibold text-[11px] truncate';
                    if (showSingleLineOnly && timeStr) {
                        t.textContent = getSchedulerEventDisplayTitle(arg.event) + ' (' + timeStr + ')';
                    } else {
                        t.textContent = getSchedulerEventDisplayTitle(arg.event);
                    }
                    wrap.appendChild(t);
                    if (!showSingleLineOnly && timeStr && eventDurationMins >= 35) {
                        var sub = document.createElement('span');
                        sub.className = 'text-[10px] opacity-90';
                        sub.textContent = timeStr;
                        wrap.appendChild(sub);
                    }
                    return { domNodes: [wrap] };
                },
                eventDidMount: function(arg) {
                    var ev = arg.event;
                    var ep = ev.extendedProps || {};
                    var type = String(ep.type || '').toLowerCase();
                    var status = String(ep.status || '').toLowerCase();
                    var tooltip = getSchedulerEventDisplayTitle(ev);
                    if (ev.start && ev.end) {
                        var s = ev.start, e = ev.end;
                        var range = (s.getHours() % 12 || 12) + ':' + (s.getMinutes() < 10 ? '0' : '') + s.getMinutes() + (s.getHours() < 12 ? ' AM' : ' PM')
                            + ' - ' + (e.getHours() % 12 || 12) + ':' + (e.getMinutes() < 10 ? '0' : '') + e.getMinutes() + (e.getHours() < 12 ? ' AM' : ' PM');
                        tooltip += ' (' + range + ')';
                    }
                    arg.el.setAttribute('title', tooltip);
                    var bg = '#2563eb';
                    if (status === 'cancelled' || type === 'cancelled') bg = '#dc2626';
                    else if (status === 'completed') bg = '#4b5563';
                    else if (status === 'no-show') bg = '#991b1b';
                    else if (type === 'allotted') bg = '#059669';
                    else if (type === 'counselling') bg = '#7c3aed';
                    else if (type === 'scheduler_activity') bg = '#0f766e';
                    else if (type === 'centre_head_meeting') bg = '#7c3aed';
                    else if (type === 'approved_leave') bg = '#dc2626';
                    arg.el.style.backgroundColor = bg;
                    arg.el.style.borderColor = bg;
                    arg.el.style.color = '#ffffff';
                    arg.el.style.borderWidth = '1px';
                    arg.el.style.borderRadius = '6px';
                    arg.el.style.boxShadow = '0 1px 2px rgba(0,0,0,0.18)';
                },
                dateClick: function(info) {
                    var s = info.date;
                    if (!(s instanceof Date) || isNaN(s.getTime())) return;
                    var y = s.getFullYear();
                    var m = String(s.getMonth() + 1).padStart(2, '0');
                    var d = String(s.getDate()).padStart(2, '0');
                    var hh = String(s.getHours()).padStart(2, '0');
                    var mm = String(s.getMinutes()).padStart(2, '0');
                    var slotSql = y + '-' + m + '-' + d + ' ' + hh + ':' + mm + ':00';
                    if (isHodScheduler) openHodSlotModal(slotSql);
                    else openSpecialistActivityModal(slotSql);
                },
                events: function(info, successCallback, failureCallback) {
                    function applyFilter(data) {
                        var roomSel = document.getElementById('schedulerRoomFilter');
                        var rid = roomSel && roomSel.value ? parseInt(roomSel.value, 10) : 0;
                        var filtered = rid > 0 ? data.filter(function(e) {
                            var ep = e.extendedProps || {};
                            return (parseInt(ep.resourceId, 10) || 0) === rid;
                        }) : data;
                        var patientFilter = document.getElementById('patientFilter') ? document.getElementById('patientFilter').value.toLowerCase().trim() : '';
                        if (!patientFilter) return filtered;
                        return filtered.filter(function(e) {
                            if (e.extendedProps && e.extendedProps.type === 'approved_leave') return true;
                            return e.title && e.title.toLowerCase().includes(patientFilter);
                        });
                    }
                    function specialistFilterQuery() {
                        var sel = document.getElementById('hodSpecialistFilter');
                        var q = [];
                        if (isHodScheduler && hodDepartmentId > 0) {
                            q.push('hod_department_id=' + encodeURIComponent(String(hodDepartmentId)));
                        }
                        if (sel && sel.value) {
                            q.push('filter_staff_id=' + encodeURIComponent(sel.value));
                        }
                        return q.length ? ('?' + q.join('&')) : '';
                    }
                    var currentKey = specialistFilterQuery();
                    if (allEventsCache && allEventsCacheKey === currentKey) {
                        successCallback(applyFilter(allEventsCache));
                        return;
                    }
                    fetch('fetch_events_specialist.php' + currentKey)
                        .then(function(r) {
                            return r.text().then(function(text) {
                                var data = null;
                                try {
                                    data = text ? JSON.parse(text) : [];
                                } catch (err) {
                                    console.error('Invalid scheduler events response', text);
                                    throw err;
                                }
                                if (!r.ok) {
                                    console.error('Scheduler events request failed ' + JSON.stringify(data));
                                    return [];
                                }
                                if (!Array.isArray(data)) {
                                    console.error('Scheduler events response was not an array ' + JSON.stringify(data));
                                    return [];
                                }
                                return data;
                            });
                        })
                        .then(function(data) {
                            allEventsCache = data;
                            allEventsCacheKey = currentKey;
                            successCallback(applyFilter(data));
                        })
                        .catch(function(e) {
                            console.error('Error fetching events', e);
                            failureCallback(e);
                        });
                },
                eventClick: function(info) {
                    info.jsEvent.preventDefault();
                    var ep = info.event.extendedProps || {};
                    var t = ep.type || '';
                    if (t === 'allotted' && ep.registrationId) {
                        if (ep.reportUrl) {
                            window.location.href = ep.reportUrl;
                            return;
                        }
                        var startD = eventStartDate(info.event);
                        var canTime = canCancelByTimeCutoff(startD);
                        var sDate = info.event.start ? new Date(info.event.start) : null;
                        var dateStr = '';
                        var timeStr = '';
                        if (sDate && !isNaN(sDate.getTime())) {
                            var y = sDate.getFullYear();
                            var m = String(sDate.getMonth() + 1).padStart(2, '0');
                            var d = String(sDate.getDate()).padStart(2, '0');
                            var hh = String(sDate.getHours()).padStart(2, '0');
                            var mm = String(sDate.getMinutes()).padStart(2, '0');
                            var ss = String(sDate.getSeconds()).padStart(2, '0');
                            dateStr = y + '-' + m + '-' + d;
                            timeStr = hh + ':' + mm + ':' + ss;
                        }
                        pendingAllocation = {
                            registrationId: ep.registrationId,
                            staffId: ep.staffId || 0,
                            requestId: ep.requestId || 0,
                            appointmentId: ep.appointmentId || 0,
                            slotDate: dateStr,
                            slotTime: timeStr
                        };
                        if (allocationModalTitle) allocationModalTitle.textContent = ep.patientName || info.event.title || 'Session';
                        if (allocationModalMeta) {
                            var range = '';
                            if (info.event.start) {
                                var s = info.event.start;
                                if (typeof s === 'string') s = new Date(s);
                                var e = info.event.end;
                                if (typeof e === 'string') e = new Date(e);
                                if (s && !isNaN(s.getTime())) {
                                    range = s.toLocaleString(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
                                    if (e && !isNaN(e.getTime())) range += ' – ' + e.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                                }
                            }
                            allocationModalMeta.textContent = range || 'Allotted session';
                        }
                        if (allocationAthleteName) allocationAthleteName.textContent = ep.patientName || info.event.title || '—';
                        if (allocationSpecialistName) allocationSpecialistName.textContent = ep.specialistName || '—';
                        if (allocationDepartmentName) allocationDepartmentName.textContent = ep.departmentName || '—';
                        if (allocationSlotDate || allocationSlotTime) {
                            var sDate = info.event.start ? new Date(info.event.start) : null;
                            var eDate = info.event.end ? new Date(info.event.end) : null;
                            if (allocationSlotDate) allocationSlotDate.textContent = (sDate && !isNaN(sDate.getTime())) ? sDate.toLocaleDateString(undefined, { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' }) : '—';
                            if (allocationSlotTime) {
                                if (sDate && !isNaN(sDate.getTime())) {
                                    var startLabel = sDate.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                                    var endLabel = (eDate && !isNaN(eDate.getTime())) ? eDate.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) : '';
                                    allocationSlotTime.textContent = endLabel ? (startLabel + ' – ' + endLabel) : startLabel;
                                } else {
                                    allocationSlotTime.textContent = '—';
                                }
                            }
                        }
                        if (allocationDeadlineLabel) allocationDeadlineLabel.textContent = formatDeadline(startD);
                        if (allocationModalExpired) {
                            if (!canTime) {
                                allocationModalExpired.classList.remove('hidden');
                                allocationModalExpired.textContent = 'Cancellation deadline has passed for this session (must cancel on or before ' + formatDeadline(startD) + ').';
                            } else {
                                allocationModalExpired.classList.add('hidden');
                                allocationModalExpired.textContent = '';
                            }
                        }
                        if (allocationModalCancel) allocationModalCancel.disabled = !canTime;
                        if (allocationModal) allocationModal.classList.remove('hidden');
                        return;
                    }
                    if (t === 'approved_leave' || t === 'centre_head_meeting' || t === 'scheduler_activity') {
                        openSchedulerEventInfoModal(info.event);
                        return;
                    }
                    alert(t === 'schedule_block' ? 'Availability / clinic block (not an allotted client session).' : ('Event: ' + info.event.title));
                }
            });
            calendar.render();
            window.calendarRef = calendar;

            function syncCalendarSize() {
                if (calendar) calendar.updateSize();
            }
            requestAnimationFrame(syncCalendarSize);
            setTimeout(syncCalendarSize, 50);
            setTimeout(syncCalendarSize, 300);
            window.addEventListener('resize', syncCalendarSize);
            if (typeof ResizeObserver !== 'undefined' && calendarEl) {
                var calResizeObs = new ResizeObserver(syncCalendarSize);
                calResizeObs.observe(calendarEl);
            }

            var btnNew = document.getElementById('btnSchedulerNew');
            if (btnNew) {
                btnNew.addEventListener('click', function() {
                    if (isHodScheduler) openHodSlotModal('');
                    else openSpecialistActivityModal('');
                });
            }

            var viewModeBar = document.getElementById('viewModeBar');
            if (viewModeBar) {
                viewModeBar.addEventListener('click', function(e) {
                    var btn = e.target.closest('button[data-fc-view]');
                    if (!btn || !calendar) return;
                    e.preventDefault();
                    var view = btn.getAttribute('data-fc-view');
                    if (view) {
                        calendar.changeView(view);
                        setViewBtnActive(view);
                        requestAnimationFrame(syncCalendarSize);
                    }
                });
            }

            var clrF = document.getElementById('schedulerClearFilters');
            if (clrF) {
                clrF.addEventListener('click', function() {
                    var room = document.getElementById('schedulerRoomFilter');
                    if (room) room.value = '';
                    var pf = document.getElementById('patientFilter');
                    if (pf) pf.value = '';
                    var hs = document.getElementById('hodSpecialistFilter');
                    if (hs) hs.value = '';
                    invalidateSchedulerEventCache();
                    calendar.refetchEvents();
                });
            }
            var refBtn = document.getElementById('calRefresh');
            if (refBtn) {
                refBtn.addEventListener('click', function() {
                    invalidateSchedulerEventCache();
                    calendar.refetchEvents();
                });
            }
            var roomFilterEl = document.getElementById('schedulerRoomFilter');
            if (roomFilterEl) {
                roomFilterEl.addEventListener('change', function() {
                    calendar.refetchEvents();
                });
            }

            var pcFilter = document.getElementById('patientFilter');
            if (pcFilter) {
                pcFilter.addEventListener('input', function() {
                    calendar.refetchEvents();
                });
            }
            var hodSpecFilter = document.getElementById('hodSpecialistFilter');
            if (hodSpecFilter) {
                hodSpecFilter.addEventListener('change', function() {
                    allEventsCache = null;
                    allEventsCacheKey = '';
                    calendar.refetchEvents();
                });
            }
        });
    </script>

</body>
</html>
