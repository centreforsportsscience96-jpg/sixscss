<?php
require_once __DIR__ . '/includes/session_init.php';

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
    $has_registrations_table = false;
    $chk_regs = $conn->query("SHOW TABLES LIKE 'registrations'");
    if ($chk_regs && $chk_regs->num_rows > 0) {
        $has_registrations_table = true;
    }
    if ($has_registrations_table) {
        $reg_cols = [];
        $reg_cols_res = $conn->query("SHOW COLUMNS FROM registrations");
        if ($reg_cols_res) {
            while ($reg_col = $reg_cols_res->fetch_assoc()) {
                $reg_field = strtolower((string)($reg_col['Field'] ?? ''));
                if ($reg_field !== '') {
                    $reg_cols[$reg_field] = true;
                }
            }
        }
        if (isset($reg_cols['coach_email'])) {
            $sum_expr = "0";
            if (isset($reg_cols['amount_paid'])) {
                $sum_expr = "COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(12,2))), 0)";
            }
            $athlete_count_expr = "0";
            if (isset($reg_cols['category'])) {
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
    $st = $conn->prepare("SELECT id, full_name, email, phone, category, sport_type, college, reg_date, COALESCE(amount_paid,'') AS amount_paid FROM registrations WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ? ORDER BY reg_date DESC, id DESC");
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

$conn->close();

function ccc_money($amount)
{
    return '₹' . number_format((float)$amount, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Coach/College/Company - Director | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'coach_colleges'; include __DIR__ . '/includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Coach / College / Company';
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
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400 font-semibold">No coach registrations found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selected_coach_email !== ''): ?>
                            <div class="mt-6 bg-slate-50 border border-slate-200 rounded-2xl p-5">
                                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                                    <h3 class="text-base font-black text-[#0a192f]">People registered under <?php echo htmlspecialchars($coach_detail_name !== '' ? $coach_detail_name : $selected_coach_email); ?></h3>
                                    <div class="text-xs font-bold text-slate-500">Email: <?php echo htmlspecialchars($selected_coach_email); ?></div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total People</p><p class="text-2xl font-black text-slate-800 mt-1"><?php echo $coach_detail_count; ?></p></div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Collection</p><p class="text-2xl font-black text-emerald-700 mt-1"><?php echo ccc_money($coach_detail_collection); ?></p></div>
                                </div>
                                <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                            <tr>
                                                <th class="px-4 py-3 text-left">Name</th>
                                                <th class="px-4 py-3 text-left">Category</th>
                                                <th class="px-4 py-3 text-left">Email</th>
                                                <th class="px-4 py-3 text-left">College/Sport</th>
                                                <th class="px-4 py-3 text-right">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if (!empty($coach_detail_rows)): ?>
                                                <?php foreach ($coach_detail_rows as $row): ?>
                                                    <tr>
                                                        <td class="px-4 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['category'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['email'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['college'] ?: ($row['sport_type'] ?? '—'))); ?></td>
                                                        <td class="px-4 py-3 text-right font-bold text-emerald-700"><?php echo ccc_money((float)($row['amount_paid'] ?? 0)); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 font-semibold">No registrations mapped to this coach email yet.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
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
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400 font-semibold">No colleges configured.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selected_college_name !== ''): ?>
                            <div class="mt-6 bg-slate-50 border border-slate-200 rounded-2xl p-5">
                                <h3 class="text-base font-black text-[#0a192f] mb-4"><?php echo htmlspecialchars($selected_college_name); ?> - Interns & Collection</h3>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Interns</p><p class="text-2xl font-black text-slate-800 mt-1"><?php echo $college_detail_count; ?></p></div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Collection</p><p class="text-2xl font-black text-emerald-700 mt-1"><?php echo ccc_money($college_detail_collection); ?></p></div>
                                </div>
                                <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                            <tr>
                                                <th class="px-4 py-3 text-left">Intern</th>
                                                <th class="px-4 py-3 text-left">Email</th>
                                                <th class="px-4 py-3 text-left">Phone</th>
                                                <th class="px-4 py-3 text-left">Batch</th>
                                                <th class="px-4 py-3 text-right">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if (!empty($college_detail_rows)): ?>
                                                <?php foreach ($college_detail_rows as $row): ?>
                                                    <tr>
                                                        <td class="px-4 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['email'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['phone'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['batch_code'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-right font-bold text-emerald-700"><?php echo ccc_money((float)($row['amount_paid'] ?? 0)); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 font-semibold">No interns found for this college yet.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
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
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="px-4 py-10 text-center text-slate-400 font-semibold">No company-linked intern records found.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selected_company !== ''): ?>
                            <div class="mt-6 bg-slate-50 border border-slate-200 rounded-2xl p-5">
                                <h3 class="text-base font-black text-[#0a192f] mb-4"><?php echo htmlspecialchars($selected_company); ?> - Interns & Collection</h3>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Interns</p><p class="text-2xl font-black text-slate-800 mt-1"><?php echo $company_detail_count; ?></p></div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Collection</p><p class="text-2xl font-black text-emerald-700 mt-1"><?php echo ccc_money($company_detail_collection); ?></p></div>
                                </div>
                                <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider font-bold">
                                            <tr>
                                                <th class="px-4 py-3 text-left">Intern</th>
                                                <th class="px-4 py-3 text-left">Email</th>
                                                <th class="px-4 py-3 text-left">Phone</th>
                                                <th class="px-4 py-3 text-left">Batch</th>
                                                <th class="px-4 py-3 text-right">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php if (!empty($company_detail_rows)): ?>
                                                <?php foreach ($company_detail_rows as $row): ?>
                                                    <tr>
                                                        <td class="px-4 py-3 font-semibold text-slate-700"><?php echo htmlspecialchars((string)($row['full_name'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['email'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['phone'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars((string)($row['batch_code'] ?? '—')); ?></td>
                                                        <td class="px-4 py-3 text-right font-bold text-emerald-700"><?php echo ccc_money((float)($row['amount_paid'] ?? 0)); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 font-semibold">No interns found for this company yet.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
