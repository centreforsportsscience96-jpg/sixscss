<?php
require_once __DIR__ . '/includes/session_init.php';

// Prevent browser caching so DB changes (e.g. registration date) are always reflected
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = rbac_session_effective_role();
if ($active_role === '') {
    $active_role = 'Admin';
}

$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$view = (isset($_GET['view']) && $_GET['view'] === 'past') ? 'past' : 'registrations';

require_once __DIR__ . '/includes/internship_certificate_data.php';
internship_cert_ensure_table($conn);
$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr_cert || $cr_cert->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}
$cr_cert_at = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued_at'");
if (!$cr_cert_at || $cr_cert_at->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued_at DATETIME NULL DEFAULT NULL");
}
$conn->query("UPDATE registrations r INNER JOIN internship_certificate_saved ics ON ics.registration_id = r.id SET r.certificate_issued_at = COALESCE(r.certificate_issued_at, ics.updated_at) WHERE r.certificate_issued = 1 AND r.certificate_issued_at IS NULL");
$has_active_u = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if (!$has_active_u || $has_active_u->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1");
}
$has_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$has_reg = $has_reg && $has_reg->num_rows > 0;
$sel_active_past = ", COALESCE(u.active, 1) AS account_active";

$selected_college = isset($_GET['college']) ? trim($_GET['college']) : '';
$selected_batch = isset($_GET['batch']) ? (int) $_GET['batch'] : null;
if ($selected_batch <= 0)
    $selected_batch = null;
$selected_month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) ? $_GET['month'] : date('Y-m');

$colleges = [];
$cr = $conn->query("SELECT DISTINCT college FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND college IS NOT NULL AND TRIM(college) != '' ORDER BY college");
if ($cr && $cr->num_rows > 0) {
    while ($row = $cr->fetch_assoc())
        $colleges[] = $row['college'];
}

$months = [];
$mr = $conn->query("SELECT DISTINCT DATE_FORMAT(reg_date, '%Y-%m') AS ym FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND reg_date IS NOT NULL ORDER BY ym DESC");
if ($mr && $mr->num_rows > 0) {
    while ($row = $mr->fetch_assoc())
        $months[] = $row['ym'];
}
if (!in_array(date('Y-m'), $months)) {
    array_unshift($months, date('Y-m'));
}

function interns_url_params(array $overrides = []): string
{
    global $selected_college, $selected_batch, $selected_month, $view;
    $v = array_key_exists('view', $overrides) ? $overrides['view'] : $view;
    $c = array_key_exists('college', $overrides) ? $overrides['college'] : $selected_college;
    $b = array_key_exists('batch', $overrides) ? $overrides['batch'] : $selected_batch;
    $m = array_key_exists('month', $overrides) ? $overrides['month'] : $selected_month;
    $q = [];
    if ($v === 'past') {
        $q['view'] = 'past';
    }
    if ($c !== '') {
        $q['college'] = $c;
    }
    if ($b !== null && $b > 0) {
        $q['batch'] = $b;
    }
    if ($m !== '') {
        $q['month'] = $m;
    }
    return $q ? ('?' . http_build_query($q)) : '';
}

$intern_count = 0;
$interns = null;
$past_interns = [];

if ($view === 'past') {
    $sql_past = "SELECT r.*, r.certificate_issued_at,
        TRIM(COALESCE(ics.issued_on, '')) AS cert_issued_on,
        ics.updated_at AS cert_saved_updated,
        u.id AS user_id, u.username" . $sel_active_past . "
        FROM registrations r
        LEFT JOIN internship_certificate_saved ics ON ics.registration_id = r.id
        LEFT JOIN users u ON u.role = 'Interns' AND " . ($has_reg ? "u.registration_id = r.id" : "u.username = CONCAT('INT', LPAD(r.id, 5, '0'))") . "
        WHERE category = 'intern' AND COALESCE(r.certificate_issued, 0) = 1";
    $params = [];
    $types = '';
    if ($selected_college !== '') {
        $sql_past .= " AND LOWER(TRIM(r.college)) = LOWER(TRIM(?))";
        $params[] = $selected_college;
        $types .= 's';
    }
    if ($selected_batch !== null) {
        $sql_past .= " AND r.batch_number = ?";
        $params[] = $selected_batch;
        $types .= 'i';
    }
    $sql_past .= " ORDER BY COALESCE(ics.updated_at, r.reg_date) DESC, r.full_name ASC";
    if (!empty($params)) {
        $st = $conn->prepare($sql_past);
        if ($st) {
            $st->bind_param($types, ...$params);
            $st->execute();
            $rp = $st->get_result();
            while ($rp && ($row = $rp->fetch_assoc())) {
                $past_interns[] = $row;
            }
            $st->close();
        }
    } else {
        $rp = $conn->query($sql_past);
        if ($rp) {
            while ($row = $rp->fetch_assoc()) {
                $past_interns[] = $row;
            }
        }
    }
    $intern_count = count($past_interns);
} else {
    $base_sql = "SELECT * FROM registrations WHERE category = 'intern' AND COALESCE(certificate_issued,0) = 0";
    $count_sql = "SELECT COUNT(*) FROM registrations WHERE category = 'intern' AND COALESCE(certificate_issued,0) = 0";
    $params = [];
    $types = '';
    
    if ($selected_month !== '') {
        $base_sql .= " AND DATE_FORMAT(reg_date, '%Y-%m') = ?";
        $count_sql .= " AND DATE_FORMAT(reg_date, '%Y-%m') = ?";
        $params[] = $selected_month;
        $types .= 's';
    }

    if ($selected_college !== '') {
        $base_sql .= " AND LOWER(TRIM(college)) = LOWER(TRIM(?))";
        $count_sql .= " AND LOWER(TRIM(college)) = LOWER(TRIM(?))";
        $params[] = $selected_college;
        $types .= 's';
    }
    if ($selected_batch !== null) {
        $base_sql .= " AND batch_number = ?";
        $count_sql .= " AND batch_number = ?";
        $params[] = $selected_batch;
        $types .= 'i';
    }
    $base_sql .= " ORDER BY batch_number ASC, reg_date DESC";

    if (!empty($params)) {
        $stmt = $conn->prepare($count_sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $intern_count = $stmt->get_result()->fetch_row()[0] ?? 0;
        $stmt->close();
        $stmt = $conn->prepare($base_sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $interns = $stmt->get_result();
        $stmt->close();
    } else {
        $intern_count = $conn->query($count_sql)->fetch_row()[0] ?? 0;
        $interns = $conn->query($base_sql);
    }
}

$batch_counts = [];
$batch_res = $conn->prepare("SELECT batch_number, COUNT(*) AS c FROM registrations WHERE category = 'intern' AND COALESCE(certificate_issued,0) = 0 AND batch_number IS NOT NULL AND DATE_FORMAT(reg_date, '%Y-%m') = ? GROUP BY batch_number ORDER BY batch_number");
if ($batch_res) {
    $batch_res->bind_param("s", $selected_month);
    $batch_res->execute();
    $br_res = $batch_res->get_result();
    while ($r = $br_res->fetch_assoc())
        $batch_counts[(int) $r['batch_number']] = (int) $r['c'];
    $batch_res->close();
}
$current_batch = $batch_counts ? max(array_keys($batch_counts)) : 0;
$cap_per_batch = 50;

$admin_user_id = (int) ($_SESSION['user_id'] ?? 0);
$admin_has_internship_coordinator = false;
if ($admin_user_id > 0) {
    $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($ap && $ap->num_rows > 0)
        $admin_has_internship_coordinator = true;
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
    <title>Interns - Front Desk | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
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

    <?php $nav_active = 'interns';
    include __DIR__ . '/includes/admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative p-6 flex justify-between items-center" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16">
                    </path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-[#0a192f]">Interns</h1>
                    <p class="text-slate-500 text-sm mt-1"><strong>Intern Registrations</strong> lists active interns
                        (certificate not yet issued). <strong>Past Interns</strong> lists those with an issued
                        certificate.</p>
                </div>
                <a href="admin_dashboard.php"
                    class="bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm px-5 py-2 rounded-lg font-medium transition">←
                    Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 px-6 py-3 rounded-xl">
                    <span
                        class="text-slate-500 text-sm"><?php echo $view === 'past' ? 'Past interns' : 'Active interns'; ?></span>
                    <span class="text-2xl font-bold text-yellow-400 ml-2"><?php echo (int) $intern_count; ?></span>
                </div>
                <?php if ($view === 'registrations'): ?>
                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 px-6 py-3 rounded-xl">
                        <span class="text-slate-500 text-sm">Current batch</span>
                        <span
                            class="text-2xl font-bold text-[#0a192f] ml-2"><?php echo $current_batch ? 'Batch ' . $current_batch : '—'; ?></span>
                    </div>
                    <div class="text-slate-500 text-sm">Cap: <?php echo $cap_per_batch; ?> per batch</div>
                    <?php if (!empty($batch_counts)): ?>
                        <div class="flex flex-wrap gap-2 items-center">
                            <?php if ($selected_batch !== null): ?>
                                <a href="<?php echo htmlspecialchars('interns.php' . interns_url_params(['batch' => null])); ?>"
                                    class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] rounded-lg text-xs font-medium transition border border-slate-200">All
                                    batches</a>
                            <?php endif; ?>
                            <?php foreach ($batch_counts as $bn => $cnt): ?>
                                <?php
                                $active = ($selected_batch === (int) $bn);
                                ?>
                                <a href="<?php echo htmlspecialchars('interns.php' . interns_url_params(['batch' => (int) $bn])); ?>"
                                    class="px-3 py-1.5 rounded-lg text-xs font-medium transition <?php echo $active ? 'bg-[#005af5] text-white border border-blue-500' : 'bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200'; ?>">Batch
                                    <?php echo (int) $bn; ?>: <?php echo (int) $cnt; ?>/<?php echo $cap_per_batch; ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="flex-shrink-0 border-b border-slate-200 bg-white/80 px-2 md:px-4 flex gap-1 rounded-t-2xl">
                <a href="<?php echo htmlspecialchars('interns.php' . interns_url_params(['view' => 'registrations'])); ?>"
                    class="px-4 py-3 font-semibold transition rounded-t-lg <?php echo $view === 'registrations' ? 'bg-blue-50 text-blue-600 border-b-2 border-blue-500 -mb-px' : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'; ?>">Intern
                    Registrations</a>
                <a href="<?php echo htmlspecialchars('interns.php' . interns_url_params(['view' => 'past'])); ?>"
                    class="px-4 py-3 font-semibold transition rounded-t-lg <?php echo $view === 'past' ? 'bg-blue-50 text-blue-600 border-b-2 border-blue-500 -mb-px' : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'; ?>">Past
                    Interns</a>
            </div>

            <div
                class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-t-0 rounded-b-2xl rounded-tr-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
                    <h2 class="text-lg font-bold text-[#0a192f]">
                        <?php echo $view === 'past' ? 'Past interns' : 'Intern Registrations'; ?><?php if ($selected_batch !== null): ?>
                            <span class="text-yellow-400 font-normal">(Batch
                                <?php echo $selected_batch; ?>)</span><?php endif; ?></h2>
                    <div class="flex items-center gap-3 flex-wrap">
                        <?php
                        $export_params = [];
                        if ($selected_college !== '')
                            $export_params['college'] = $selected_college;
                        if ($selected_batch !== null)
                            $export_params['batch'] = $selected_batch;
                        $export_qs = $export_params ? '?' . http_build_query($export_params) : '';
                        ?>
                        <input type="text" id="internNameSearch" placeholder="Search by name or date registered..."
                            class="bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg min-w-[220px] focus:border-[#005af5] outline-none placeholder-slate-400"
                            autocomplete="off">
                        <?php if ($view === 'registrations'): ?>
                            <a href="export_interns_names.php<?php echo $export_qs; ?>"
                                class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-lg font-medium transition text-sm">📥
                                Export Excel (Names)</a>
                        <?php endif; ?>
                        <label for="collegeFilter" class="text-slate-500 text-sm">College</label>
                        <select id="collegeFilter"
                            class="bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg min-w-[200px] focus:border-[#005af5] outline-none">
                            <option value="">All colleges</option>
                            <?php foreach ($colleges as $c): ?>
                                <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $selected_college === $c ? 'selected' : ''; ?>><?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label for="monthFilter" class="text-slate-500 text-sm">Month</label>
                        <select id="monthFilter"
                            class="bg-slate-50 border border-slate-300 text-[#0a192f] px-4 py-2 rounded-lg min-w-[150px] focus:border-[#005af5] outline-none">
                            <?php foreach ($months as $m): ?>
                                <option value="<?php echo htmlspecialchars($m); ?>" <?php echo $selected_month === $m ? 'selected' : ''; ?>><?php echo date('M Y', strtotime($m . '-01')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if ($view === 'registrations'): ?>
                    <div class="overflow-auto max-h-[calc(100vh-20rem)] border border-white/50 rounded-xl mx-4 mb-4">
                        <table class="w-full text-left border-collapse min-w-[900px]">
                            <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                                <tr
                                    class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                    <th class="p-4 font-medium whitespace-nowrap">Sl.No</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Batch</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Batch code</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Name</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Aadhaar</th>
                                    <th class="p-4 font-medium whitespace-nowrap">College / Course</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Contact</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Amount paid</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Payment</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Photo</th>
                                    <th class="p-4 font-medium whitespace-nowrap">NOC</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Date Registered</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if ($interns && $interns->num_rows > 0) {
                                    $sl_no = 1;
                                    while ($row = $interns->fetch_assoc()) {
                                        $college = $row['college'] ?? '—';
                                        $course = ($row['course_type'] ?? '') . ($row['degree_year'] ? ' / ' . $row['degree_year'] : '');
                                        $payment = $row['payment_mode'] ?? '—';
                                        if (!empty($row['utr_no']) && ($row['payment_mode'] ?? '') === 'Online payment') {
                                            $payment = 'Online (UTR: ' . htmlspecialchars($row['utr_no']) . ')';
                                        }
                                        $aadhaar = $row['aadhaar_number'] ?? '';
                                        $aadhaar_display = (strlen($aadhaar) === 12) ? ('XXXX XXXX ' . substr($aadhaar, -4)) : '—';
                                        $photo_path = $row['photo_path'] ?? '';
                                        $noc_path = $row['noc_path'] ?? '';
                                        $noc_brought = !empty($row['noc_brought']);
                                        $photo_verified = !empty($row['photo_verified']);
                                        $noc_verified = !empty($row['noc_verified']);
                                        $amount_paid = $row['amount_paid'] ?? '';
                                        $batch_num = isset($row['batch_number']) && $row['batch_number'] !== null && $row['batch_number'] !== '' ? (int) $row['batch_number'] : null;
                                        $adm_initial = strtoupper(substr($row['full_name'] ?? '?', 0, 1));
                                        $adm_avatar = $photo_path
                                            ? "<span class='inline-flex items-center gap-2'><span class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0 relative inline-flex'><img src='" . htmlspecialchars($photo_path, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-600' style='display:none'>" . htmlspecialchars($adm_initial) . "</span></span>" . htmlspecialchars($row['full_name']) . "</span>"
                                            : "<span class='inline-flex items-center gap-2'><span class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-600 flex-shrink-0'>" . htmlspecialchars($adm_initial) . "</span>" . htmlspecialchars($row['full_name']) . "</span>";
                                        $reg_date_display = isset($row['reg_date']) ? date('M j, Y g:i A', strtotime($row['reg_date'])) : '';
                                        $reg_date_raw = isset($row['reg_date']) ? date('Y-m-d', strtotime($row['reg_date'])) : '';
                                        $search_text = strtolower(($row['full_name'] ?? '') . ' ' . $reg_date_display . ' ' . $reg_date_raw);
                                        echo "<tr class='hover:bg-slate-50 transition intern-row' data-search='" . htmlspecialchars($search_text, ENT_QUOTES) . "'>";
                                        echo "<td class='p-4 text-slate-500'>" . $sl_no++ . "</td>";
                                        echo "<td class='p-4 font-medium text-slate-800'>" . ($batch_num ? 'Batch ' . $batch_num : '—') . "</td>";
                                        echo "<td class='p-4 font-mono font-semibold text-amber-600'>" . htmlspecialchars($row['batch_code'] ?? '—') . "</td>";
                                        echo "<td class='p-4 font-bold'><a href='view_profile.php?id=" . (int) $row['id'] . "' class='block text-[#0a192f] hover:text-[#005af5] transition'>" . $adm_avatar . "</a></td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($aadhaar_display) . "</td>";
                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($college) . "<br><span class='text-slate-500 text-xs'>" . htmlspecialchars($course) . "</span></td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($row['phone']) . "<br><span class='text-xs'>" . htmlspecialchars($row['email']) . "</span></td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($amount_paid ?: '—') . "</td>";
                                        echo "<td class='p-4 text-slate-500'>" . $payment . "</td>";
                                        echo "<td class='p-4'>" . ($photo_path ? "<a href='" . htmlspecialchars($photo_path) . "' target='_blank' class='text-[#005af5] hover:underline font-medium'>View</a>" : "—") . ($photo_verified ? " <span class='text-emerald-600 font-semibold text-xs ml-1'>Verified</span>" : "") . "</td>";
                                        echo "<td class='p-4'>" . ($noc_path ? "<a href='" . htmlspecialchars($noc_path) . "' target='_blank' class='text-[#005af5] hover:underline font-medium'>View</a>" : ($noc_brought ? 'Brought along' : '—')) . ($noc_verified ? " <span class='text-emerald-600 font-semibold text-xs ml-1'>Received</span>" : "") . "</td>";
                                        echo "<td class='p-4 text-slate-500'>" . ($reg_date_display ?: '—') . "</td>";
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='12' class='p-8 text-center text-slate-500'>No intern registrations yet.</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="overflow-auto max-h-[calc(100vh-20rem)] border border-white/50 rounded-xl mx-4 mb-4">
                        <table class="w-full text-left border-collapse min-w-[1000px]">
                            <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                                <tr
                                    class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                    <th class="p-4 font-medium whitespace-nowrap">Sl.No</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Batch</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Batch code</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Name</th>
                                    <th class="p-4 font-medium whitespace-nowrap">College / Course</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Contact</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Certificate issued</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Username</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Login</th>
                                    <th class="p-4 font-medium whitespace-nowrap">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/50 text-sm">
                                <?php
                                if (count($past_interns) > 0) {
                                    $sl_no = 1;
                                    foreach ($past_interns as $row) {
                                        $college = $row['college'] ?? '—';
                                        $course = ($row['course_type'] ?? '') . ($row['degree_year'] ? ' / ' . $row['degree_year'] : '');
                                        $ion = trim($row['cert_issued_on'] ?? '');
                                        $issued_at = $row['certificate_issued_at'] ?? null;
                                        if ($ion !== '') {
                                            $cert_disp = $ion;
                                        } elseif (!empty($issued_at)) {
                                            $cert_disp = date('M j, Y', strtotime($issued_at));
                                        } elseif (!empty($row['cert_saved_updated'])) {
                                            $cert_disp = date('M j, Y', strtotime($row['cert_saved_updated']));
                                        } else {
                                            $cert_disp = '—';
                                        }
                                        $username = trim((string) ($row['username'] ?? ''));
                                        $has_login = $username !== '';
                                        $acc_active = (int) ($row['account_active'] ?? 1) === 1;
                                        $batch_num = isset($row['batch_number']) && $row['batch_number'] !== null && $row['batch_number'] !== '' ? (int) $row['batch_number'] : null;
                                        $adm_initial = strtoupper(substr($row['full_name'] ?? '?', 0, 1));
                                        $photo_path = $row['photo_path'] ?? '';
                                        $adm_avatar = $photo_path
                                            ? "<span class='inline-flex items-center gap-2'><span class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0 relative inline-flex'><img src='" . htmlspecialchars($photo_path, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-600' style='display:none'>" . htmlspecialchars($adm_initial) . "</span></span>" . htmlspecialchars($row['full_name']) . "</span>"
                                            : "<span class='inline-flex items-center gap-2'><span class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-600 flex-shrink-0'>" . htmlspecialchars($adm_initial) . "</span>" . htmlspecialchars($row['full_name']) . "</span>";
                                        $reg_date_display = isset($row['reg_date']) ? date('M j, Y g:i A', strtotime($row['reg_date'])) : '';
                                        $reg_date_raw = isset($row['reg_date']) ? date('Y-m-d', strtotime($row['reg_date'])) : '';
                                        $search_text = strtolower(($row['full_name'] ?? '') . ' ' . $reg_date_display . ' ' . $reg_date_raw . ' ' . $cert_disp . ' ' . $username);
                                        $rid = (int) $row['id'];
                                        echo "<tr class='hover:bg-slate-50 transition intern-row intern-past-row' data-search='" . htmlspecialchars($search_text, ENT_QUOTES) . "'>";
                                        echo "<td class='p-4 text-slate-500'>" . $sl_no++ . "</td>";
                                        echo "<td class='p-4 font-medium text-slate-800'>" . ($batch_num ? 'Batch ' . $batch_num : '—') . "</td>";
                                        echo "<td class='p-4 font-mono font-semibold text-amber-600'>" . htmlspecialchars($row['batch_code'] ?? '—') . "</td>";
                                        echo "<td class='p-4 font-bold'><a href='view_profile.php?id=" . $rid . "' class='block text-[#0a192f] hover:text-[#005af5] transition'>" . $adm_avatar . "</a></td>";
                                        echo "<td class='p-4 text-slate-600'>" . htmlspecialchars($college) . "<br><span class='text-slate-500 text-xs'>" . htmlspecialchars($course) . "</span></td>";
                                        echo "<td class='p-4 text-slate-500'>" . htmlspecialchars($row['phone'] ?? '') . "<br><span class='text-xs'>" . htmlspecialchars($row['email'] ?? '') . "</span></td>";
                                        echo "<td class='p-4 text-slate-700'>" . htmlspecialchars($cert_disp) . "</td>";
                                        echo "<td class='p-4 font-mono text-amber-600 font-semibold' data-past-username>" . ($has_login ? htmlspecialchars($username) : '—') . "</td>";
                                        echo "<td class='p-4' data-login-cell>";
                                        if (!$has_login) {
                                            echo "<span class='text-slate-400 text-xs'>No account</span>";
                                        } elseif ($acc_active) {
                                            echo "<span class='inline-flex items-center gap-1.5 text-emerald-700 font-semibold text-xs'><span class='w-2 h-2 rounded-full bg-emerald-500'></span>Active</span>";
                                        } else {
                                            echo "<span class='inline-flex items-center gap-1.5 text-rose-700 font-semibold text-xs'><span class='w-2 h-2 rounded-full bg-rose-500'></span>Deactivated</span>";
                                        }
                                        echo "</td><td class='p-4'>";
                                        if (!$has_login) {
                                            echo "<span class='text-slate-400 text-xs'>—</span>";
                                        } else {
                                            $mk = $acc_active ? '0' : '1';
                                            $lbl = $acc_active ? 'Deactivate' : 'Activate';
                                            $cls = $acc_active ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500';
                                            echo "<button type='button' class='fd-past-toggle px-3 py-1.5 rounded-lg text-xs font-medium text-white transition " . $cls . "' data-reg-id=\"" . $rid . "\" data-make-active=\"" . $mk . "\">" . htmlspecialchars($lbl) . "</button>";
                                        }
                                        echo "</td></tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='10' class='p-8 text-center text-slate-500'>No past interns yet (no issued certificates).</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script>
        (function () {
            var viewPast = <?php echo $view === 'past' ? 'true' : 'false'; ?>;
            var baseQs = <?php echo json_encode(ltrim(interns_url_params(), '?')); ?>;
            document.getElementById('collegeFilter').addEventListener('change', function () {
                var val = this.value;
                var q = new URLSearchParams(baseQs || '');
                if (val) q.set('college', val); else q.delete('college');
                var s = q.toString();
                window.location = 'interns.php' + (s ? ('?' + s) : '');
            });
            document.getElementById('monthFilter').addEventListener('change', function () {
                var val = this.value;
                var q = new URLSearchParams(baseQs || '');
                if (val) q.set('month', val); else q.delete('month');
                // Reset batch filter when month changes to avoid invalid batch numbers
                q.delete('batch');
                var s = q.toString();
                window.location = 'interns.php' + (s ? ('?' + s) : '');
            });
        })();
        (function () {
            var searchEl = document.getElementById('internNameSearch');
            var rows = document.querySelectorAll('.intern-row');
            if (!searchEl || !rows.length) return;
            searchEl.addEventListener('input', function () {
                var q = (this.value || '').trim().toLowerCase();
                rows.forEach(function (tr) {
                    var text = (tr.getAttribute('data-search') || '');
                    tr.style.display = (q === '' || text.indexOf(q) !== -1) ? '' : 'none';
                });
            });
        })();
        document.querySelectorAll('.fd-past-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var regId = this.getAttribute('data-reg-id');
                var makeActive = this.getAttribute('data-make-active') === '1' ? 1 : 0;
                var tr = this.closest('tr');
                var loginCell = tr ? tr.querySelector('[data-login-cell]') : null;
                this.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', regId);
                fd.append('active', String(makeActive));
                fetch('it_intern_toggle_active.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        btn.disabled = false;
                        if (data.ok) {
                            var nowActive = makeActive === 1;
                            btn.setAttribute('data-make-active', nowActive ? '0' : '1');
                            btn.textContent = nowActive ? 'Deactivate' : 'Activate';
                            btn.className = 'fd-past-toggle px-3 py-1.5 rounded-lg text-xs font-medium text-white transition ' + (nowActive ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500');
                            if (loginCell) {
                                if (nowActive) {
                                    loginCell.innerHTML = '<span class="inline-flex items-center gap-1.5 text-emerald-700 font-semibold text-xs"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>Active</span>';
                                } else {
                                    loginCell.innerHTML = '<span class="inline-flex items-center gap-1.5 text-rose-700 font-semibold text-xs"><span class="w-2 h-2 rounded-full bg-rose-500"></span>Deactivated</span>';
                                }
                            }
                        } else {
                            alert(data.message || 'Failed');
                        }
                    })
                    .catch(function () { btn.disabled = false; alert('Request failed.'); });
            });
        });
    </script>


</body>

</html>
<?php if (isset($conn))
    $conn->close(); ?>