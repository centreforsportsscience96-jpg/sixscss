<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/patient_package_helpers.php';
require_once __DIR__ . '/includes/internship_certificate_data.php';

rbac_require_director_dashboard();

// Avoid hard-failing this dashboard when optional schema pieces are missing.
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

$has_internship_colleges_table = false;
$has_coach_registrations_table = false;
$chk_college = $conn->query("SHOW TABLES LIKE 'internship_colleges'");
if ($chk_college && $chk_college->num_rows > 0) {
    $has_internship_colleges_table = true;
}
$chk_coach_reg = $conn->query("SHOW TABLES LIKE 'coach_registrations'");
if ($chk_coach_reg && $chk_coach_reg->num_rows > 0) {
    $has_coach_registrations_table = true;
}

$allowed_tabs = ['coach', 'college', 'company'];
$active_tab = strtolower(trim((string)($_GET['tab'] ?? 'coach')));
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'coach';
}

$selected_coach_email = strtolower(trim((string)($_GET['coach_email'] ?? '')));
$selected_college_name = trim((string)($_GET['college'] ?? ''));
$selected_company = trim((string)($_GET['company'] ?? ''));
$org_modal_html = '';

$registration_cols = [];
$has_registrations_table = false;
$chk_regs_schema = $conn->query("SHOW TABLES LIKE 'registrations'");
if ($chk_regs_schema && $chk_regs_schema->num_rows > 0) {
    $has_registrations_table = true;
    $reg_cols_res = $conn->query("SHOW COLUMNS FROM registrations");
    if ($reg_cols_res) {
        while ($reg_col = $reg_cols_res->fetch_assoc()) {
            $field = (string)($reg_col['Field'] ?? '');
            if ($field !== '') {
                $registration_cols[strtolower($field)] = $field;
            }
        }
    }
}

$coaches = [];
$coach_detail_rows = [];
$coach_detail_name = '';
$coach_detail_count = 0;
$coach_detail_collection = 0.0;

if ($has_coach_registrations_table) {
    $coach_cols = [];
    $coach_cols_res = $conn->query("SHOW COLUMNS FROM coach_registrations");
    if ($coach_cols_res) {
        while ($coach_col = $coach_cols_res->fetch_assoc()) {
            $field = (string)($coach_col['Field'] ?? '');
            if ($field !== '') {
                $coach_cols[strtolower($field)] = $field;
            }
        }
    }

    $coach_name_expr = "''";
    if (isset($coach_cols['full_name'])) {
        $coach_name_expr = "COALESCE(cr.`" . $coach_cols['full_name'] . "`,'')";
    } elseif (isset($coach_cols['coach_name'])) {
        $coach_name_expr = "COALESCE(cr.`" . $coach_cols['coach_name'] . "`,'')";
    } else {
        $first = isset($coach_cols['first_name']) ? "COALESCE(cr.`" . $coach_cols['first_name'] . "`,'')" : "''";
        $middle = isset($coach_cols['middle_name']) ? "COALESCE(cr.`" . $coach_cols['middle_name'] . "`,'')" : "''";
        $last = isset($coach_cols['last_name']) ? "COALESCE(cr.`" . $coach_cols['last_name'] . "`,'')" : "''";
        $coach_name_expr = "CONCAT($first, ' ', $middle, ' ', $last)";
    }

    $coach_email_expr = isset($coach_cols['email']) ? "COALESCE(cr.`" . $coach_cols['email'] . "`,'')" : "''";
    $coach_phone_expr = isset($coach_cols['phone_number'])
        ? "COALESCE(cr.`" . $coach_cols['phone_number'] . "`,'')"
        : (isset($coach_cols['phone']) ? "COALESCE(cr.`" . $coach_cols['phone'] . "`,'')" : "''");
    $coach_institution_expr = isset($coach_cols['institution_name']) ? "COALESCE(cr.`" . $coach_cols['institution_name'] . "`,'')" : "''";
    $coach_institution_type_expr = isset($coach_cols['institution_type']) ? "COALESCE(cr.`" . $coach_cols['institution_type'] . "`,'')" : "''";
    $coach_order_expr = isset($coach_cols['created_at']) ? "cr.`" . $coach_cols['created_at'] . "`" : "cr.id";

    $coach_stats_by_email = [];
    if ($has_registrations_table) {
        if (isset($registration_cols['coach_email'])) {
            $sum_expr = "0";
            if (isset($registration_cols['amount_paid'])) {
                $sum_expr = "COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(12,2))), 0)";
            }
            $athlete_count_expr = "0";
            if (isset($registration_cols['category'])) {
                $athlete_count_expr = "SUM(CASE WHEN LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete') THEN 1 ELSE 0 END)";
            }
            $coach_stats_sql = "
                SELECT
                    LOWER(TRIM(COALESCE(coach_email,''))) AS coach_email_key,
                    COUNT(*) AS people_count,
                    $athlete_count_expr AS athlete_count,
                    $sum_expr AS total_collection
                FROM registrations
                WHERE COALESCE(TRIM(coach_email),'') <> ''
                  AND LOWER(TRIM(COALESCE(coach_email,''))) LIKE '%@%'
                GROUP BY LOWER(TRIM(COALESCE(coach_email,'')))
            ";
            $coach_stats_res = $conn->query($coach_stats_sql);
            if ($coach_stats_res && $coach_stats_res->num_rows > 0) {
                while ($stat = $coach_stats_res->fetch_assoc()) {
                    $k = strtolower(trim((string)($stat['coach_email_key'] ?? '')));
                    if ($k === '') {
                        continue;
                    }
                    $coach_stats_by_email[$k] = [
                        'people_count' => (int)($stat['people_count'] ?? 0),
                        'athlete_count' => (int)($stat['athlete_count'] ?? 0),
                        'total_collection' => (float)($stat['total_collection'] ?? 0),
                    ];
                }
            }
        }
    }

    $coach_list_sql = "
        SELECT
            cr.id,
            TRIM($coach_name_expr) AS coach_name,
            LOWER(TRIM($coach_email_expr)) AS coach_email_key,
            $coach_email_expr AS coach_email,
            $coach_phone_expr AS phone_number,
            $coach_institution_expr AS institution_name,
            $coach_institution_type_expr AS institution_type
        FROM coach_registrations cr
        ORDER BY $coach_order_expr DESC, coach_name ASC
    ";
    $coach_list_res = $conn->query($coach_list_sql);
    if ($coach_list_res && $coach_list_res->num_rows > 0) {
        while ($row = $coach_list_res->fetch_assoc()) {
            $email_key = strtolower(trim((string)($row['coach_email_key'] ?? '')));
            $stats = $coach_stats_by_email[$email_key] ?? ['people_count' => 0, 'athlete_count' => 0, 'total_collection' => 0.0];
            $row['people_count'] = (int)$stats['people_count'];
            $row['athlete_count'] = (int)$stats['athlete_count'];
            $row['total_collection'] = (float)$stats['total_collection'];
            $coaches[] = $row;
        }
    }
}

if ($active_tab === 'coach' && $selected_coach_email !== '') {
    $coach_detail_selects = [
        "id",
        ccc_registration_select_expr($registration_cols, 'full_name', 'full_name'),
        ccc_registration_select_expr($registration_cols, 'email', 'email'),
        ccc_registration_select_expr($registration_cols, 'phone', 'phone'),
        ccc_registration_select_expr($registration_cols, 'category', 'category'),
        ccc_registration_select_expr($registration_cols, 'sport_type', 'sport_type'),
        ccc_registration_select_expr($registration_cols, 'college', 'college'),
        ccc_registration_select_expr($registration_cols, 'reg_date', 'reg_date'),
        ccc_registration_select_expr($registration_cols, 'package_selected', 'package_selected'),
        ccc_registration_select_expr($registration_cols, 'amount_paid', 'amount_paid'),
    ];
    $st = $conn->prepare("SELECT " . implode(', ', $coach_detail_selects) . " FROM registrations WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ? ORDER BY reg_date DESC, id DESC");
    if ($st) {
        $st->bind_param('s', $selected_coach_email);
        $st->execute();
        $r = $st->get_result();
        if ($r && $r->num_rows > 0) {
            while ($row = $r->fetch_assoc()) {
                $coach_detail_rows[] = $row;
                $coach_detail_count++;
                $amt = trim((string)($row['amount_paid'] ?? ''));
                if ($amt !== '' && strcasecmp($amt, 'N/A') !== 0) {
                    $coach_detail_collection += (float)$amt;
                }
            }
        }
        $st->close();
    }
    if (!empty($coach_detail_rows)) {
        $coach_detail_name = (string)($coach_detail_rows[0]['full_name'] ?? 'Coach');
    }
    if ($coach_detail_name === '') {
        foreach ($coaches as $c) {
            if (strtolower(trim((string)($c['coach_email'] ?? ''))) === $selected_coach_email) {
                $coach_detail_name = trim((string)($c['coach_name'] ?? ''));
                break;
            }
        }
    }
}

$colleges = [];
$college_detail_rows = [];
$college_detail_count = 0;
$college_detail_collection = 0.0;

// College tab source: registrations.college (intern records).
$college_sql = "
    SELECT
        MIN(r.id) AS id,
        TRIM(COALESCE(r.college,'')) AS college_name,
        MAX(NULLIF(TRIM(COALESCE(r.coord_name,'')), '')) AS coordinator_name,
        MAX(NULLIF(TRIM(COALESCE(r.coord_phone,'')), '')) AS coordinator_phone,
        MAX(NULLIF(TRIM(COALESCE(r.coord_email,'')), '')) AS coordinator_email,
        COUNT(*) AS intern_count,
        COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(r.amount_paid,'')),''),'N/A') AS DECIMAL(12,2))), 0) AS total_collection
    FROM registrations r
    WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
      AND COALESCE(TRIM(r.college),'') <> ''
    GROUP BY LOWER(TRIM(COALESCE(r.college,''))), TRIM(COALESCE(r.college,''))
    ORDER BY college_name ASC
";
$college_res = $conn->query($college_sql);
if ($college_res && $college_res->num_rows > 0) {
    while ($row = $college_res->fetch_assoc()) {
        $colleges[] = $row;
    }
}

if ($active_tab === 'college' && $selected_college_name !== '') {
    if ($selected_college_name !== '') {
        $st = $conn->prepare("SELECT id, full_name, email, phone, batch_code, college, reg_date, COALESCE(amount_paid,'') AS amount_paid FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND LOWER(TRIM(COALESCE(college,''))) = LOWER(TRIM(?)) ORDER BY reg_date DESC, id DESC");
        if ($st) {
            $st->bind_param('s', $selected_college_name);
            $st->execute();
            $r = $st->get_result();
            if ($r && $r->num_rows > 0) {
                while ($row = $r->fetch_assoc()) {
                    $college_detail_rows[] = $row;
                    $college_detail_count++;
                    $amt = trim((string)($row['amount_paid'] ?? ''));
                    if ($amt !== '' && strcasecmp($amt, 'N/A') !== 0) {
                        $college_detail_collection += (float)$amt;
                    }
                }
            }
            $st->close();
        }
    }
}

$companies = [];
$company_detail_rows = [];
$company_detail_count = 0;
$company_detail_collection = 0.0;

$company_filter = $has_internship_colleges_table
    ? "AND NOT EXISTS (
              SELECT 1 FROM internship_colleges ic
              WHERE LOWER(TRIM(COALESCE(ic.college_name,''))) = LOWER(TRIM(COALESCE(r.college,'')))
          )"
    : '';

$company_sql = "
    SELECT
        org.company_name,
        MAX(org.coord_email) AS coordinator_email,
        COUNT(*) AS intern_count,
        COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(org.amount_paid,'')),''),'N/A') AS DECIMAL(12,2))), 0) AS total_collection,
        MAX(org.reg_date) AS last_registered_at
    FROM (
        SELECT
            TRIM(COALESCE(r.college,'')) AS company_name,
            TRIM(COALESCE(r.coord_email,'')) AS coord_email,
            r.amount_paid,
            r.reg_date
        FROM registrations r
        WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
          AND COALESCE(TRIM(r.college),'') <> ''
          {$company_filter}
    ) org
    GROUP BY org.company_name
    ORDER BY org.company_name ASC
";
$company_res = $conn->query($company_sql);
if ($company_res && $company_res->num_rows > 0) {
    while ($row = $company_res->fetch_assoc()) {
        $companies[] = $row;
    }
}

if ($active_tab === 'company' && $selected_company !== '') {
    $st = $conn->prepare("SELECT id, full_name, email, phone, batch_code, college, reg_date, COALESCE(amount_paid,'') AS amount_paid FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND LOWER(TRIM(COALESCE(college,''))) = LOWER(TRIM(?)) ORDER BY reg_date DESC, id DESC");
    if ($st) {
        $st->bind_param('s', $selected_company);
        $st->execute();
        $r = $st->get_result();
        if ($r && $r->num_rows > 0) {
            while ($row = $r->fetch_assoc()) {
                $company_detail_rows[] = $row;
                $company_detail_count++;
                $amt = trim((string)($row['amount_paid'] ?? ''));
                if ($amt !== '' && strcasecmp($amt, 'N/A') !== 0) {
                    $company_detail_collection += (float)$amt;
                }
            }
        }
        $st->close();
    }
}

function ccc_money($amount)
{
    return '₹' . number_format((float)$amount, 2);
}
function ccc_registration_select_expr(array $columns, string $column, string $alias, string $fallback = "''"): string
{
    if (!isset($columns[$column])) {
        return $fallback . " AS `$alias`";
    }

    return "COALESCE(`" . $columns[$column] . "`, " . $fallback . ") AS `$alias`";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Organization - Director | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
        .org-modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(15, 23, 42, 0.62);
            backdrop-filter: blur(8px);
        }
        .org-modal-panel {
            width: min(1120px, calc(100vw - 48px));
            max-height: calc(100vh - 48px);
            min-height: min(720px, calc(100vh - 48px));
            display: flex;
            flex-direction: column;
            overflow: hidden;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 25px 80px rgba(15, 23, 42, 0.35);
        }
        .org-modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
        }
        @media (max-width: 640px) {
            .org-modal-overlay { padding: 12px; }
            .org-modal-panel {
                width: calc(100vw - 24px);
                max-height: calc(100vh - 24px);
                min-height: calc(100vh - 24px);
            }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'coach_colleges'; include __DIR__ . '/includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Organization';
        $it_header_subtitle = 'Track registered coaches and intern onboarding by college or company.';
        $it_header_extra = '<a href="director_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                <div class="p-5 border-b border-slate-100 bg-slate-50/70">
                    <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1">
                        <a href="?tab=coach" class="px-4 py-2 text-sm font-bold rounded-lg <?php echo $active_tab === 'coach' ? 'bg-blue-100 text-blue-700' : 'text-slate-500 hover:text-blue-600'; ?>">Coach</a>
                        <a href="?tab=college" class="px-4 py-2 text-sm font-bold rounded-lg <?php echo $active_tab === 'college' ? 'bg-blue-100 text-blue-700' : 'text-slate-500 hover:text-blue-600'; ?>">College</a>
                        <a href="?tab=company" class="px-4 py-2 text-sm font-bold rounded-lg <?php echo $active_tab === 'company' ? 'bg-blue-100 text-blue-700' : 'text-slate-500 hover:text-blue-600'; ?>">Company</a>
                    </div>
                </div>

                <div class="p-6">
                    <?php if ($active_tab === 'coach'): ?>
                        <h2 class="text-lg font-black text-[#0a192f] mb-4">Registered Coaches</h2>
                        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                    <tr>
                                        <th class="px-4 py-3 text-left">Coach</th>
                                        <th class="px-4 py-3 text-left">Email</th>
                                        <th class="px-4 py-3 text-left">Institution</th>
                                        <th class="px-4 py-3 text-right">Registered Under</th>
                                        <th class="px-4 py-3 text-right">No. of Athletes</th>
                                        <th class="px-4 py-3 text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (!empty($coaches)): ?>
                                        <?php foreach ($coaches as $coach): ?>
                                            <?php $email_key = strtolower(trim((string)($coach['coach_email'] ?? ''))); ?>
                                            <tr class="hover:bg-blue-50/40 transition-colors">
                                                <td class="px-4 py-3 font-semibold text-slate-700">
                                                    <a class="text-blue-700 hover:underline" href="?tab=coach&amp;coach_email=<?php echo rawurlencode($email_key); ?>">
                                                        <?php echo htmlspecialchars(trim((string)($coach['coach_name'] ?? '')) ?: 'Coach'); ?>
                                                    </a>
                                                </td>
                                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($coach['coach_email'] ?? '—')); ?></td>
                                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($coach['institution_name'] ?? '—')); ?><?php echo !empty($coach['institution_type']) ? ' (' . htmlspecialchars((string)$coach['institution_type']) . ')' : ''; ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-slate-700"><?php echo (int)($coach['people_count'] ?? 0); ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-slate-700"><?php echo (int)($coach['athlete_count'] ?? 0); ?></td>
                                                <td class="px-4 py-3 text-center">
                                                    <a href="?tab=coach&amp;coach_email=<?php echo rawurlencode($email_key); ?>" class="inline-flex items-center justify-center px-3 py-1.5 text-xs font-bold text-blue-700 bg-blue-100 hover:bg-blue-200 rounded-lg transition-colors">
                                                        View List
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-400 font-semibold">No coach registrations found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selected_coach_email !== ''): ?>
                            <?php ob_start(); ?>
                            <div data-org-modal class="org-modal-overlay">
                                <div class="org-modal-panel">
                                    <div class="p-5 border-b border-slate-200 flex justify-between items-center bg-slate-50/80">
                                        <div>
                                            <h3 class="text-lg font-black text-[#0a192f]">Athletes under <?php echo htmlspecialchars($coach_detail_name !== '' ? $coach_detail_name : $selected_coach_email); ?></h3>
                                            <div class="text-xs font-bold text-slate-500 mt-1">Email: <?php echo htmlspecialchars($selected_coach_email); ?></div>
                                        </div>
                                        <a href="?tab=coach" class="p-2 text-slate-400 hover:text-slate-700 hover:bg-slate-200 rounded-full transition-colors focus:outline-none">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </a>
                                    </div>
                                    <div class="org-modal-body p-5 bg-slate-50/30">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
                                            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Athletes</p><p class="text-2xl font-black text-slate-800 mt-1"><?php echo $coach_detail_count; ?></p></div>
                                            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Collection</p><p class="text-2xl font-black text-emerald-700 mt-1"><?php echo ccc_money($coach_detail_collection); ?></p></div>
                                        </div>
                                        <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white shadow-sm">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                            <tr>
                                                <th class="px-4 py-3 text-left">Athlete Name</th>
                                                <th class="px-4 py-3 text-left">Package</th>
                                                <th class="px-4 py-3 text-center">Sessions Attempted</th>
                                                <th class="px-4 py-3 text-center">Sessions Left</th>
                                                <th class="px-4 py-3 text-right">Report</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if (!empty($coach_detail_rows)): ?>
                                                <?php foreach ($coach_detail_rows as $row): ?>
                                                    <?php
                                                        $credits = patient_package_get_global_credits($conn, (int)$row['id']);
                                                        $sessions_attempted = $credits['used'];
                                                        $sessions_left = max(0, $credits['total'] - $credits['used']);
                                                        $pkg = trim((string)($row['package_selected'] ?? ''));
                                                        if ($pkg === '') $pkg = 'Not Assigned';
                                                        else $pkg = str_replace('_', ' ', $pkg);
                                                    ?>
                                                    <tr>
                                                        <td class="px-4 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($pkg); ?></td>
                                                        <td class="px-4 py-3 text-center font-bold text-slate-700"><?php echo $sessions_attempted; ?></td>
                                                        <td class="px-4 py-3 text-center font-bold text-slate-700"><?php echo $sessions_left; ?></td>
                                                        <td class="px-4 py-3 text-right">
                                                            <a href="organization_athlete_reports.php?athlete_id=<?php echo (int)$row['id']; ?>" class="text-blue-600 hover:text-blue-800 font-semibold hover:underline">View Report</a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 font-semibold">No registrations mapped to this coach email yet.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                            <?php $org_modal_html = ob_get_clean(); ?>
                        <?php endif; ?>
                    <?php elseif ($active_tab === 'college'): ?>
                        <h2 class="text-lg font-black text-[#0a192f] mb-4">College Directory (Intern Coordinator Source)</h2>
                        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                    <tr>
                                        <th class="px-4 py-3 text-left">College</th>
                                        <th class="px-4 py-3 text-left">Coordinator</th>
                                        <th class="px-4 py-3 text-left">Contact</th>
                                        <th class="px-4 py-3 text-right">Interns</th>
                                        <th class="px-4 py-3 text-right">Collection</th>
                                        <th class="px-4 py-3 text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (!empty($colleges)): ?>
                                        <?php foreach ($colleges as $college): ?>
                                            <tr class="hover:bg-blue-50/40 transition-colors">
                                                <td class="px-4 py-3 font-semibold text-slate-700">
                                                    <a class="text-blue-700 hover:underline" href="?tab=college&amp;college=<?php echo rawurlencode((string)$college['college_name']); ?>">
                                                        <?php echo htmlspecialchars((string)$college['college_name']); ?>
                                                    </a>
                                                </td>
                                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($college['coordinator_name'] ?: '—')); ?></td>
                                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($college['coordinator_email'] ?: '—')); ?><?php echo !empty($college['coordinator_phone']) ? ' · ' . htmlspecialchars((string)$college['coordinator_phone']) : ''; ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-slate-700"><?php echo (int)($college['intern_count'] ?? 0); ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-emerald-700"><?php echo ccc_money((float)($college['total_collection'] ?? 0)); ?></td>
                                                <td class="px-4 py-3 text-center">
                                                    <a href="?tab=college&amp;college=<?php echo rawurlencode((string)$college['college_name']); ?>" class="inline-flex items-center justify-center px-3 py-1.5 text-xs font-bold text-blue-700 bg-blue-100 hover:bg-blue-200 rounded-lg transition-colors">
                                                        View List
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-400 font-semibold">No colleges configured.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selected_college_name !== ''): ?>
                            <?php ob_start(); ?>
                            <div data-org-modal class="org-modal-overlay">
                                <div class="org-modal-panel">
                                    <div class="p-5 border-b border-slate-200 flex justify-between items-center bg-slate-50/80">
                                        <div>
                                            <h3 class="text-lg font-black text-[#0a192f]">Interns & Collection - <?php echo htmlspecialchars($selected_college_name); ?></h3>
                                        </div>
                                        <a href="?tab=college" class="p-2 text-slate-400 hover:text-slate-700 hover:bg-slate-200 rounded-full transition-colors focus:outline-none">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </a>
                                    </div>
                                    <div class="org-modal-body p-5 bg-slate-50/30">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
                                            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Interns</p><p class="text-2xl font-black text-slate-800 mt-1"><?php echo $college_detail_count; ?></p></div>
                                            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Collection</p><p class="text-2xl font-black text-emerald-700 mt-1"><?php echo ccc_money($college_detail_collection); ?></p></div>
                                        </div>
                                        <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white shadow-sm">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                            <tr>
                                                <th class="px-4 py-3 text-left">Intern Name</th>
                                                <th class="px-4 py-3 text-left">Joining Date</th>
                                                <th class="px-4 py-3 text-left">End Date</th>
                                                <th class="px-4 py-3 text-center">Assessments</th>
                                                <th class="px-4 py-3 text-center">Certificate</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if (!empty($college_detail_rows)): ?>
                                                <?php foreach ($college_detail_rows as $row): ?>
                                                    <?php
                                                        $cert_data = internship_cert_load_saved($conn, (int)$row['id']);
                                                        $joining_date = $cert_data && !empty($cert_data['date_from']) ? $cert_data['date_from'] : date('M d, Y', strtotime($row['reg_date']));
                                                        $end_date = $cert_data && !empty($cert_data['date_to']) ? $cert_data['date_to'] : 'N/A';

                                                        $milestones = internship_cert_milestones_from_db($conn, (int)$row['id']);
                                                        $completed_assessments = 0;
                                                        if ($milestones['m_w1']) $completed_assessments++;
                                                        if ($milestones['m_w2']) $completed_assessments++;
                                                        if ($milestones['m_w3']) $completed_assessments++;
                                                        if ($milestones['m_w4']) $completed_assessments++;
                                                        $assessment_score = "$completed_assessments/4 Completed";

                                                        $is_issued = ($cert_data && !empty($cert_data['issued_on']));
                                                    ?>
                                                    <tr>
                                                        <td class="px-4 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($joining_date); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($end_date); ?></td>
                                                        <td class="px-4 py-3 text-center font-bold text-slate-700"><?php echo $assessment_score; ?></td>
                                                        <td class="px-4 py-3 text-center">
                                                            <?php if ($is_issued): ?>
                                                                <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-emerald-100 text-emerald-700">Issued</span>
                                                            <?php else: ?>
                                                                <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-amber-100 text-amber-700">Pending</span>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 font-semibold">No interns found for this college yet.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                            <?php $org_modal_html = ob_get_clean(); ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <h2 class="text-lg font-black text-[#0a192f] mb-4">Company Directory</h2>
                        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                    <tr>
                                        <th class="px-4 py-3 text-left">Company</th>
                                        <th class="px-4 py-3 text-left">Coordinator Email</th>
                                        <th class="px-4 py-3 text-right">Interns</th>
                                        <th class="px-4 py-3 text-right">Collection</th>
                                        <th class="px-4 py-3 text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (!empty($companies)): ?>
                                        <?php foreach ($companies as $company): ?>
                                            <tr class="hover:bg-blue-50/40 transition-colors">
                                                <td class="px-4 py-3 font-semibold text-slate-700">
                                                    <a class="text-blue-700 hover:underline" href="?tab=company&amp;company=<?php echo rawurlencode((string)$company['company_name']); ?>">
                                                        <?php echo htmlspecialchars((string)$company['company_name']); ?>
                                                    </a>
                                                </td>
                                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($company['coordinator_email'] ?: '—')); ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-slate-700"><?php echo (int)($company['intern_count'] ?? 0); ?></td>
                                                <td class="px-4 py-3 text-right font-bold text-emerald-700"><?php echo ccc_money((float)($company['total_collection'] ?? 0)); ?></td>
                                                <td class="px-4 py-3 text-center">
                                                    <a href="?tab=company&amp;company=<?php echo rawurlencode((string)$company['company_name']); ?>" class="inline-flex items-center justify-center px-3 py-1.5 text-xs font-bold text-blue-700 bg-blue-100 hover:bg-blue-200 rounded-lg transition-colors">
                                                        View List
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400 font-semibold">No company-linked intern records found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selected_company !== ''): ?>
                            <?php ob_start(); ?>
                            <div data-org-modal class="org-modal-overlay">
                                <div class="org-modal-panel">
                                    <div class="p-5 border-b border-slate-200 flex justify-between items-center bg-slate-50/80">
                                        <div>
                                            <h3 class="text-lg font-black text-[#0a192f]">Interns & Collection - <?php echo htmlspecialchars($selected_company); ?></h3>
                                        </div>
                                        <a href="?tab=company" class="p-2 text-slate-400 hover:text-slate-700 hover:bg-slate-200 rounded-full transition-colors focus:outline-none">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </a>
                                    </div>
                                    <div class="org-modal-body p-5 bg-slate-50/30">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
                                            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Interns</p><p class="text-2xl font-black text-slate-800 mt-1"><?php echo $company_detail_count; ?></p></div>
                                            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Collection</p><p class="text-2xl font-black text-emerald-700 mt-1"><?php echo ccc_money($company_detail_collection); ?></p></div>
                                        </div>
                                        <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white shadow-sm">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                            <tr>
                                                <th class="px-4 py-3 text-left">Intern Name</th>
                                                <th class="px-4 py-3 text-left">Joining Date</th>
                                                <th class="px-4 py-3 text-left">End Date</th>
                                                <th class="px-4 py-3 text-center">Assessments</th>
                                                <th class="px-4 py-3 text-center">Certificate</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if (!empty($company_detail_rows)): ?>
                                                <?php foreach ($company_detail_rows as $row): ?>
                                                    <?php
                                                        $cert_data = internship_cert_load_saved($conn, (int)$row['id']);
                                                        $joining_date = $cert_data && !empty($cert_data['date_from']) ? $cert_data['date_from'] : date('M d, Y', strtotime($row['reg_date']));
                                                        $end_date = $cert_data && !empty($cert_data['date_to']) ? $cert_data['date_to'] : 'N/A';

                                                        $milestones = internship_cert_milestones_from_db($conn, (int)$row['id']);
                                                        $completed_assessments = 0;
                                                        if ($milestones['m_w1']) $completed_assessments++;
                                                        if ($milestones['m_w2']) $completed_assessments++;
                                                        if ($milestones['m_w3']) $completed_assessments++;
                                                        if ($milestones['m_w4']) $completed_assessments++;
                                                        $assessment_score = "$completed_assessments/4 Completed";

                                                        $is_issued = ($cert_data && !empty($cert_data['issued_on']));
                                                    ?>
                                                    <tr>
                                                        <td class="px-4 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($joining_date); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($end_date); ?></td>
                                                        <td class="px-4 py-3 text-center font-bold text-slate-700"><?php echo $assessment_score; ?></td>
                                                        <td class="px-4 py-3 text-center">
                                                            <?php if ($is_issued): ?>
                                                                <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-emerald-100 text-emerald-700">Issued</span>
                                                            <?php else: ?>
                                                                <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-amber-100 text-amber-700">Pending</span>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 font-semibold">No interns found for this company yet.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                            <?php $org_modal_html = ob_get_clean(); ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    <?php echo $org_modal_html; ?>
</body>
</html>
