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
dept_session_backfill_existing_departments($conn);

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
                                    $session_staff_id = (int) ($row['allotted_staff_id'] ?? 0);
                                    if ($session_staff_id <= 0) {
                                        $session_staff_id = (int) $staff_id;
                                    }
                                    $session_assigned_dept_id = (int) ($row['session_department_id'] ?? 0);
                                    if ($session_assigned_dept_id <= 0) {
                                        $session_assigned_dept_id = (int) ($row['allotted_department_id'] ?? 0);
                                    }
                                    $session_appointment_id = dept_session_find_appointment_id(
                                        $conn,
                                        $reg_id,
                                        $session_staff_id,
                                        (string)($row['session_date'] ?? $row['appointment_date'] ?? ''),
                                        (string)($row['session_time'] ?? $row['appointment_time'] ?? '')
                                    );
                                    // Source of truth: resolve the department dynamically, prioritizing appointments for the session date
                                    [$resolved_dept_id, $resolved_dept_name] = dept_session_resolve_department(
                                        $conn,
                                        $reg_id,
                                        $session_staff_id,
                                        $session_appointment_id,
                                        (string)($row['session_date'] ?? $row['appointment_date'] ?? ''),
                                        $session_assigned_dept_id
                                    );
                                    $session_assigned_dept_id = (int) $resolved_dept_id;
                                    $session_dept_name = $resolved_dept_name;
                                    $fill_report_url = dept_session_report_url_for_department($conn, $reg_id, $session_dept_name, $session_appointment_id, $session_assigned_dept_id, 'dashboard');

                                    $d = trim((string)($row['session_date'] ?? $row['appointment_date'] ?? ''));
                                    $t = trim((string)($row['session_time'] ?? $row['appointment_time'] ?? ''));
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
