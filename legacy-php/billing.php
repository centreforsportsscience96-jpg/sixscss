<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';

// Prevent browser caching so DB changes are always reflected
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
if ($conn->connect_error) { die("Database Connection Failed."); }
ensure_billing_schema($conn);

// Auto-repair Biomechanics completed appointments dynamically
$bm_tbl = $conn->query("SHOW TABLES LIKE 'biomech_cases'");
if ($bm_tbl && $bm_tbl->num_rows > 0) {
    $biomech_dept_id = 0;
    $dept_res = $conn->query("SELECT id FROM departments WHERE LOWER(name) LIKE '%biomech%' LIMIT 1");
    if ($dept_res && $dept_row = $dept_res->fetch_assoc()) {
        $biomech_dept_id = (int)$dept_row['id'];
    }
    if ($biomech_dept_id > 0) {
        $to_repair = $conn->query("SELECT athlete_id, specialist_id FROM biomech_cases WHERE status = 'Completed'");
        if ($to_repair) {
            while ($rep_row = $to_repair->fetch_assoc()) {
                $ath_id = (int)$rep_row['athlete_id'];
                $spec_id = (int)$rep_row['specialist_id'];
                $appt_check = $conn->query("SELECT id FROM appointments WHERE registration_id = $ath_id AND staff_id = $spec_id AND department_id = $biomech_dept_id AND LOWER(status) != 'completed' ORDER BY id DESC LIMIT 1");
                if ($appt_check && $appt_row = $appt_check->fetch_assoc()) {
                    $appt_id = (int)$appt_row['id'];
                    $conn->query("UPDATE appointments SET status = 'Completed', updated_at = NOW() WHERE id = $appt_id");
                }
            }
        }
    }
}

$view_month = isset($_GET['m']) ? (int)$_GET['m'] : (int)date('m');
$view_year = isset($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');

// Ensure expenditures tables exist
$conn->query("
    CREATE TABLE IF NOT EXISTS expenditures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bill_name VARCHAR(255) NOT NULL,
        total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        billing_month INT NOT NULL,
        billing_year INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");
$conn->query("
    CREATE TABLE IF NOT EXISTS expenditure_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        expenditure_id INT NOT NULL,
        product_name VARCHAR(255) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        FOREIGN KEY (expenditure_id) REFERENCES expenditures(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

// Query total expenditures for the selected month and year
$total_expenditure = 0.0;
$r_exp = $conn->query("SELECT SUM(total_amount) AS total FROM expenditures WHERE MONTH(created_at) = $view_month AND YEAR(created_at) = $view_year");
if ($r_exp && $row_exp = $r_exp->fetch_assoc()) {
    $total_expenditure = (float)($row_exp['total'] ?? 0.0);
}

// Query all expenditures for the list
$expenditures_list = [];
$q_exp = $conn->query("SELECT id, bill_name, total_amount, created_at FROM expenditures WHERE MONTH(created_at) = $view_month AND YEAR(created_at) = $view_year ORDER BY created_at DESC, id DESC");
if ($q_exp) {
    while ($row = $q_exp->fetch_assoc()) {
        $exp_id = (int)$row['id'];
        $items = [];
        $q_items = $conn->query("SELECT product_name, amount FROM expenditure_items WHERE expenditure_id = $exp_id");
        if ($q_items) {
            while ($item_row = $q_items->fetch_assoc()) {
                $items[] = $item_row;
            }
        }
        $row['items'] = $items;
        $expenditures_list[] = $row;
    }
}

$intern_revenue = 0;
$athlete_revenue = 0;
$visitor_revenue = 0;

$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category = 'intern' AND (project_id IS NULL OR project_id = 0) AND MONTH(reg_date) = $view_month AND YEAR(reg_date) = $view_year");
if ($r && $row = $r->fetch_assoc()) $intern_revenue = (float)($row['total'] ?? 0);

$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category IN ('athlete', 'special_athlete') AND (project_id IS NULL OR project_id = 0) AND MONTH(reg_date) = $view_month AND YEAR(reg_date) = $view_year");
if ($r && $row = $r->fetch_assoc()) $athlete_revenue = (float)($row['total'] ?? 0);

$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category = 'visitor' AND (project_id IS NULL OR project_id = 0) AND MONTH(reg_date) = $view_month AND YEAR(reg_date) = $view_year");
if ($r && $row = $r->fetch_assoc()) $visitor_revenue = (float)($row['total'] ?? 0);

// Completed bills: has amount_paid set
$completed_bills_all = [];
$q_completed = $conn->query("SELECT r.id, r.full_name, r.category, p.amount_paid, p.payment_mode, p.payment_date AS reg_date, r.phone,
                                    COALESCE(r.address, '') AS address, COALESCE(r.city, '') AS city, COALESCE(r.state, '') AS state, COALESCE(r.postal_code, '') AS postal_code,
                                    COALESCE(p.invoice_id, '') AS generated_invoice_id,
                                    COALESCE(p.is_invoice_generated, 0) AS is_invoice_generated,
                                    COALESCE(p.is_mail_sent, 0) AS is_mail_sent,
                                    COALESCE(NULLIF(TRIM(p.description), ''), NULLIF(TRIM(r.billing_description), ''), NULLIF(TRIM(r.package_selected), ''), NULLIF(TRIM(r.visit_purpose), ''), '') AS payment_description,
                                    p.id AS payment_id
                             FROM payment_history p
                             INNER JOIN registrations r ON r.id = p.registration_id
                             WHERE (r.project_id IS NULL OR r.project_id = 0)
                             ORDER BY p.payment_date DESC, p.id DESC");
if ($q_completed) {
    while ($row = $q_completed->fetch_assoc()) {
        $p_desc = trim((string)($row['payment_description'] ?? ''));
        if ($p_desc === 'Physiotherapy / Strength & Conditioning Sessions') {
            $row['payment_description'] = '';
        }
        $completed_bills_all[] = $row;
    }
}

$completed_bills = [];
$athlete_history = [];
foreach ($completed_bills_all as $b) {
    $key = strtolower(trim($b['full_name'] ?? '')) . '|' . trim($b['phone'] ?? '');
    if (!isset($athlete_history[$key])) {
        $athlete_history[$key] = [];
        // The first one we encounter (per key) is the latest one due to ODER BY reg_date DESC
        $b['payment_count'] = 0;
        $completed_bills[] = &$athlete_history[$key . '_latest']; 
        $athlete_history[$key . '_latest'] = $b;
    }
    $athlete_history[$key . '_latest']['payment_count']++;
    $athlete_history[$key][] = $b;
}
unset($athlete_history); // cleanup ref
// Re-assign because I used references in a slightly complex way, let's simplify.
$completed_bills = [];
$athlete_history = [];
foreach ($completed_bills_all as $b) {
    $has_phone = trim((string)($b['phone'] ?? '')) !== '';
    $key = strtolower(trim($b['full_name'] ?? '')) . '|' . ($has_phone ? trim($b['phone']) : 'id_' . $b['id'] . '_' . ($b['payment_id'] ?? 0));
    if (!isset($athlete_history[$key])) {
        $athlete_history[$key] = [];
        $b['payment_count'] = 0;
        $completed_bills[$key] = $b;
    }
    $completed_bills[$key]['payment_count']++;
    $athlete_history[$key][] = $b;
}
$completed_bills = array_values($completed_bills);

// Complete a Bill: list of all registered people (each person once)
$pending_bills = [];
$has_session_allocations = false;
$has_billing_category_col = false;

$sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($sa_tbl && $sa_tbl->num_rows > 0) $has_session_allocations = true;

$bc_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_category'");
if ($bc_col && $bc_col->num_rows > 0) $has_billing_category_col = true;

$comp_pending_sql = "
    SELECT
        r.id,
        r.full_name,
        r.category,
        " . ($has_billing_category_col ? "COALESCE(r.billing_category, '') AS billing_category," : "'' AS billing_category,") . "
        r.phone,
        r.reg_date,
        GREATEST(
            r.reg_date,
            COALESCE((SELECT MAX(TIMESTAMP(sa.scheduled_date, COALESCE(sa.scheduled_time, '00:00:00'))) FROM session_allocations sa WHERE sa.registration_id = r.id AND LOWER(TRIM(COALESCE(sa.status, ''))) IN ('completed', 'complete', 'done')), '0000-00-00 00:00:00'),
            COALESCE((SELECT MAX(start_time) FROM appointments a WHERE a.registration_id = r.id AND LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'), '0000-00-00 00:00:00')
        ) AS latest_activity_ts
    FROM registrations r
    WHERE (r.project_id IS NULL OR r.project_id = 0)
      AND LOWER(TRIM(COALESCE(r.category, ''))) != 'coach'
      AND COALESCE(r.is_direct_bill, 0) = 0
      AND NOT (
        LOWER(TRIM(COALESCE(r.category, ''))) = 'intern'
        AND EXISTS (SELECT 1 FROM payment_history ph WHERE ph.registration_id = r.id)
      )
    ORDER BY latest_activity_ts DESC, r.reg_date DESC
";

$q_pending = $conn->query($comp_pending_sql);
if ($q_pending) {
    while ($row = $q_pending->fetch_assoc()) {
        $pending_bills[] = $row;
    }
}

// Sort the final pending_bills by latest_activity_ts DESC, reg_date DESC
usort($pending_bills, function($a, $b) {
    $ta = $a['latest_activity_ts'] ?? '0000-00-00 00:00:00';
    $tb = $b['latest_activity_ts'] ?? '0000-00-00 00:00:00';
    if ($ta === $tb) {
        $da = $a['reg_date'] ?? '0000-00-00 00:00:00';
        $db = $b['reg_date'] ?? '0000-00-00 00:00:00';
        return strcmp($db, $da);
    }
    return strcmp($tb, $ta);
});

$pending_unbilled_sessions = []; // Kept as empty to avoid undefined variable errors elsewhere if any.

// Front Desk deep link: billing.php?pay=REG_ID — server confirms pending so modal can open without relying on DOM queries
$auto_open_pay_id = 0;
$auto_open_pay_name = '';
if (isset($_GET['pay']) && preg_match('/^\d+$/', trim((string) $_GET['pay']))) {
    $want_pay = (int) $_GET['pay'];
    foreach ($pending_bills as $b) {
        if ((int) ($b['id'] ?? 0) === $want_pay) {
            $auto_open_pay_id = $want_pay;
            $auto_open_pay_name = (string) ($b['full_name'] ?? '');
            break;
        }
    }
    if ($auto_open_pay_id === 0) {
        $st = $conn->prepare("SELECT id, full_name FROM registrations WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $want_pay);
            $st->execute();
            $res = $st->get_result();
            if ($res && ($r = $res->fetch_assoc())) {
                $auto_open_pay_id = (int)$r['id'];
                $auto_open_pay_name = (string)$r['full_name'];
            }
            $st->close();
        }
    }
}

$admin_user_id = (int)($_SESSION['user_id'] ?? 0);
$admin_has_internship_coordinator = false;
if ($admin_user_id > 0) {
    $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($ap && $ap->num_rows > 0) $admin_has_internship_coordinator = true;
}

// Fetch active invoice template configs from DB for the invoice preview
$active_tpl_cfg = null;
$intern_tpl_cfg = null;
$tpl_q = $conn->query("SELECT template_name, template_config FROM invoice_templates ORDER BY is_active DESC, updated_at DESC, id DESC");
while ($tpl_q && ($tpl_row = $tpl_q->fetch_assoc())) {
    $tname = strtolower(trim($tpl_row['template_name'] ?? ''));
    $cfg_raw = $tpl_row['template_config'] ?? '';
    $cfg_dec = $cfg_raw !== '' ? json_decode($cfg_raw, true) : null;
    if (!is_array($cfg_dec)) continue;
    if (stripos($tname, 'intern') !== false) {
        if ($intern_tpl_cfg === null) $intern_tpl_cfg = $cfg_dec;
    } else {
        if ($active_tpl_cfg === null) $active_tpl_cfg = $cfg_dec;
    }
}
// Ensure logo_path and other essential keys exist in configs
$ensure_keys = function(&$cfg, $defaults) {
    if (!is_array($cfg)) return;
    foreach ($defaults as $k => $v) {
        if (!isset($cfg[$k])) $cfg[$k] = $v;
    }
};
if ($active_tpl_cfg !== null) $ensure_keys($active_tpl_cfg, [
    'logo_path' => '',
    'company_name' => 'CENTRE FOR SPORTS SCIENCE',
    'company_subtitle' => 'Sports Business Solutions Pvt. Ltd.',
    'company_address' => 'Sri Kanteerava Outdoor Stadium, Bangalore',
    'company_phone' => '+91 97311 28396',
    'company_gstin' => '29AAAAA0000A1Z5',
]);
if ($intern_tpl_cfg !== null) $ensure_keys($intern_tpl_cfg, [
    'logo_path' => '',
    'company_name' => 'CENTRE FOR SPORTS SCIENCE',
    'company_subtitle' => 'Sports Business Solutions Pvt. Ltd.',
    'company_address' => 'Sri Kanteerava Outdoor Stadium, Bangalore',
    'company_phone' => '+91 97311 28396',
    'company_gstin' => '29AAAAA0000A1Z5',
]);
// Fallback defaults if no template found
if ($active_tpl_cfg === null) {
    $active_tpl_cfg = [
        'company_name' => 'CENTRE FOR SPORTS SCIENCE',
        'company_subtitle' => 'Sports Business Solutions Pvt. Ltd.',
        'company_address' => 'Sri Kanteerava Outdoor Stadium, Bangalore',
        'company_phone' => '+91 97311 28396',
        'company_gstin' => '29AAAAA0000A1Z5',
        'default_city' => 'Bangalore',
        'default_description' => 'Sports Science Session',
        'default_hsn' => '9993',
        'default_payment_mode' => 'Online payment',
        'default_cgst_rate' => '5',
        'default_sgst_rate' => '5',
        'logo_path' => '',
        'bank_accounts' => [['holder'=>'Six Sports & Business Solutions INC','bank'=>'Canara Bank','account_no'=>'0284201007444','branch_ifsc'=>'CNRB0000444']],
    ];
}
if ($intern_tpl_cfg === null) {
    $intern_tpl_cfg = [
        'company_name' => 'CENTRE FOR SPORTS SCIENCE',
        'company_subtitle' => 'Sports Business Solutions Pvt. Ltd.',
        'company_address' => 'Sri Kanteerava Outdoor Stadium, Bangalore',
        'company_phone' => '+91 97311 28396',
        'company_gstin' => '29AAAAA0000A1Z5',
        'default_city' => 'Bangalore',
        'default_description' => 'Internship Program',
        'default_hsn' => '9992',
        'default_payment_mode' => 'Online payment',
        'default_cgst_rate' => '9',
        'default_sgst_rate' => '9',
        'bank_accounts' => [['holder'=>'Six Sports & Business Solutions INC','bank'=>'Canara Bank','account_no'=>'0284201007444','branch_ifsc'=>'CNRB0000444']],
    ];
}
// Build bank details text from bank_accounts array
function bank_accounts_to_text(array $cfg) {
    $lines = [];
    if (!empty($cfg['bank_accounts']) && is_array($cfg['bank_accounts'])) {
        foreach ($cfg['bank_accounts'] as $acc) {
            $lines[] = "A/c Holder's Name: " . ($acc['holder'] ?? '');
            $lines[] = "Bank Name: " . ($acc['bank'] ?? '');
            $lines[] = "A/c No.: " . ($acc['account_no'] ?? '');
            $lines[] = "Branch & IFS Code: " . ($acc['branch_ifsc'] ?? '');
        }
    }
    return implode("\n", $lines);
}
$active_tpl_cfg['bank_details_text'] = bank_accounts_to_text($active_tpl_cfg);
$intern_tpl_cfg['bank_details_text'] = bank_accounts_to_text($intern_tpl_cfg);

// $conn->close(); moved to the end of the file to prevent premature closure during loops.

/**
 * Format numeric value as currency.
 * @param float|int $n
 * @return string
 */
function fmtMoney($n) {
    return '₹' . number_format($n, 2);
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
    <title>Billing - Front Desk | I Lit My Sport</title>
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

    <?php
    $nav_active = 'billing';
    if ($active_role === 'Super Admin') {
        include __DIR__ . '/includes/super_admin_sidebar.php';
    } elseif ($active_role === 'Director') {
        include __DIR__ . '/includes/director_sidebar.php';
    } elseif ($active_role === 'IT Support') {
        $it_nav_active = 'it_billing';
        include __DIR__ . '/includes/it_sidebar.php';
    } else {
        include __DIR__ . '/includes/admin_sidebar.php';
    }
    ?>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative p-6 flex justify-between items-center" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Billing</h1>
                <p class="text-slate-500 text-sm mt-1">Revenue from Interns, Athletes, and Visitors (amount paid).</p>
            </div>

            <!-- Month Navigator -->
            <div class="hidden md:flex items-center gap-4 bg-white/90 backdrop-blur-xl border border-slate-200 rounded-2xl px-5 py-2.5 shadow-sm">
                <button onclick="changeRevenueMonth(-1)" class="p-1.5 hover:bg-slate-100 rounded-xl transition text-slate-600 hover:text-[#005af5]">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                </button>
                <div class="text-center min-w-[140px]">
                    <span class="block text-[10px] text-slate-400 uppercase font-bold tracking-widest mb-0.5">Report Period</span>
                    <span class="text-base font-bold text-[#0a192f]"><?php echo date('F Y', mktime(0, 0, 0, $view_month, 1, $view_year)); ?></span>
                </div>
                <button onclick="changeRevenueMonth(1)" class="p-1.5 hover:bg-slate-100 rounded-xl transition text-slate-600 hover:text-[#005af5]">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                </button>
            </div>
            <div class="flex items-center gap-3">
                <button type="button" class="openCreateBillModalBtn bg-[#005af5] hover:bg-blue-600 text-white font-semibold px-4 py-2 rounded-xl text-sm shadow-sm transition flex items-center gap-1.5 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Create a Bill
                </button>
                <a href="admin_dashboard.php" class="bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 flex flex-col">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-slate-500 text-sm font-medium uppercase tracking-wider">Revenue from Interns</p>
                        <p class="text-3xl font-bold text-yellow-400 mt-1"><?php echo fmtMoney($intern_revenue); ?></p>
                        <p class="text-slate-500 text-xs mt-1">Amount paid by Interns</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-slate-500 text-sm font-medium uppercase tracking-wider">Revenue from Athletes</p>
                        <p class="text-3xl font-bold text-blue-400 mt-1"><?php echo fmtMoney($athlete_revenue); ?></p>
                        <p class="text-slate-500 text-xs mt-1">Amount paid by Athletes</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">🏃</div>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-slate-500 text-sm font-medium uppercase tracking-wider">Revenue from Visitors</p>
                        <p class="text-3xl font-bold text-green-400 mt-1"><?php echo fmtMoney($visitor_revenue); ?></p>
                        <p class="text-slate-500 text-xs mt-1">Amount paid by Visitors</p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-400 text-2xl">👁️</div>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-8">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-3">Total Revenue</h2>
                    <p class="text-2xl font-bold text-[#0a192f]"><?php echo fmtMoney($intern_revenue + $athlete_revenue + $visitor_revenue); ?></p>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-3">Expenditures/Purchases</h2>
                    <p class="text-2xl font-bold text-red-500"><?php echo fmtMoney($total_expenditure); ?></p>
                </div>
            </div>

            <!-- Completed Bills -->
            <div class="order-2 mt-8 bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/50 pb-2 mb-3">
                    <h2 class="text-lg font-bold text-[#0a192f]">Completed Bills</h2>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-sm text-slate-500">
                            <span>Search:</span>
                            <input type="text" id="searchCompleted" placeholder="Name, category, amount..." class="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-2 text-sm w-48 focus:border-[#005af5] outline-none placeholder-slate-400">
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-500">
                            <span>Filter:</span>
                            <select id="filterCompleted" class="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-2 text-sm focus:border-[#005af5] outline-none">
                                <option value="">All</option>
                                <option value="intern">Interns</option>
                                <option value="athlete">Athletes</option>
                                <option value="visitor">Visitors</option>
                                <option value="special_athlete">Special Athletes</option>
                            </select>
                        </label>
                    </div>
                </div>
                <div class="overflow-x-auto overflow-y-auto max-h-[320px] border border-white/50 rounded-lg">
                    <table class="w-full text-left">
                        <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10">
                            <tr class="text-slate-500 text-sm border-b border-white/50">
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Category</th>
                                <th class="pb-3 pr-4">Amount paid</th>
                                <th class="pb-3 pr-4">Payment mode</th>
                                <th class="pb-3 pr-4">Date</th>
                                <th class="pb-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (count($completed_bills) === 0) {
                                echo "<tr id=\"completedEmpty\" data-bill-category=\"\"><td colspan='6' class='py-6 text-center text-slate-500'>No completed bills yet.</td></tr>";
                            } else {
                                echo "<tr id=\"completedNoMatch\" class=\"hidden\" data-bill-category=\"\"><td colspan='6' class='py-6 text-center text-slate-500'>No completed bills for this filter.</td></tr>";
                                foreach ($completed_bills as $b) {
                                    $cat = strtolower(trim($b['category'] ?? ''));
                                    $filter_cat = ($cat === 'special_athlete') ? 'athlete' : $cat;
                                    $cat_display = ucwords(str_replace('_', ' ', $b['category'] ?? ''));
                                    $amt = isset($b['amount_paid']) && trim((string)$b['amount_paid']) !== '' ? fmtMoney((float)str_replace(',', '', $b['amount_paid'])) : '—';
                                    $amount_raw = isset($b['amount_paid']) ? (string)$b['amount_paid'] : '';
                                    $mode = trim($b['payment_mode'] ?? '') ?: '—';
                                    $date = !empty($b['reg_date']) ? date('M j, Y', strtotime($b['reg_date'])) : '—';
                                    $rid = (int)($b['id'] ?? 0);
                                    echo "<tr class='bill-row completed-row border-b border-white/50 hover:bg-slate-50' data-bill-category=\"" . htmlspecialchars($filter_cat) . "\">";
                                    $history_key = htmlspecialchars(strtolower(trim($b['full_name'] ?? '')) . '|' . trim($b['phone'] ?? ''));
                                    $p_count = (int)($b['payment_count'] ?? 1);
                                    $session_badge = ($p_count > 1) ? " <span class='text-[10px] align-middle bg-blue-50 text-blue-600 px-1.5 py-0.5 rounded-full border border-blue-100 ml-1 font-bold'>$p_count sessions</span>" : "";
                                    echo "<td class='py-3 pr-4 font-medium text-[#0a192f]'>";
                                    echo "<span class='view-history-btn cursor-pointer hover:underline text-blue-700 decoration-blue-400' data-history-key=\"$history_key\" title='View payment history'>" . htmlspecialchars($b['full_name'] ?? '') . $session_badge . "</span>";
                                    echo "</td>";
                                    echo "<td class='py-3 pr-4 text-[#0a192f]'>" . htmlspecialchars($cat_display) . "</td>";
                                    echo "<td class='py-3 pr-4 text-green-400 font-medium'>" . $amt . "</td>";
                                    echo "<td class='py-3 pr-4 text-slate-500'>" . htmlspecialchars($mode) . "</td>";
                                    echo "<td class='py-3 pr-4 text-slate-500'>" . $date . "</td>";
                                    $is_generated = (int)($b['is_invoice_generated'] ?? 0) === 1;
                                    $is_mail_sent = (int)($b['is_mail_sent'] ?? 0) === 1;
                                    $invoice_id = (string)($b['generated_invoice_id'] ?? '');
                                    $pid = (int)($b['payment_id'] ?? 0);
                                    if (!$is_generated) {
                                        echo "<td class='py-3'><button type='button' class='billing-invoice-btn px-3 py-1.5 bg-amber-600 hover:bg-amber-500 text-white text-sm rounded-lg border border-amber-600 transition' data-reg-id='" . $rid . "' data-payment-id='" . $pid . "' data-name=\"" . htmlspecialchars($b['full_name'] ?? '', ENT_QUOTES) . "\" data-amount=\"" . htmlspecialchars($amount_raw, ENT_QUOTES) . "\" data-payment-mode=\"" . htmlspecialchars($mode, ENT_QUOTES) . "\" data-category=\"" . htmlspecialchars($cat, ENT_QUOTES) . "\" data-address=\"" . htmlspecialchars($b['address'] ?? '', ENT_QUOTES) . "\" data-city=\"" . htmlspecialchars($b['city'] ?? '', ENT_QUOTES) . "\" data-state=\"" . htmlspecialchars($b['state'] ?? '', ENT_QUOTES) . "\" data-postal=\"" . htmlspecialchars($b['postal_code'] ?? '', ENT_QUOTES) . "\" data-payment-date=\"" . htmlspecialchars($b['reg_date'] ?? '', ENT_QUOTES) . "\" data-description=\"" . htmlspecialchars($b['payment_description'] ?? '', ENT_QUOTES) . "\">Invoice</button></td>";
                                    } elseif ($is_mail_sent) {
                                        echo "<td class='py-3'><div class='flex flex-wrap items-center gap-2'><span class='inline-flex items-center px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-sm font-medium'>Mail Sent</span><a href='invoice_print.php?invoice_id=" . urlencode($invoice_id) . "' target='_blank' class='px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm rounded-lg border border-slate-300 transition font-medium'>View</a></div></td>";
                                    } else {
                                        echo "<td class='py-3'><div class='flex flex-wrap items-center gap-2'><span class='inline-flex items-center px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 border border-slate-200 text-sm font-medium'>Invoice Generated</span><button type='button' class='billing-send-mail-btn px-3 py-1.5 bg-blue-600 hover:bg-blue-500 text-white text-sm rounded-lg border border-blue-600 transition' data-reg-id='" . $rid . "' data-invoice-id=\"" . htmlspecialchars($invoice_id, ENT_QUOTES) . "\">Send Mail</button><a href='invoice_print.php?invoice_id=" . urlencode($invoice_id) . "' target='_blank' class='px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm rounded-lg border border-slate-300 transition font-medium'>View</a></div></td>";
                                    }
                                    echo "</tr>";
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pending Bills -->
            <div id="pending-bills-section" class="order-1 mt-8 bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl" data-auto-pay-reg-id="<?php echo $auto_open_pay_id ? (int) $auto_open_pay_id : ''; ?>" data-auto-pay-name="<?php echo htmlspecialchars($auto_open_pay_name, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/50 pb-2 mb-3">
                    <div class="flex items-center gap-3">
                        <h2 class="text-lg font-bold text-[#0a192f]">Complete a Bill</h2>
                        <button type="button" class="openCreateBillModalBtn bg-[#005af5] hover:bg-blue-600 text-white font-semibold px-3.5 py-1.5 rounded-xl text-xs shadow-sm transition flex items-center gap-1.5 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Create a Bill
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-sm text-slate-500">
                            <span>Search:</span>
                            <input type="text" id="searchPending" placeholder="Name, category, phone..." class="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-2 text-sm w-48 focus:border-[#005af5] outline-none placeholder-slate-400">
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-500">
                            <span>Filter:</span>
                            <select id="filterPending" class="bg-slate-50 border border-slate-300 text-[#0a192f] rounded-lg px-3 py-2 text-sm focus:border-[#005af5] outline-none">
                                <option value="">All</option>
                                <option value="intern">Interns</option>
                                <option value="athlete">Athletes</option>
                                <option value="visitor">Visitors</option>
                                <option value="special_athlete">Special Athletes</option>
                            </select>
                        </label>
                    </div>
                </div>
                <div class="overflow-x-auto overflow-y-auto max-h-[320px] border border-white/50 rounded-lg">
                    <table class="w-full text-left">
                        <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10">
                            <tr class="text-slate-500 text-sm border-b border-white/50">
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Category</th>
                                <th class="pb-3 pr-4">Phone</th>
                                <th class="pb-3 pr-4">Registration date</th>
                                <th class="pb-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (count($pending_bills) === 0) {
                                echo "<tr id=\"pendingEmpty\" data-bill-category=\"\"><td colspan='5' class='py-6 text-center text-slate-500'>No registered people.</td></tr>";
                            } else {
                                echo "<tr id=\"pendingNoMatch\" class=\"hidden\" data-bill-category=\"\"><td colspan='5' class='py-6 text-center text-slate-500'>No match for this filter.</td></tr>";
                                foreach ($pending_bills as $b) {
                                    $cat = strtolower(trim($b['category'] ?? ''));
                                    $filter_cat = ($cat === 'special_athlete') ? 'athlete' : $cat;
                                    $cat_display = ucwords(str_replace('_', ' ', $b['category'] ?? ''));
                                    $date = !empty($b['reg_date']) ? date('M j, Y', strtotime($b['reg_date'])) : '—';
                                    $rid = (int)($b['id'] ?? 0);
                                    $pname = htmlspecialchars($b['full_name'] ?? '');
                                    $pphone = htmlspecialchars($b['phone'] ?? '');
                                    $is_vip = (strtoupper(trim((string)($b['billing_category'] ?? ''))) === 'VIP') || is_vip_from_counselling($conn, $rid);
                                    $vip_badge = $is_vip ? " <span class='inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300' title='VIP'>👑 VIP</span>" : '';
                                    echo "<tr class='bill-row pending-row border-b border-white/50 hover:bg-slate-50' data-bill-category=\"" . htmlspecialchars($filter_cat) . "\" data-reg-id=\"" . $rid . "\" data-name=\"" . $pname . "\" data-phone=\"" . $pphone . "\">";
                                    echo "<td class='py-3 pr-4 font-medium text-[#0a192f]'><button type='button' class='billing-name-btn text-blue-600 hover:underline font-semibold focus:outline-none' data-reg-id='" . $rid . "' data-name=\"" . htmlspecialchars($b['full_name'] ?? '', ENT_QUOTES) . "\" data-category=\"" . htmlspecialchars($cat, ENT_QUOTES) . "\">" . $pname . "</button>" . $vip_badge . "</td>";
                                    echo "<td class='py-3 pr-4 text-[#0a192f]'>" . htmlspecialchars($cat_display) . "</td>";
                                    echo "<td class='py-3 pr-4 text-slate-500'>" . $pphone . "</td>";
                                    echo "<td class='py-3 pr-4 text-slate-500'>" . $date . "</td>";
                                    echo "<td class='py-3'><div class='flex flex-wrap gap-2'><button type='button' class='billing-pay-btn px-3 py-1.5 bg-green-600 hover:bg-green-500 text-white text-sm rounded-lg border border-green-600 transition' data-reg-id='" . $rid . "' data-name=\"" . htmlspecialchars($b['full_name'] ?? '', ENT_QUOTES) . "\" data-category=\"" . htmlspecialchars($cat, ENT_QUOTES) . "\">Pay</button></div></td>";
                                    echo "</tr>";
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Other Bills / Expenditures / Purchases Section -->
            <div id="expenditure-bills-section" class="order-3 mt-8 bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/50 pb-2 mb-3">
                    <h2 class="text-lg font-bold text-[#0a192f]">Other Bills / Expenditures / Purchases</h2>
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="export_expenditures.php?m=<?php echo $view_month; ?>&y=<?php echo $view_year; ?>" class="bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition inline-flex items-center gap-1.5">
                            📥 Export Data
                        </a>
                        <button type="button" id="openAddExpenditureBtn" class="bg-[#005af5] hover:bg-blue-600 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition">
                            + Add New Bill
                        </button>
                    </div>
                </div>
                
                <div class="overflow-x-auto overflow-y-auto max-h-[320px] border border-white/50 rounded-lg">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="text-slate-500 text-sm border-b border-white/50">
                                <th class="pb-3 pr-4 pl-4">Bill Name / Description</th>
                                <th class="pb-3 pr-4">Items Breakdown</th>
                                <th class="pb-3 pr-4">Total Amount</th>
                                <th class="pb-3">Date Added</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($expenditures_list)): ?>
                                <tr>
                                    <td colspan="4" class="py-6 text-center text-slate-500 text-sm font-semibold">
                                        No expenditures recorded for this month.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($expenditures_list as $exp): ?>
                                    <tr class="border-b border-white/50 hover:bg-slate-50">
                                        <td class="py-3 pr-4 pl-4 font-semibold text-[#0a192f]">
                                            <?php echo htmlspecialchars($exp['bill_name']); ?>
                                        </td>
                                        <td class="py-3 pr-4 text-xs text-slate-600">
                                            <div class="space-y-1">
                                                <?php foreach ($exp['items'] as $item): ?>
                                                    <div>
                                                        <span class="font-medium text-slate-800"><?php echo htmlspecialchars($item['product_name']); ?></span>: 
                                                        <span><?php echo fmtMoney($item['amount']); ?></span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td class="py-3 pr-4 text-sm font-black text-red-500">
                                            <?php echo fmtMoney($exp['total_amount']); ?>
                                        </td>
                                        <td class="py-3 text-xs text-slate-500">
                                            <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($exp['created_at']))); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>

    <!-- Payment Receipt / Acknowledgement modal -->
    <div id="paymentReceiptModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="paymentReceiptBackdrop"></div>
            <div class="relative bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-xl w-full max-w-lg">
                <div class="p-4 border-b border-white/50 flex justify-between items-center">
                    <h3 class="text-lg font-bold">Payment Receipt / Acknowledgement</h3>
                    <div class="flex items-center gap-2">
                        <button type="button" id="receiptEditBtn" class="hidden px-3 py-1.5 text-sm bg-gray-600 hover:bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased0 rounded-lg transition">Edit Receipt</button>
                        <button type="button" id="receiptCloseBtn" class="text-slate-500 hover:text-white p-1 rounded">✕</button>
                    </div>
                </div>
                <div id="receiptFormView" class="p-6">
                    <input type="hidden" id="receiptRegId" value="">
                    <p id="receiptRegName" class="text-slate-500 text-sm mb-4"></p>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-500 mb-1">Amount (Rs.)</label>
                            <input type="text" id="receiptAmount" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]" placeholder="e.g. 500" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-500 mb-1">Payment Date</label>
                            <input type="date" id="receiptPaymentDate" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-500 mb-1">Payment mode</label>
                            <select id="receiptPaymentMode" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]">
                                <option value="Cash">Cash</option>
                                <option value="Online payment">Online payment</option>
                                <option value="Card">Card</option>
                                <option value="UPI">UPI</option>
                                <option value="Auto-Paid">Auto-Paid</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-500 mb-1">UTR / Reference (optional)</label>
                            <input type="text" id="receiptUtr" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f]" placeholder="">
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" id="receiptCancelBtn" class="px-4 py-2 rounded-lg border border-slate-200 text-[#0a192f] hover:bg-slate-100 transition">Cancel</button>
                        <button type="button" id="receiptCompleteBtn" class="px-4 py-2 rounded-lg bg-green-600 text-white hover:bg-green-500 transition">Complete Payment</button>
                    </div>
                </div>
                <div id="receiptPrintView" class="hidden p-6">
                    <div id="receiptContent" class="bg-white text-black p-6 rounded-lg max-w-md mx-auto" style="font-family: sans-serif;">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <p class="font-bold text-lg">Sports Science Engine</p>
                                <p class="text-sm">Sports & Business Solutions Pvt. Ltd.</p>
                                <p class="text-sm">Sri Kanteerava Outdoor Stadium · Bangalore ·</p>
                                <p class="text-sm">+91 97311 28396</p>
                            </div>
                            <div class="text-right">
                                <p class="font-bold">RECEIPT</p>
                                <p id="receiptNo" class="text-sm"></p>
                                <p id="receiptDate" class="text-sm"></p>
                            </div>
                        </div>
                        <div class="border-t border-b border-gray-300 py-3 my-3">
                            <p class="text-sm"><span class="text-gray-600">Received from:</span> <strong id="receiptFrom"></strong></p>
                            <p class="text-sm text-gray-600">ID: <span id="receiptId"></span></p>
                        </div>
                        <div class="flex justify-between items-center py-2">
                            <span class="text-gray-600">Amount:</span>
                            <strong class="text-xl" id="receiptAmountDisplay"></strong>
                        </div>
                        <p class="text-sm text-gray-600">Amount in words: <span id="receiptWords"></span></p>
                        <div class="border border-gray-300 rounded p-3 mt-4">
                            <p class="font-medium text-sm">For</p>
                            <p class="text-sm">Reference: <span id="receiptRef"></span></p>
                            <p class="text-sm">Payment Mode: <span id="receiptModeDisplay"></span></p>
                        </div>
                        <p class="text-center text-sm text-slate-500 mt-4">Digitally Signed</p>
                        <div class="flex justify-between text-xs text-slate-500 mt-6 pt-3 border-t">
                            <span>Computer generated receipt.</span>
                            <span>FOR Sports Science Engine</span>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2 no-print">
                        <button type="button" id="receiptDownloadPrintBtn" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition">Download / Print</button>
                        <button type="button" id="receiptCloseReceiptBtn" class="px-4 py-2 rounded-lg border border-slate-200 text-[#0a192f] hover:bg-slate-100 transition">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment History Modal -->
    <div id="paymentHistoryModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
            <div class="fixed inset-0 bg-black/60 transition-opacity" id="historyBackdrop"></div>
            <div class="relative transform overflow-hidden rounded-2xl bg-white/95 backdrop-blur-2xl text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-3xl border border-white/50">
                <div class="px-6 py-4 border-b border-white/50 flex justify-between items-center bg-white/50">
                    <div>
                        <h3 class="text-xl font-bold text-[#0a192f]" id="historyAthleteName">Payment History</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Full history of single-session payments</p>
                    </div>
                    <button type="button" id="historyCloseBtn" class="text-slate-400 hover:text-[#0a192f] transition p-2 hover:bg-slate-100 rounded-full">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="px-6 py-6 max-h-[60vh] overflow-y-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-200">
                                <th class="pb-3 pr-4">Date</th>
                                <th class="pb-3 pr-4">Amount</th>
                                <th class="pb-3 pr-4">Mode</th>
                                <th class="pb-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="historyTableBody">
                            <!-- Populated via JS -->
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-4 bg-slate-50/50 border-t border-white/50 flex justify-end">
                    <button type="button" id="historyCloseFooterBtn" class="bg-white hover:bg-slate-100 text-[#0a192f] px-5 py-2 rounded-xl text-sm font-semibold border border-slate-200 shadow-sm transition">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Tax Invoice modal -->
    <div id="taxInvoiceModal" class="fixed inset-0 z-[80] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="taxInvoiceBackdrop"></div>
            <div class="relative bg-[#f8fafc] border border-slate-200 rounded-2xl shadow-xl w-full max-w-7xl max-h-[95vh] overflow-hidden flex flex-col">
                <div class="p-4 border-b border-slate-200 flex justify-between items-center">
                    <h3 class="text-lg font-bold">Invoice Preview & Edit</h3>
                    <button type="button" id="taxInvoiceCloseBtn" class="text-slate-500 hover:text-slate-700 p-1 rounded">✕</button>
                </div>
                <div class="p-4 overflow-y-auto flex-1">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="bg-white border border-slate-200 rounded-lg p-4 space-y-3">
                            <h4 class="font-semibold text-sm">Edit Invoice Details</h4>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Invoice Number</label>
                                <input type="text" id="invNo" class="w-full border border-slate-300 rounded px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Invoice Date</label>
                                <input type="date" id="invDate" class="w-full border border-slate-300 rounded px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Name</label>
                                <input type="text" id="invBilledName" class="w-full border border-slate-300 rounded px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Address</label>
                                <textarea id="invBilledAddr" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" rows="2"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">City</label>
                                <input type="text" id="invCity" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" value="Bangalore">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Amount (Taxable Value)</label>
                                <input type="number" id="invRate" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" min="0" step="0.01">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Description</label>
                                <input type="text" id="invDesc" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" value="" placeholder="Service Description">
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs text-slate-600 mb-1">HSN/SAC</label>
                                    <input type="text" id="invHsn" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" value="9993">
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-600 mb-1">Payment Mode</label>
                                    <select id="invPaymentMode" class="w-full border border-slate-300 rounded px-3 py-2 text-sm">
                                        <option>Cash</option><option>Online payment</option><option>Card</option><option>UPI</option><option>Auto-Paid</option><option>Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs text-slate-600 mb-1">CGST Tax Rate (%)</label>
                                    <input type="number" id="invCgstRate" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" min="0" step="0.01" value="5">
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-600 mb-1">SGST Tax Rate (%)</label>
                                    <input type="number" id="invSgstRate" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" min="0" step="0.01" value="5">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Reference Number</label>
                                <input type="text" id="invRef" class="w-full border border-slate-300 rounded px-3 py-2 text-sm">
                            </div>
                            <div>
                                <textarea id="invBankDetails" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" rows="3"><?php echo htmlspecialchars($active_tpl_cfg['bank_details_text']); ?></textarea>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-600 mb-1">Remarks</label>
                                <textarea id="invRemarks" class="w-full border border-slate-300 rounded px-3 py-2 text-sm" rows="2" placeholder="Optional notes..."></textarea>
                            </div>
                        </div>
                        <div class="bg-white border border-slate-200 rounded-lg p-3">
                            <h4 class="font-semibold text-sm mb-2">Invoice Preview</h4>
                            <div id="taxInvoicePreviewWrap" class="border border-slate-300 rounded bg-slate-50 overflow-auto h-[690px]">
                                <div id="taxInvoiceContent" class="origin-top-left"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="p-3 border-t border-slate-200 flex justify-end gap-2 bg-white">
                    <button type="button" id="taxInvoiceCancelBtn" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100">Cancel</button>
                    <button type="button" id="taxInvoiceGenerateBtn" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition">Generate Invoice</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Inline Billing Module window (opens admin_billing.php inside Billing page) -->
    <div id="inlineBillingWindow" class="fixed inset-0 z-[70] hidden" aria-modal="true">
        <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" id="inlineBillingBackdrop"></div>
        <div class="absolute inset-0 p-4 md:p-8 flex items-center justify-center">
            <div class="w-full h-[90vh] max-w-6xl bg-white rounded-2xl shadow-2xl border border-white/50 overflow-hidden flex flex-col">
                <div class="px-4 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="font-bold text-[#0a192f]">Billing & Invoice Module</h3>
                        <p id="inlineBillingTitle" class="text-xs text-slate-500">Processing payment…</p>
                    </div>
                    <button type="button" id="inlineBillingCloseBtn" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-sm">Close</button>
                </div>
                <iframe id="inlineBillingIframe" class="w-full flex-1 bg-white" src="about:blank" title="Billing and Invoice Module"></iframe>
            </div>
        </div>
    </div>

    <!-- Create a Bill Modal (Direct/Custom billing e.g. Industrial Visit) -->
    <div id="createBillModal" class="fixed inset-0 z-[85] hidden overflow-y-auto" aria-modal="true" role="dialog">
        <div id="createBillBackdrop" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity"></div>
        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="relative w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-100 overflow-hidden transform transition-all z-10">
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-gradient-to-r from-slate-900 via-[#0a192f] to-slate-900 text-white flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <span>🧾</span> Create a Bill
                        </h3>
                        <p class="text-xs text-slate-300 mt-0.5">Generate direct bill &amp; tax invoice (e.g. Industrial Visit, Workshops)</p>
                    </div>
                    <button type="button" id="closeCreateBillModalBtn" class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/10 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Form -->
                <form id="createBillForm" class="p-6 space-y-4">
                    <div id="createBillError" class="hidden p-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-xs font-semibold"></div>

                    <!-- Name -->
                    <div>
                        <label for="cbName" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Name <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="cbName" name="name" required placeholder="e.g. St. Joseph's College / John Doe" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-[#005af5] focus:ring-2 focus:ring-[#005af5]/20 outline-none text-sm transition font-medium text-slate-800 placeholder-slate-400">
                    </div>

                    <!-- Purpose -->
                    <div>
                        <label for="cbPurpose" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Purpose <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="cbPurpose" name="purpose" required placeholder="e.g. Industrial Visit / Sports Science Workshop" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-[#005af5] focus:ring-2 focus:ring-[#005af5]/20 outline-none text-sm transition font-medium text-slate-800 placeholder-slate-400">
                    </div>

                    <!-- Amount -->
                    <div>
                        <label for="cbAmount" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Amount (₹) <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute left-3.5 top-2.5 text-slate-500 font-bold">₹</span>
                            <input type="number" id="cbAmount" name="amount" step="0.01" min="0" required placeholder="0.00" class="w-full pl-8 pr-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-[#005af5] focus:ring-2 focus:ring-[#005af5]/20 outline-none text-base font-bold transition text-slate-800 placeholder-slate-400">
                        </div>
                    </div>

                    <!-- Include GST (18%) checkbox -->
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <label class="flex items-center gap-3 cursor-pointer select-none">
                            <input type="checkbox" id="cbIncludeGst" name="include_gst" value="1" class="w-4 h-4 text-[#005af5] rounded border-slate-300 focus:ring-[#005af5] focus:ring-offset-0 transition cursor-pointer">
                            <div>
                                <span class="text-sm font-bold text-slate-800 block">Include GST (18%)</span>
                                <span class="text-xs text-slate-500">When checked, 18% GST (9% CGST + 9% SGST) will be automatically included into the bill amount</span>
                            </div>
                        </label>
                    </div>

                    <!-- Dynamic Real-time Calculation Breakdown Box -->
                    <div class="rounded-xl p-3.5 bg-blue-50/70 border border-blue-200/70 text-xs space-y-1.5">
                        <div class="flex justify-between text-slate-600">
                            <span>Service / Base Amount:</span>
                            <span id="cbBreakdownBase" class="font-semibold text-slate-800">₹0.00</span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>GST (18% - CGST 9% + SGST 9%):</span>
                            <span id="cbBreakdownGst" class="font-semibold text-slate-800">₹0.00 (Nil / Exempt)</span>
                        </div>
                        <div class="flex justify-between text-sm font-bold text-[#0a192f] border-t border-blue-200/70 pt-1.5">
                            <span>Total Payable Amount:</span>
                            <span id="cbBreakdownTotal" class="text-base text-blue-700 font-extrabold">₹0.00</span>
                        </div>
                    </div>

                    <!-- Address (Optional) -->
                    <div>
                        <label for="cbAddress" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Address <span class="text-slate-400 font-normal lowercase">(optional)</span>
                        </label>
                        <textarea id="cbAddress" name="address" rows="2" placeholder="e.g. 123 MG Road, Bangalore, Karnataka - 560001" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-[#005af5] focus:ring-2 focus:ring-[#005af5]/20 outline-none text-sm transition text-slate-800 placeholder-slate-400"></textarea>
                    </div>

                    <!-- Email (Optional) -->
                    <div>
                        <label for="cbEmail" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Email <span class="text-slate-400 font-normal lowercase">(optional - for sending invoice)</span>
                        </label>
                        <input type="email" id="cbEmail" name="email" placeholder="e.g. accounts@example.com" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-[#005af5] focus:ring-2 focus:ring-[#005af5]/20 outline-none text-sm transition text-slate-800 placeholder-slate-400">
                    </div>

                    <!-- Payment Mode & Payment Date -->
                    <div class="grid grid-cols-2 gap-3 pt-1">
                        <div>
                            <label for="cbPaymentMode" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Payment Mode</label>
                            <select id="cbPaymentMode" name="payment_mode" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm outline-none focus:border-[#005af5] font-medium">
                                <option value="Cash" selected>Cash</option>
                                <option value="Online">Online / UPI</option>
                                <option value="Card">Card</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                            </select>
                        </div>
                        <div>
                            <label for="cbPaymentDate" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Payment Date</label>
                            <input type="date" id="cbPaymentDate" name="payment_date" value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm outline-none focus:border-[#005af5] font-medium">
                        </div>
                    </div>

                    <!-- Transaction ID (visible when Online or Card is selected) -->
                    <div id="cbTransactionWrap" class="hidden">
                        <label for="cbTransactionId" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Transaction ID / Reference <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="cbTransactionId" name="transaction_id" placeholder="e.g. UPI Ref / Txn ID / Card Approval Code" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-[#005af5] focus:ring-2 focus:ring-[#005af5]/20 outline-none text-sm transition text-slate-800 placeholder-slate-400 font-medium">
                    </div>

                    <!-- Action Buttons -->
                    <div class="pt-2 flex items-center gap-3">
                        <button type="button" id="cancelCreateBillBtn" class="flex-1 py-3 px-4 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl text-sm transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" id="submitCreateBillBtn" class="flex-[2] py-3 px-4 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl shadow-lg shadow-emerald-600/20 text-sm transition flex items-center justify-center gap-2 cursor-pointer">
                            <span>✓</span> Complete this bill
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Create Bill Success Modal -->
    <div id="createBillSuccessModal" class="fixed inset-0 z-[90] hidden overflow-y-auto" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm"></div>
        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="relative w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-100 p-6 text-center transform transition-all z-10">
                <div class="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl font-bold">
                    ✓
                </div>
                <h3 class="text-xl font-bold text-[#0a192f] mb-1">Bill Completed!</h3>
                <p class="text-xs text-slate-600 mb-4">Invoice has been successfully generated and recorded in Completed Bills.</p>

                <div class="bg-slate-50 rounded-xl p-4 mb-5 text-left text-xs space-y-2 border border-slate-200">
                    <div class="flex justify-between">
                        <span class="text-slate-500 font-medium">Invoice No:</span>
                        <span id="cbsInvoiceNo" class="font-bold text-[#0a192f]">—</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500 font-medium">Billed To:</span>
                        <span id="cbsBilledTo" class="font-bold text-[#0a192f]">—</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500 font-medium">Purpose:</span>
                        <span id="cbsPurpose" class="font-bold text-[#0a192f]">—</span>
                    </div>
                    <div id="cbsTxnRow" class="hidden flex justify-between">
                        <span class="text-slate-500 font-medium">Transaction ID:</span>
                        <span id="cbsTxnId" class="font-bold text-[#0a192f]">—</span>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-1.5 text-sm">
                        <span class="text-slate-700 font-bold">Total Amount:</span>
                        <span id="cbsTotalAmount" class="font-extrabold text-emerald-600">₹0.00</span>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row gap-2.5">
                    <a id="cbsViewInvoiceBtn" href="#" target="_blank" class="flex-1 py-2.5 px-4 bg-[#005af5] hover:bg-blue-600 text-white font-bold rounded-xl text-sm transition flex items-center justify-center gap-1.5 shadow-sm">
                        🖨️ View / Print Invoice
                    </a>
                    <button type="button" id="cbsDoneBtn" class="flex-1 py-2.5 px-4 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl text-sm transition cursor-pointer">
                        Done
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        function filterTable(selectId, searchInputId, rowClass, emptyId, noMatchId) {
            var sel = document.getElementById(selectId);
            var searchInput = searchInputId ? document.getElementById(searchInputId) : null;
            var catValue = (sel && sel.value ? sel.value : '').toLowerCase();
            var searchStr = (searchInput && searchInput.value ? searchInput.value : '').toLowerCase().trim();
            var rows = document.querySelectorAll('tr.' + rowClass);
            var noMatchRow = document.getElementById(noMatchId);
            var visible = 0;
            rows.forEach(function(tr) {
                var cat = (tr.getAttribute('data-bill-category') || '').toLowerCase();
                var catMatch = !catValue || cat === catValue;
                var rowText = (tr.textContent || '').toLowerCase();
                var searchMatch = !searchStr || rowText.indexOf(searchStr) !== -1;
                var show = catMatch && searchMatch;
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (noMatchRow) {
                noMatchRow.classList.toggle('hidden', visible > 0 || rows.length === 0);
            }
        }
        function initFilters() {
            function runCompleted() { filterTable('filterCompleted', 'searchCompleted', 'completed-row', 'completedEmpty', 'completedNoMatch'); }
            function runPending() { filterTable('filterPending', 'searchPending', 'pending-row', 'pendingEmpty', 'pendingNoMatch'); }
            var completedSel = document.getElementById('filterCompleted');
            var pendingSel = document.getElementById('filterPending');
            var searchCompleted = document.getElementById('searchCompleted');
            var searchPending = document.getElementById('searchPending');
            if (completedSel) completedSel.addEventListener('change', runCompleted);
            if (searchCompleted) searchCompleted.addEventListener('input', runCompleted);
            if (pendingSel) pendingSel.addEventListener('change', runPending);
            if (searchPending) searchPending.addEventListener('input', runPending);
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initFilters);
        else initFilters();

        // --- Create a Bill modal logic ---
        var createBillModal = document.getElementById('createBillModal');
        var createBillBackdrop = document.getElementById('createBillBackdrop');
        var closeCreateBillModalBtn = document.getElementById('closeCreateBillModalBtn');
        var cancelCreateBillBtn = document.getElementById('cancelCreateBillBtn');
        var createBillForm = document.getElementById('createBillForm');
        var cbName = document.getElementById('cbName');
        var cbPurpose = document.getElementById('cbPurpose');
        var cbAmount = document.getElementById('cbAmount');
        var cbIncludeGst = document.getElementById('cbIncludeGst');
        var cbAddress = document.getElementById('cbAddress');
        var cbEmail = document.getElementById('cbEmail');
        var cbPaymentMode = document.getElementById('cbPaymentMode');
        var cbPaymentDate = document.getElementById('cbPaymentDate');
        var cbTransactionWrap = document.getElementById('cbTransactionWrap');
        var cbTransactionId = document.getElementById('cbTransactionId');
        var cbBreakdownBase = document.getElementById('cbBreakdownBase');
        var cbBreakdownGst = document.getElementById('cbBreakdownGst');
        var cbBreakdownTotal = document.getElementById('cbBreakdownTotal');
        var submitCreateBillBtn = document.getElementById('submitCreateBillBtn');
        var createBillError = document.getElementById('createBillError');

        var createBillSuccessModal = document.getElementById('createBillSuccessModal');
        var cbsInvoiceNo = document.getElementById('cbsInvoiceNo');
        var cbsBilledTo = document.getElementById('cbsBilledTo');
        var cbsPurpose = document.getElementById('cbsPurpose');
        var cbsTxnRow = document.getElementById('cbsTxnRow');
        var cbsTxnId = document.getElementById('cbsTxnId');
        var cbsTotalAmount = document.getElementById('cbsTotalAmount');
        var cbsViewInvoiceBtn = document.getElementById('cbsViewInvoiceBtn');
        var cbsDoneBtn = document.getElementById('cbsDoneBtn');

        function toggleTransactionIdField() {
            var mode = cbPaymentMode ? cbPaymentMode.value.toLowerCase() : '';
            var needsTxn = (mode === 'online' || mode === 'card' || mode.indexOf('online') !== -1 || mode.indexOf('card') !== -1 || mode === 'bank transfer');
            if (cbTransactionWrap) {
                if (needsTxn) {
                    cbTransactionWrap.classList.remove('hidden');
                    if (cbTransactionId) {
                        cbTransactionId.setAttribute('required', 'required');
                    }
                } else {
                    cbTransactionWrap.classList.add('hidden');
                    if (cbTransactionId) {
                        cbTransactionId.removeAttribute('required');
                        cbTransactionId.value = '';
                    }
                }
            }
        }
        if (cbPaymentMode) {
            cbPaymentMode.addEventListener('change', toggleTransactionIdField);
            cbPaymentMode.addEventListener('input', toggleTransactionIdField);
        }

        function openCreateBillModal() {
            if (createBillError) {
                createBillError.textContent = '';
                createBillError.classList.add('hidden');
            }
            if (createBillForm) {
                createBillForm.reset();
                if (cbPaymentDate) cbPaymentDate.value = new Date().toISOString().split('T')[0];
            }
            if (cbTransactionId) cbTransactionId.value = '';
            toggleTransactionIdField();
            updateCreateBillCalculations();
            if (createBillModal) createBillModal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            if (cbName) setTimeout(function() { cbName.focus(); }, 100);
        }

        function closeCreateBillModal() {
            if (createBillModal) createBillModal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function updateCreateBillCalculations() {
            var raw = cbAmount ? cbAmount.value : '0';
            var amt = parseFloat(raw) || 0;
            var isGst = cbIncludeGst ? cbIncludeGst.checked : false;
            var gstAmt = 0;
            var total = amt;
            if (isGst && amt > 0) {
                gstAmt = Math.round(amt * 18) / 100;
                total = Math.round((amt + gstAmt) * 100) / 100;
            }
            if (cbBreakdownBase) {
                cbBreakdownBase.textContent = '₹' + amt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            if (cbBreakdownGst) {
                cbBreakdownGst.textContent = isGst 
                    ? ('₹' + gstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' (18%)')
                    : '₹0.00 (Nil / Exempt)';
            }
            if (cbBreakdownTotal) {
                cbBreakdownTotal.textContent = '₹' + total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        }

        if (cbAmount) cbAmount.addEventListener('input', updateCreateBillCalculations);
        if (cbIncludeGst) cbIncludeGst.addEventListener('change', updateCreateBillCalculations);

        document.querySelectorAll('.openCreateBillModalBtn').forEach(function(btn) {
            btn.addEventListener('click', openCreateBillModal);
        });

        if (closeCreateBillModalBtn) closeCreateBillModalBtn.addEventListener('click', closeCreateBillModal);
        if (cancelCreateBillBtn) cancelCreateBillBtn.addEventListener('click', closeCreateBillModal);
        if (createBillBackdrop) createBillBackdrop.addEventListener('click', closeCreateBillModal);

        if (cbsDoneBtn) {
            cbsDoneBtn.addEventListener('click', function() {
                if (createBillSuccessModal) createBillSuccessModal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
                window.location.reload();
            });
        }

        if (createBillForm) {
            createBillForm.addEventListener('submit', function(e) {
                e.preventDefault();
                var nameVal = cbName ? cbName.value.trim() : '';
                var purposeVal = cbPurpose ? cbPurpose.value.trim() : '';
                var amtVal = cbAmount ? parseFloat(cbAmount.value) : 0;
                if (!nameVal) {
                    if (createBillError) {
                        createBillError.textContent = 'Please enter customer / organization name.';
                        createBillError.classList.remove('hidden');
                    }
                    if (cbName) cbName.focus();
                    return;
                }
                if (!purposeVal) {
                    if (createBillError) {
                        createBillError.textContent = 'Please enter billing purpose.';
                        createBillError.classList.remove('hidden');
                    }
                    if (cbPurpose) cbPurpose.focus();
                    return;
                }
                if (isNaN(amtVal) || amtVal <= 0) {
                    if (createBillError) {
                        createBillError.textContent = 'Please enter a valid amount greater than zero.';
                        createBillError.classList.remove('hidden');
                    }
                    if (cbAmount) cbAmount.focus();
                    return;
                }

                var modeVal = cbPaymentMode ? cbPaymentMode.value.toLowerCase() : '';
                var needsTxn = (modeVal === 'online' || modeVal === 'card' || modeVal.indexOf('online') !== -1 || modeVal.indexOf('card') !== -1 || modeVal === 'bank transfer');
                var txnVal = cbTransactionId ? cbTransactionId.value.trim() : '';
                if (needsTxn && !txnVal) {
                    if (createBillError) {
                        createBillError.textContent = 'Please enter the Transaction ID / Reference for ' + (cbPaymentMode ? cbPaymentMode.value : 'this payment mode') + '.';
                        createBillError.classList.remove('hidden');
                    }
                    if (cbTransactionId) cbTransactionId.focus();
                    return;
                }

                if (createBillError) createBillError.classList.add('hidden');
                if (submitCreateBillBtn) {
                    submitCreateBillBtn.disabled = true;
                    submitCreateBillBtn.innerHTML = '<span class="inline-block animate-spin mr-2">⏳</span> Completing bill &amp; generating invoice...';
                }

                var fd = new FormData(createBillForm);
                fetch('api_create_direct_bill.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.ok) {
                        throw new Error(data.message || 'Failed to complete bill.');
                    }
                    closeCreateBillModal();

                    if (cbsInvoiceNo) cbsInvoiceNo.textContent = data.invoice_id || '—';
                    if (cbsBilledTo) cbsBilledTo.textContent = data.billed_to || nameVal;
                    if (cbsPurpose) cbsPurpose.textContent = data.purpose || purposeVal;
                    if (data.transaction_id && cbsTxnRow && cbsTxnId) {
                        cbsTxnRow.classList.remove('hidden');
                        cbsTxnId.textContent = data.transaction_id;
                    } else if (cbsTxnRow) {
                        cbsTxnRow.classList.add('hidden');
                    }
                    if (cbsTotalAmount) cbsTotalAmount.textContent = data.formatted_total || ('₹' + (parseFloat(data.total_amount) || 0).toFixed(2));
                    if (cbsViewInvoiceBtn) {
                        cbsViewInvoiceBtn.href = data.print_url || ('invoice_print.php?invoice_id=' + encodeURIComponent(data.invoice_id));
                    }

                    // Try opening print preview tab
                    try {
                        if (data.print_url) {
                            window.open(data.print_url, '_blank', 'noopener,noreferrer');
                        }
                    } catch (e2) {}

                    if (createBillSuccessModal) {
                        createBillSuccessModal.classList.remove('hidden');
                        document.body.classList.add('overflow-hidden');
                    } else {
                        window.location.reload();
                    }
                })
                .catch(function(err) {
                    if (createBillError) {
                        createBillError.textContent = err.message || 'An unexpected error occurred.';
                        createBillError.classList.remove('hidden');
                    } else {
                        alert(err.message || 'Failed to complete bill.');
                    }
                })
                .finally(function() {
                    if (submitCreateBillBtn) {
                        submitCreateBillBtn.disabled = false;
                        submitCreateBillBtn.innerHTML = '<span>✓</span> Complete this bill';
                    }
                });
            });
        }

        // --- Payment Receipt modal ---
        function numberToWordsRupees(n) {
            var ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
            var tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
            var num = Math.floor(Math.abs(n));
            if (num === 0) return 'Zero';
            function upTo99(x) {
                if (x < 20) return ones[x];
                return (tens[Math.floor(x/10)] + ' ' + ones[x%10]).trim();
            }
            function upTo999(x) {
                if (x < 100) return upTo99(x);
                return (ones[Math.floor(x/100)] + ' Hundred ' + upTo99(x%100)).trim();
            }
            if (num < 1000) return upTo999(num) + ' Rupees Only';
            if (num < 100000) return (upTo999(Math.floor(num/1000)) + ' Thousand ' + upTo999(num%1000)).trim() + ' Rupees Only';
            if (num < 10000000) return (upTo999(Math.floor(num/100000)) + ' Lakh ' + (Math.floor((num%100000)/1000) ? upTo999(Math.floor((num%100000)/1000)) + ' Thousand ' : '') + upTo999(num%1000)).trim() + ' Rupees Only';
            return num + ' Rupees Only';
        }
        var receiptModal = document.getElementById('paymentReceiptModal');
        var receiptFormView = document.getElementById('receiptFormView');
        var receiptPrintView = document.getElementById('receiptPrintView');
        var receiptRegId = document.getElementById('receiptRegId');
        var receiptRegName = document.getElementById('receiptRegName');
        var receiptAmount = document.getElementById('receiptAmount');
        var receiptPaymentMode = document.getElementById('receiptPaymentMode');
        var receiptUtr = document.getElementById('receiptUtr');
        function openReceiptModal(regId, name) {
            receiptRegId.value = regId;
            receiptRegName.textContent = 'Registration: ' + (name || '');
            receiptAmount.value = '';
            receiptPaymentMode.value = 'Cash';
            receiptUtr.value = '';
            receiptFormView.classList.remove('hidden');
            receiptPrintView.classList.add('hidden');
            document.getElementById('receiptEditBtn').classList.add('hidden');
            receiptModal.classList.remove('hidden');
        }
        function showReceiptView(amount, mode, refNo, fromName, customDate) {
            var receiptNo = 'BILL-APT' + Date.now() + (Math.random().toString(36).slice(2, 6)).toUpperCase();
            var dateVal = customDate || new Date().toISOString().slice(0, 10);
            document.getElementById('receiptNo').textContent = 'Receipt No: ' + receiptNo;
            document.getElementById('receiptDate').textContent = 'Date: ' + dateVal;
            document.getElementById('receiptFrom').textContent = fromName || '';
            document.getElementById('receiptId').textContent = 'CSS' + (receiptRegId.value ? receiptRegId.value : '') + (today.replace(/-/g, '').slice(2));
            document.getElementById('receiptAmountDisplay').textContent = 'Rs. ' + parseFloat(amount).toFixed(2);
            document.getElementById('receiptWords').textContent = numberToWordsRupees(parseFloat(amount));
            document.getElementById('receiptRef').textContent = refNo || receiptNo;
            document.getElementById('receiptModeDisplay').textContent = mode || '—';
            receiptFormView.classList.add('hidden');
            receiptPrintView.classList.remove('hidden');
            document.getElementById('receiptEditBtn').classList.remove('hidden');
        }
        function closeReceiptModal() {
            receiptModal.classList.add('hidden');
            // Avoid reload with ?pay= still in the URL — that re-runs auto-open and asks for payment again
            try {
                var url = new URL(window.location.href);
                if (url.searchParams.has('pay')) {
                    url.searchParams.delete('pay');
                    var qs = url.searchParams.toString();
                    window.location.replace(url.pathname + (qs ? '?' + qs : '') + url.hash);
                    return;
                }
            } catch (e) {}
            window.location.reload();
        }
        var inlineBillingWindow = document.getElementById('inlineBillingWindow');
        var inlineBillingIframe = document.getElementById('inlineBillingIframe');
        var inlineBillingTitle = document.getElementById('inlineBillingTitle');
        var inlineBillingCloseBtn = document.getElementById('inlineBillingCloseBtn');
        var inlineBillingBackdrop = document.getElementById('inlineBillingBackdrop');
        var inlineBillingOpenRid = '';
        var inlineBillingPayDebounceUntil = 0;
        var inlineBillingIframeUnlockTimer = null;
        /** Ignore backdrop closes right after open — same click (mousedown on Pay, mouseup on backdrop) was closing the modal immediately. */
        var inlineBillingOpenedAt = 0;

        function setPayButtonsDisabled(disabled) {
            document.querySelectorAll('.billing-pay-btn').forEach(function(b) {
                b.disabled = !!disabled;
                b.setAttribute('aria-busy', disabled ? 'true' : 'false');
            });
        }

        function openInlineBillingWindow(regId, regName, regCategory) {
            if (!inlineBillingWindow || !inlineBillingIframe) return;
            var rid = (regId || '').toString().trim();
            if (!rid) return;

            var category = (regCategory || '').toLowerCase();
            if (category === 'intern' || category === 'interns') {
                window.location.href = 'view_profile.php?id=' + encodeURIComponent(rid);
                return;
            }
            var now = Date.now();
            if (now < inlineBillingPayDebounceUntil) return;
            inlineBillingPayDebounceUntil = now + 400;
            var qParams = new URLSearchParams(window.location.search);
            var pkgParam = qParams.get('package_id') || qParams.get('user_package_id') || '';
            var url = 'admin_billing.php?athlete_id=' + encodeURIComponent(rid) + (pkgParam ? '&user_package_id=' + encodeURIComponent(pkgParam) : '') + '&embed=1&_nc=' + now;
            var hidden = inlineBillingWindow.classList.contains('hidden');
            if (!hidden && inlineBillingOpenRid === rid) {
                return;
            }
            inlineBillingOpenRid = rid;
            if (inlineBillingIframeUnlockTimer) {
                clearTimeout(inlineBillingIframeUnlockTimer);
                inlineBillingIframeUnlockTimer = null;
            }
            inlineBillingTitle.textContent = 'Selected: ' + (regName || ('Registration #' + rid));
            inlineBillingOpenedAt = Date.now();
            inlineBillingWindow.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            setPayButtonsDisabled(true);
            inlineBillingIframe.src = url;
            inlineBillingIframeUnlockTimer = setTimeout(function() {
                inlineBillingIframeUnlockTimer = null;
                setPayButtonsDisabled(false);
            }, 15000);
        }

        function refreshBillingAfterInlineClose() {
            try {
                var url = new URL(window.location.href);
                if (url.searchParams.has('pay')) {
                    url.searchParams.delete('pay');
                    var qs = url.searchParams.toString();
                    window.location.replace(url.pathname + (qs ? '?' + qs : '') + url.hash);
                    return;
                }
            } catch (e) {}
            window.location.reload();
        }

        function closeInlineBillingWindow() {
            if (!inlineBillingWindow || !inlineBillingIframe) return;
            if (inlineBillingIframeUnlockTimer) {
                clearTimeout(inlineBillingIframeUnlockTimer);
                inlineBillingIframeUnlockTimer = null;
            }
            inlineBillingOpenRid = '';
            setPayButtonsDisabled(false);
            inlineBillingWindow.classList.add('hidden');
            inlineBillingIframe.src = 'about:blank';
            document.body.classList.remove('overflow-hidden');
            refreshBillingAfterInlineClose();
        }

        function closeInlineBillingModalOnly() {
            if (!inlineBillingWindow || !inlineBillingIframe) return;
            if (inlineBillingIframeUnlockTimer) {
                clearTimeout(inlineBillingIframeUnlockTimer);
                inlineBillingIframeUnlockTimer = null;
            }
            inlineBillingOpenRid = '';
            setPayButtonsDisabled(false);
            inlineBillingWindow.classList.add('hidden');
            inlineBillingIframe.src = 'about:blank';
            document.body.classList.remove('overflow-hidden');
            try {
                var url = new URL(window.location.href);
                if (url.searchParams.has('pay')) {
                    url.searchParams.delete('pay');
                    var qs = url.searchParams.toString();
                    history.replaceState({}, '', url.pathname + (qs ? '?' + qs : '') + url.hash);
                }
            } catch (e) {}
        }

        if (inlineBillingCloseBtn) inlineBillingCloseBtn.addEventListener('click', closeInlineBillingWindow);
        if (inlineBillingBackdrop) {
            inlineBillingBackdrop.addEventListener('click', function() {
                if (Date.now() - inlineBillingOpenedAt < 600) return;
                closeInlineBillingWindow();
            });
        }

        if (inlineBillingIframe) {
            inlineBillingIframe.addEventListener('load', function() {
                if (inlineBillingIframeUnlockTimer) {
                    clearTimeout(inlineBillingIframeUnlockTimer);
                    inlineBillingIframeUnlockTimer = null;
                }
                setPayButtonsDisabled(false);
                try {
                    var href = String(inlineBillingIframe.contentWindow.location.href || '');
                    var path = inlineBillingIframe.contentWindow.location.pathname || '';
                    var isBlank = /^about:blank/i.test(href);
                    var onLogin = !isBlank && (/\/login\.html(\?|#|$)/i.test(href) || path === '/login.html' || /\/login\.html$/i.test(path));
                    if (onLogin) {
                        inlineBillingOpenRid = '';
                        inlineBillingWindow.classList.add('hidden');
                        inlineBillingIframe.src = 'about:blank';
                        document.body.classList.remove('overflow-hidden');
                        window.location.reload();
                    }
                } catch (e) {}
            });
        }

        document.querySelectorAll('.billing-pay-btn, .billing-name-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var rid = this.getAttribute('data-reg-id');
                var rname = this.getAttribute('data-name');
                var rcat = this.getAttribute('data-category') || '';
                openInlineBillingWindow(rid, rname, rcat);
            });
        });
        // Deep link from Front Desk: admin_dashboard.php "Proceed to pay" → billing.php?pay=REG_ID
        function openPayFromQuery() {
            var params = new URLSearchParams(window.location.search);
            var qPay = (params.get('pay') || '').trim();
            if (!qPay || !/^\d+$/.test(qPay)) return;
            var pendingSec = document.getElementById('pending-bills-section');
            if (!pendingSec) return;
            var srvId = (pendingSec.getAttribute('data-auto-pay-reg-id') || '').trim();
            var srvName = pendingSec.getAttribute('data-auto-pay-name') || '';
            if (srvId === qPay && srvId !== '') {
                openInlineBillingWindow(srvId, srvName);
                setTimeout(function() {
                    pendingSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
                return;
            }
            var btn = document.querySelector('.billing-pay-btn[data-reg-id="' + qPay + '"]');
            if (btn) {
                openInlineBillingWindow(btn.getAttribute('data-reg-id'), btn.getAttribute('data-name'), btn.getAttribute('data-category') || '');
                setTimeout(function() {
                    pendingSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
                return;
            }
            alert('This person is not in the Complete a Bill list.');
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', openPayFromQuery);
        } else {
            setTimeout(openPayFromQuery, 0);
        }
        document.getElementById('receiptCloseBtn').addEventListener('click', closeReceiptModal);
        document.getElementById('paymentReceiptBackdrop').addEventListener('click', closeReceiptModal);
        document.getElementById('receiptCancelBtn').addEventListener('click', closeReceiptModal);
        document.getElementById('receiptCompleteBtn').addEventListener('click', function() {
            var regId = receiptRegId.value;
            var amountRaw = (receiptAmount.value || '').trim();
            var amountNum = parseFloat(amountRaw.replace(/,/g, ''));
            var mode = (receiptPaymentMode.value || '').trim() || 'Cash';
            var utr = (receiptUtr.value || '').trim();
            var payDate = (document.getElementById('receiptPaymentDate').value || '').trim();
            if (!regId || amountRaw === '' || isNaN(amountNum) || amountNum < 0) {
                alert('Please enter a valid amount (0 or greater).');
                return;
            }
            var fd = new FormData();
            fd.append('registration_id', regId);
            fd.append('amount_paid', String(amountNum));
            fd.append('payment_mode', mode);
            fd.append('utr_no', utr);
            fd.append('payment_date', payDate);
            fetch('process_payment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data && data.ok) {
                        try {
                            var url = new URL(window.location.href);
                            if (url.searchParams.has('pay')) {
                                url.searchParams.delete('pay');
                                var q = url.searchParams.toString();
                                history.replaceState({}, '', url.pathname + (q ? '?' + q : '') + url.hash);
                            }
                        } catch (e) {}
                        showReceiptView(amountNum, mode, utr || null, receiptRegName.textContent.replace('Registration: ', ''), payDate);
                    } else {
                        alert(data && data.message ? data.message : 'Payment could not be recorded.');
                    }
                })
                .catch(function() { alert('Network error.'); });
        });
        document.getElementById('receiptEditBtn').addEventListener('click', function() {
            receiptPrintView.classList.add('hidden');
            receiptFormView.classList.remove('hidden');
            this.classList.add('hidden');
        });
        document.getElementById('receiptDownloadPrintBtn').addEventListener('click', function() {
            var content = document.getElementById('receiptContent');
            var win = window.open('', '_blank');
            win.document.write(`<html><head><title>Receipt</title><style>body{ margin:0; padding:16px; font-family:sans-serif; }
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style></head><body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
` + content.innerHTML + `</body></html>`);
            win.document.close();
            win.focus();
            setTimeout(function() { win.print(); win.close(); }, 300);
        });
        document.getElementById('receiptCloseReceiptBtn').addEventListener('click', closeReceiptModal);

        // --- Tax Invoice modal ---
        var invModal = document.getElementById('taxInvoiceModal');
        var invNo = document.getElementById('invNo');
        var invDate = document.getElementById('invDate');
        var invPaymentMode = document.getElementById('invPaymentMode');
        var invRef = document.getElementById('invRef');
        var invBilledName = document.getElementById('invBilledName');
        var invBilledAddr = document.getElementById('invBilledAddr');
        var invRate = document.getElementById('invRate');
        var invCity = document.getElementById('invCity');
        var invDesc = document.getElementById('invDesc');
        var invHsn = document.getElementById('invHsn');
        var invCgstRate = document.getElementById('invCgstRate');
        var invSgstRate = document.getElementById('invSgstRate');
        var invBankDetails = document.getElementById('invBankDetails');
        var invRemarks = document.getElementById('invRemarks');
        var invPreviewContent = document.getElementById('taxInvoiceContent');
        var invGenerateBtn = document.getElementById('taxInvoiceGenerateBtn');
        var currentInvoiceRegId = 0;
        var currentInvoicePaymentId = 0;
        var currentInvoiceTotal = 0;
        var currentInvoiceCategory = '';
        var currentInvoiceGstExempt = false;
        var billingReloadAfterTaxClose = false;
        var tplStandard = <?php echo json_encode($active_tpl_cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var tplIntern = <?php echo json_encode($intern_tpl_cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        function getTpl() {
            return (currentInvoiceCategory === 'intern' || currentInvoiceCategory === 'interns') ? tplIntern : tplStandard;
        }
        function escHtml(s) {
            return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }
        function updateInvoiceTotals() {
            var qty = 1;
            var rate = Math.max(0, parseFloat(invRate.value) || 0);
            var cgstRate = Math.max(0, parseFloat(invCgstRate.value) || 0);
            var sgstRate = Math.max(0, parseFloat(invSgstRate.value) || 0);
            var amt = Math.round(qty * rate * 100) / 100;
            var cgst = Math.round(amt * cgstRate) / 100;
            var sgst = Math.round(amt * sgstRate) / 100;
            var total = amt + cgst + sgst;
            currentInvoiceTotal = total;
            var wordsTotal = numberToWordsRupees(total).toUpperCase();
            var wordsTax = numberToWordsRupees(cgst + sgst).toUpperCase();
            var bankLines = (invBankDetails.value || '').split('\n').map(function (x) { return x.trim() ? '<div>' + escHtml(x.trim()) + '</div>' : ''; }).join('');
            var remarksHtml = (invRemarks && invRemarks.value && invRemarks.value.trim()) 
                ? '<div class="p-2 border-t border-black"><div class="font-bold">Remarks:</div><div>' + escHtml(invRemarks.value.trim()) + '</div></div>'
                : '';
            if (currentInvoiceCategory === 'intern' || currentInvoiceCategory === 'interns') {
                var logoHtml = tplIntern.logo_path ? '<div class="w-20 h-20 -ml-1 -mt-1 flex items-center justify-center bg-white p-1 mb-2 border border-slate-100 rounded self-start flex-shrink-0"><img src="' + escHtml(tplIntern.logo_path) + '" alt="Logo" class="max-w-full max-h-full object-contain"></div>' : '';
                invPreviewContent.innerHTML = 
                    '<div class="max-w-4xl mx-auto bg-white shadow-2xl invoice-container invoice-box text-[10px]">' +
                        '<div class="text-center font-bold border-b border-black py-1 uppercase tracking-widest text-base bg-slate-50">Tax Invoice (Internship Program)</div>' +
                        '<div class="grid grid-cols-2 border-b border-black">' +
                            '<div class="p-4 border-r border-black flex gap-4 items-start">' +
                                logoHtml +
                                '<div class="flex-1">' +
                                    '<div class="font-bold text-base">' + escHtml(tplIntern.company_name || '') + '</div>' +
                                    '<div class="block">' + escHtml(tplIntern.company_subtitle || '') + '</div>' +
                                    '<div class="text-[10px] leading-tight mb-1">' + escHtml(tplIntern.company_address || '') + '<br>Phone: ' + escHtml(tplIntern.company_phone || '') + '</div>' +
                                    '<div class="flex items-center text-[10px] font-bold border-t border-gray-200 mt-2 pt-1">' +
                                        '<span class="mr-1">GSTIN:</span><span class="uppercase">' + escHtml(tplIntern.company_gstin || '') + '</span>' +
                                    '</div>' +
                                '</div>' +
                            '</div>' +
                            '<div class="grid grid-cols-2">' +
                                '<div class="p-2 border-r border-b border-black"><span class="block text-[10px] font-bold">Invoice No.</span><div class="font-bold">' + escHtml(invNo.value) + '</div></div>' +
                                '<div class="p-2 border-b border-black"><span class="block text-[10px] font-bold">Dated</span><div class="font-bold">' + escHtml(invDate.value) + '</div></div>' +
                                '<div class="p-2 border-r border-black"><span class="block text-[10px] font-bold">Mode</span><div>' + escHtml(invPaymentMode.value) + '</div></div>' +
                                '<div class="p-2"><span class="block text-[10px] font-bold">Reference No.</span><div>' + escHtml(invRef.value) + '</div></div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="p-2 border-b border-black">' +
                            '<span class="block text-[10px] font-bold text-slate-500">Intern Details</span>' +
                            '<div class="font-bold text-base">' + escHtml(invBilledName.value) + '</div>' +
                            '<div class="text-xs">' + escHtml(invBilledAddr.value) + '</div>' +
                        '</div>' +
                        '<table class="w-full text-left border-collapse">' +
                            '<thead>' +
                                '<tr class="border-b border-black text-[11px] font-bold">' +
                                    '<th class="border-r border-black p-2 w-12 text-center bg-slate-50">SI No.</th>' +
                                    '<th class="border-r border-black p-2 bg-slate-50">Description of Services</th>' +
                                    '<th class="border-r border-black p-2 w-20 text-center bg-slate-50">HSN/SAC</th>' +
                                    '<th class="border-r border-black p-2 w-16 text-center bg-slate-50">Qty</th>' +
                                    '<th class="border-r border-black p-2 w-24 text-right bg-slate-50">Rate</th>' +
                                    '<th class="border-r border-black p-2 w-16 text-center bg-slate-50">per</th>' +
                                    '<th class="p-2 w-28 text-right bg-slate-50">Amount</th>' +
                                '</tr>' +
                            '</thead>' +
                            '<tbody>' +
                                '<tr class="text-xs align-top">' +
                                    '<td class="border-r border-black p-2 text-center">1</td>' +
                                    '<td class="border-r border-black p-2"><div class="font-semibold">' + escHtml(invDesc.value) + '</div></td>' +
                                    '<td class="border-r border-black p-2 text-center">' + escHtml(invHsn.value) + '</td>' +
                                    '<td class="border-r border-black p-2 text-center">1</td>' +
                                    '<td class="border-r border-black p-2 text-right">' + amt.toFixed(2) + '</td>' +
                                    '<td class="border-r border-black p-2 text-center">Nos</td>' +
                                    '<td class="p-2 text-right font-bold"><span class="item-amount">' + amt.toFixed(2) + '</span></td>' +
                                '</tr>' +
                                '<tr style="height: 120px;">' +
                                    '<td class="border-r border-black"></td><td class="border-r border-black"></td><td class="border-r border-black"></td><td class="border-r border-black"></td><td class="border-r border-black"></td><td class="border-r border-black"></td><td></td>' +
                                '</tr>' +
                                '<tr class="text-xs border-t border-dotted">' +
                                    '<td class="border-r border-black"></td>' +
                                    '<td class="border-r border-black p-2 text-right pr-4" colspan="4">IGST @ ' + (cgstRate + sgstRate).toFixed(2) + '%</td>' +
                                    '<td class="border-r border-black p-2 text-center">' + (cgstRate + sgstRate).toFixed(2) + '%</td>' +
                                    '<td class="p-2 text-right font-semibold"><span>' + (cgst + sgst).toFixed(2) + '</span></td>' +
                                '</tr>' +
                            '</tbody>' +
                            '<tfoot>' +
                                '<tr class="border-y border-black font-bold">' +
                                    '<td colspan="6" class="text-right p-2 border-r border-black">Total</td>' +
                                    '<td class="p-2 text-right text-base"><span>' + total.toFixed(2) + '</span></td>' +
                                '</tr>' +
                            '</tfoot>' +
                        '</table>' +
                        '<div class="p-2 border-b border-black">' +
                            '<span class="block text-[10px] font-bold">Amount Chargeable (in words):</span>' +
                            '<span class="font-bold uppercase">' + escHtml(wordsTotal) + '</span>' +
                        '</div>' +
                        '<div class="p-2">' +
                            '<table class="w-full text-[10px] border border-black text-center">' +
                                '<thead class="bg-gray-50 border-b border-black font-bold">' +
                                    '<tr>' +
                                        '<th class="border-r border-black p-2">HSN/SAC</th>' +
                                        '<th class="border-r border-black p-2">Taxable Value</th>' +
                                        '<th class="border-r border-black p-2">GST Rate</th>' +
                                        '<th class="border-r border-black p-2">GST Amount</th>' +
                                        '<th class="p-1">Total Tax Amount</th>' +
                                    '</tr>' +
                                '</thead>' +
                                '<tbody>' +
                                    '<tr class="border-b border-black">' +
                                        '<td class="border-r border-black p-2">' + escHtml(invHsn.value) + '</td>' +
                                        '<td class="border-r border-black p-2">' + amt.toFixed(2) + '</td>' +
                                        '<td class="border-r border-black p-2">' + (cgstRate + sgstRate).toFixed(2) + '%</td>' +
                                        '<td class="border-r border-black p-2">' + (cgst + sgst).toFixed(2) + '</td>' +
                                        '<td class="p-1 font-bold p-2">' + (cgst + sgst).toFixed(2) + '</td>' +
                                    '</tr>' +
                                '</tbody>' +
                                '<tfoot class="font-bold bg-slate-50">' +
                                    '<tr>' +
                                        '<td class="border-r border-black p-2 text-right">Total</td>' +
                                        '<td class="border-r border-black p-2">' + amt.toFixed(2) + '</td>' +
                                        '<td class="border-r border-black p-2"></td>' +
                                        '<td class="border-r border-black p-2">' + (cgst + sgst).toFixed(2) + '</td>' +
                                        '<td class="p-1">' + (cgst + sgst).toFixed(2) + '</td>' +
                                    '</tr>' +
                                '</tfoot>' +
                            '</table>' +
                        '</div>' +
                        '<div class="p-2 border-b border-black border-t">' +
                            '<span class="block text-[10px] font-bold">Tax Amount (in words):</span>' +
                            '<span class="font-bold uppercase">' + escHtml(wordsTax) + '</span>' +
                        '</div>' +
                        '<div class="grid grid-cols-2">' +
                            '<div class="p-2 border-r border-b border-black">' +
                                '<span class="block text-[10px] font-bold underline mb-1">Declaration</span>' +
                                '<p class="text-[10px] leading-tight text-gray-700">We declare that this invoice shows the actual price of the internship program described and that all particulars are true and correct.</p>' +
                            '</div>' +
                            '<div class="p-2 border-b border-black">' +
                                '<span class="block text-[10px] font-bold underline mb-1">Company\'s Bank Details</span>' +
                                '<div class="text-[10px]">' + bankLines + '</div>' + 
                            '</div>' +
                        '</div>' +
                        '<div class="grid grid-cols-2 h-24">' +
                            '<div class="border-r border-black"></div>' +
                            '<div class="p-2 flex flex-col justify-between items-end">' +
                                '<p class="text-[10px] font-bold uppercase">for ' + escHtml(tplIntern.company_name || 'CENTRE FOR SPORTS AND SCIENCE') + '</p>' +
                                '<div class="text-center">' +
                                    '<div class="w-32 border-b border-gray-400 mb-1 mt-8"></div>' +
                                    '<p class="text-[10px] font-bold">Authorised Signatory</p>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
            } else {
                var logoHtml = tplStandard.logo_path ? '<div class="w-20 h-20 -ml-1 -mt-1 flex items-center justify-center bg-white p-1 mb-2 border border-slate-100 rounded self-start flex-shrink-0"><img src="' + escHtml(tplStandard.logo_path) + '" alt="Logo" class="max-w-full max-h-full object-contain"></div>' : '';
                invPreviewContent.innerHTML =
                    '<div class="max-w-4xl mx-auto bg-white shadow-2xl invoice-container invoice-box text-[10px]">' +
                    '<div class="text-center font-bold border-b border-black py-1 uppercase tracking-widest text-sm bg-slate-50">Tax Invoice</div>' +
                    '<div class="grid grid-cols-2 border-b border-black">' +
                    '<div class="p-4 border-r border-black flex gap-4 items-start">' + 
                    logoHtml + 
                    '<div class="flex-1">' +
                    '<div class="font-bold text-xs">' + escHtml(tplStandard.company_name || '') + '</div>' +
                    '<div>' + escHtml(tplStandard.company_subtitle || '') + '</div>' +
                    '<div>' + escHtml(tplStandard.company_address || '') + '</div>' +
                    '<div>Phone: ' + escHtml(tplStandard.company_phone || '') + '</div>' +
                    '<div class="mt-1 font-bold">GSTIN: ' + escHtml(tplStandard.company_gstin || '') + '</div>' +
                    '</div></div>' +
                    '<div class="grid grid-cols-2">' +
                    '<div class="p-2 border-r border-b border-black"><div class="font-bold">Invoice No.</div><div>' + escHtml(invNo.value) + '</div></div>' +
                    '<div class="p-2 border-b border-black"><div class="font-bold">Dated</div><div>' + escHtml(invDate.value) + '</div></div>' +
                    '<div class="p-2 border-r border-black"><div class="font-bold">Mode/Terms of Payment</div><div>' + escHtml(invPaymentMode.value) + '</div></div>' +
                    '<div class="p-2"><div class="font-bold">Reference No.</div><div>' + escHtml(invRef.value) + '</div></div></div></div>' +
                    '<div class="p-2 border-b border-black"><div class="font-bold">Billed to</div><div class="font-semibold">' + escHtml(invBilledName.value) + '</div><div>' + escHtml(invBilledAddr.value) + '</div><div>' + escHtml(invCity.value) + '</div></div>' +
                    '<table class="w-full border-collapse"><thead><tr class="border-b border-black font-bold"><th class="border-r border-black p-1">SI No.</th><th class="border-r border-black p-1">Description of Services</th><th class="border-r border-black p-1">HSN/SAC</th><th class="border-r border-black p-1">Quantity</th><th class="border-r border-black p-1">Rate</th><th class="border-r border-black p-1">per</th><th class="p-1">Amount</th></tr></thead>' +
                    '<tbody><tr><td class="border-r border-black p-1 text-center">1</td><td class="border-r border-black p-1">' + escHtml(invDesc.value) + '</td><td class="border-r border-black p-1 text-center">' + escHtml(invHsn.value) + '</td><td class="border-r border-black p-1 text-center">1</td><td class="border-r border-black p-1 text-right">' + amt.toFixed(2) + '</td><td class="border-r border-black p-1 text-center">Session</td><td class="p-1 text-right">' + amt.toFixed(2) + '</td></tr>' +
                    '<tr><td class="border-r border-black p-1"></td><td class="border-r border-black p-1 text-right" colspan="4">CGST @ ' + cgstRate.toFixed(2) + '%</td><td class="border-r border-black p-1 text-center">' + cgstRate.toFixed(2) + '%</td><td class="p-1 text-right">' + cgst.toFixed(2) + '</td></tr>' +
                    '<tr><td class="border-r border-black p-1"></td><td class="border-r border-black p-1 text-right" colspan="4">SGST @ ' + sgstRate.toFixed(2) + '%</td><td class="border-r border-black p-1 text-center">' + sgstRate.toFixed(2) + '%</td><td class="p-1 text-right">' + sgst.toFixed(2) + '</td></tr></tbody>' +
                    '<tfoot><tr class="border-t border-black font-bold"><td class="border-r border-black p-1 text-right" colspan="6">Total</td><td class="p-1 text-right">' + total.toFixed(2) + '</td></tr></tfoot></table>' +
                    '<div class="p-2 border-t border-black"><div class="font-bold">Amount Chargeable (in words):</div><div class="font-semibold">' + escHtml(wordsTotal) + '</div></div>' +
                    '<div class="p-2 border-t border-black"><div class="font-bold">Tax Amount (in words):</div><div class="font-semibold">' + escHtml(wordsTax) + '</div></div>' +
                    remarksHtml +
                    '<div class="grid grid-cols-2 border-t border-black"><div class="p-2 border-r border-black"><div class="font-bold underline">Declaration</div><p>We declare that this invoice shows the actual price of the services described and that all particulars are true and correct.</p></div><div class="p-2"><div class="font-bold underline">Company\'s Bank Details</div>' + bankLines + '</div></div>' +
                    '<div class="grid grid-cols-2 border-t border-black h-20"><div class="border-r border-black"></div><div class="p-2 text-right"><div class="font-bold">FOR ' + escHtml(tplStandard.company_name || 'CENTRE FOR SPORTS AND SCIENCE') + '</div><div class="mt-8 font-bold">Authorised Signatory</div></div></div>' +
                    '</div>';
            }

        }
        [invNo, invDate, invPaymentMode, invRef, invBilledName, invBilledAddr, invCity, invRate, invDesc, invHsn, invCgstRate, invSgstRate, invBankDetails, invRemarks].forEach(function(el){
            if (el) el.addEventListener('input', updateInvoiceTotals);
            if (el && el.tagName === 'SELECT') el.addEventListener('change', updateInvoiceTotals);
        });
        function populateTaxInvoiceModalFromPayload(p) {
            if (!p) return;
            currentInvoiceRegId = parseInt(String(p.registration_id || '0'), 10);
            currentInvoicePaymentId = parseInt(String(p.payment_id || '0'), 10);
            currentInvoiceCategory = String(p.category || '').trim().toLowerCase();
            currentInvoiceGstExempt = !!p.gst_exempt;
            var amount = p.amount_paid != null ? String(p.amount_paid) : '';
            var paymentMode = String(p.payment_mode || 'Auto-Paid').trim();
            var referenceNo = 'BILL-APT' + Date.now();
            invBilledName.value = p.full_name || '';
            var regAddr = String(p.address || '').trim();
            var regCity = String(p.city || '').trim();
            var regState = String(p.state || '').trim();
            var regPostal = String(p.postal_code || '').trim();
            if (invRemarks) invRemarks.value = p.remarks || '';
            var addrParts = [regAddr, regCity, regState].filter(function(x) { return x !== ''; });
            var fullAddr = addrParts.join(', ');
            if (regPostal) fullAddr += (fullAddr ? ' - ' : '') + regPostal;
            invBilledAddr.value = fullAddr || 'Bangalore';
            invCity.value = regCity || 'Bangalore';
            var pDate = p.payment_date ? String(p.payment_date).slice(0, 10) : '';
            if (pDate && /^\d{4}-\d{2}-\d{2}$/.test(pDate)) {
                invDate.value = pDate;
            } else {
                invDate.value = new Date().toISOString().slice(0, 10);
            }
            invNo.value = 'BILL-APT' + Date.now();
            invRef.value = referenceNo;
            var allowedPm = ['Cash', 'Online payment', 'Card', 'UPI', 'Auto-Paid', 'Other'];
            invPaymentMode.value = allowedPm.indexOf(paymentMode) >= 0 ? paymentMode : 'Auto-Paid';
            var amountStr = String(amount).replace(/,/g, '').trim();
            var amountNum = parseFloat(amountStr);
            if (isNaN(amountNum) || amountStr === 'N/A' || amountStr === '') {
                amountNum = 0;
            }
            var customDescVal = (p.description || '').trim();
            if (customDescVal === 'Physiotherapy / Strength & Conditioning Sessions') {
                customDescVal = '';
            }
            if (currentInvoiceCategory === 'intern' || currentInvoiceCategory === 'interns') {
                invDesc.value = customDescVal || tplIntern.default_description || 'Internship Program';
                invHsn.value = tplIntern.default_hsn || '9992';
                invCgstRate.value = tplIntern.default_cgst_rate || '9';
                invSgstRate.value = tplIntern.default_sgst_rate || '9';
                invBankDetails.value = tplIntern.bank_details_text || invBankDetails.value;
            } else if (['athlete', 'visitor', 'special_athlete', 'special athlete'].indexOf(currentInvoiceCategory) >= 0) {
                invDesc.value = customDescVal || (tplStandard.default_description && tplStandard.default_description !== 'Physiotherapy / Strength & Conditioning Sessions' ? tplStandard.default_description : 'Sports Science Session');
                invHsn.value = tplStandard.default_hsn || '9993';
                invCgstRate.value = currentInvoiceGstExempt ? '0' : '9'; // 18% GST (9+9) unless GST was not included
                invSgstRate.value = currentInvoiceGstExempt ? '0' : '9';
                invBankDetails.value = tplStandard.bank_details_text || invBankDetails.value;
            } else {
                invDesc.value = customDescVal || (tplStandard.default_description && tplStandard.default_description !== 'Physiotherapy / Strength & Conditioning Sessions' ? tplStandard.default_description : 'Sports Science Session');
                invHsn.value = tplStandard.default_hsn || '9993';
                invCgstRate.value = currentInvoiceGstExempt ? '0' : (tplStandard.default_cgst_rate || '5');
                invSgstRate.value = currentInvoiceGstExempt ? '0' : (tplStandard.default_sgst_rate || '5');
                invBankDetails.value = tplStandard.bank_details_text || invBankDetails.value;
            }
            // Fix: The amount paid already includes GST. Calculate backward taxable value.
            // Example: If 6490 was paid with 18% GST, taxable is 6490 / 1.18 = 5500.
            var cgstR = parseFloat(invCgstRate.value) || 0;
            var sgstR = parseFloat(invSgstRate.value) || 0;
            var totalGstPercent = cgstR + sgstR;
            var taxableValue = currentInvoiceGstExempt ? amountNum : (amountNum / (1 + (totalGstPercent / 100)));
            invRate.value = taxableValue.toFixed(2);

            updateInvoiceTotals();
        }
        function openTaxInvoiceFromPaymentComplete(p) {
            billingReloadAfterTaxClose = true;
            populateTaxInvoiceModalFromPayload(p);
            if (!currentInvoiceRegId) {
                billingReloadAfterTaxClose = false;
                refreshBillingAfterInlineClose();
                return;
            }
            invModal.classList.remove('hidden');
        }
        function closeTaxInvoiceModal() {
            invModal.classList.add('hidden');
            if (billingReloadAfterTaxClose) {
                billingReloadAfterTaxClose = false;
                refreshBillingAfterInlineClose();
            }
        }
        // Shared handlers for dynamically created buttons (e.g. in history modal)
        function handleInvoiceBtnClick(btn) {
            billingReloadAfterTaxClose = false;
            populateTaxInvoiceModalFromPayload({
                registration_id: btn.getAttribute('data-reg-id'),
                payment_id: btn.getAttribute('data-payment-id'),
                full_name: btn.getAttribute('data-name'),
                category: btn.getAttribute('data-category'),
                address: btn.getAttribute('data-address'),
                city: btn.getAttribute('data-city'),
                state: btn.getAttribute('data-state'),
                postal_code: btn.getAttribute('data-postal'),
                amount_paid: btn.getAttribute('data-amount'),
                payment_mode: btn.getAttribute('data-payment-mode') || 'Auto-Paid',
                payment_date: btn.getAttribute('data-payment-date'),
                description: btn.getAttribute('data-description') || ''
            });
            invModal.classList.remove('hidden');
        }

        function handleSendMailBtnClick(btn) {
            var regId = btn.getAttribute('data-reg-id') || '';
            var invoiceId = btn.getAttribute('data-invoice-id') || '';
            if (!regId && !invoiceId) return;
            btn.disabled = true;
            btn.textContent = 'Sending...';
            var fd = new FormData();
            if (regId) fd.set('registration_id', regId);
            if (invoiceId) fd.set('invoice_id', invoiceId);
            fetch('api_send_invoice_mail.php', { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function(r){ return r.json(); })
                .then(function(data){
                    if (!data.ok) throw new Error(data.message || 'Failed to send mail.');
                    window.location.reload();
                })
                .catch(function(e){
                    alert(e.message || 'Failed to send mail.');
                    btn.disabled = false;
                    btn.textContent = 'Send Mail';
                });
        }

        // Delegate clicks for Invoice and Mail buttons
        document.addEventListener('click', function(e) {
            var iBtn = e.target.closest('.billing-invoice-btn');
            if (iBtn) {
                handleInvoiceBtnClick(iBtn);
                return;
            }
            var mBtn = e.target.closest('.billing-send-mail-btn');
            if (mBtn) {
                handleSendMailBtnClick(mBtn);
                return;
            }
        });
        if (invGenerateBtn) {
            invGenerateBtn.addEventListener('click', function() {
                if (!currentInvoiceRegId) {
                    alert('Invalid registration selected.');
                    return;
                }
                invGenerateBtn.disabled = true;
                invGenerateBtn.textContent = 'Generating...';
                billingReloadAfterTaxClose = false;
                var fd = new FormData();
                fd.set('athlete_id', String(currentInvoiceRegId));
                fd.set('payment_id', String(currentInvoicePaymentId));
                fd.set('amount_paid', String((parseFloat(currentInvoiceTotal || 0) || 0).toFixed(2)));
                fd.set('payment_mode', invPaymentMode.value || 'Auto-Paid');
                fd.set('reference_no', invRef.value || '');
                fd.set('display_invoice_no', invNo.value || '');
                fd.set('invoice_date', invDate.value || '');
                fd.set('billed_address', ((invBilledAddr.value || '') + ', ' + (invCity.value || '')).replace(/^,\s*/, ''));
                fd.set('description', invDesc.value || 'Sports science services');
                fd.set('qty', '1');
                fd.set('rate', invRate.value || '0');
                fd.set('cgst_rate', invCgstRate.value || '0');
                fd.set('sgst_rate', invSgstRate.value || '0');
                var r = parseFloat(invRate.value) || 0;
                var cr = parseFloat(invCgstRate.value) || 0;
                var sr = parseFloat(invSgstRate.value) || 0;
                fd.set('gst_exempt', currentInvoiceGstExempt ? '1' : '0');
                fd.set('gst_rate', currentInvoiceGstExempt ? '0.00' : (cr + sr).toFixed(2));
                fd.set('cgst_amount', currentInvoiceGstExempt ? '0.00' : ((r * cr) / 100).toFixed(2));
                fd.set('sgst_amount', currentInvoiceGstExempt ? '0.00' : ((r * sr) / 100).toFixed(2));
                fetch('api_generate_completed_invoice.php', { method: 'POST', credentials: 'same-origin', body: fd })
                    .then(function(r){ return r.json(); })
                    .then(function(data){
                        if (!data.ok) throw new Error(data.message || 'Failed to generate invoice.');
                        var u = data.print_url || ('invoice_print.php?invoice_id=' + encodeURIComponent(data.invoice_id || ''));
                        invModal.classList.add('hidden');
                        var win = null;
                        try {
                            win = window.open(u, '_blank', 'noopener,noreferrer');
                        } catch (e) {}
                        if (!win) {
                            // Pop-up blocked — don't abandon this billing page (that left it in a
                            // stale state where retrying the same payment hit a dead-end "already
                            // generated" error). Reload below refreshes the row to "Invoice
                            // Generated" with a View link the user can open directly instead.
                            alert('Invoice generated. Your browser blocked the automatic preview — use the "View" link next to this payment to open it.');
                        }
                        window.location.reload();
                    })
                    .catch(function(e){
                        alert(e.message || 'Failed to generate invoice.');
                    })
                    .finally(function(){
                        invGenerateBtn.disabled = false;
                        invGenerateBtn.textContent = 'Generate Invoice';
                    });
            });
        }
        // Removed querySelectorAll for .billing-send-mail-btn, moved to delegation above
        document.getElementById('taxInvoiceCloseBtn').addEventListener('click', closeTaxInvoiceModal);
        document.getElementById('taxInvoiceBackdrop').addEventListener('click', closeTaxInvoiceModal);
        document.getElementById('taxInvoiceCancelBtn').addEventListener('click', closeTaxInvoiceModal);

        function postGeneratePaygInvoice(appointmentIds) {
            var fd = new FormData();
            appointmentIds.forEach(function(id) {
                fd.append('appointment_ids[]', String(id));
            });
            return fetch('ajax_generate_invoice.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            }).then(function(r) { return r.json(); });
        }

        window.addEventListener('message', function(ev) {
            if (!inlineBillingIframe || !inlineBillingIframe.contentWindow) return;
            if (ev.source !== inlineBillingIframe.contentWindow) return;
            try {
                if (String(ev.origin || '') !== String(window.location.origin)) return;
            } catch (e2) { return; }
            var data = ev && ev.data ? ev.data : null;
            if (!data || data.type !== 'billing_payment_completed') return;
            closeInlineBillingModalOnly();
            if (data.invoice_for_tax_modal) {
                openTaxInvoiceFromPaymentComplete(data.invoice_for_tax_modal);
            } else {
                refreshBillingAfterInlineClose();
            }
        });

        // Payment History Logic
        var historyData = <?php echo json_encode($athlete_history ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var historyModal = document.getElementById('paymentHistoryModal');
        var historyTableBody = document.getElementById('historyTableBody');
        var historyAthleteName = document.getElementById('historyAthleteName');

        function formatDate(dstr) {
            if (!dstr) return '—';
            var d = new Date(dstr);
            if (isNaN(d)) return dstr;
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        }

        // Handle clicking the athlete's name or count badge (supports main table only)
        document.addEventListener('click', function(e) {
            var hBtn = e.target.closest('.view-history-btn');
            if (!hBtn) return;
            
            e.stopPropagation();
            var key = hBtn.getAttribute('data-history-key');
            var records = historyData[key] || [];
            if (!records.length) return;

            historyAthleteName.textContent = 'Payment History: ' + (records[0].full_name || 'Athlete');
            historyTableBody.innerHTML = '';

            records.forEach(function(r) {
                var tr = document.createElement('tr');
                tr.className = 'border-b border-slate-100 hover:bg-slate-50 transition';
                
                var isGenerated = parseInt(r.is_invoice_generated || 0) === 1;
                var isMailSent = parseInt(r.is_mail_sent || 0) === 1;
                var invoiceId = String(r.generated_invoice_id || '');
                var amountRaw = String(r.amount_paid || '0');
                var amountFmt = '₹' + parseFloat(amountRaw.replace(/,/g, '') || 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
                
                var actionsHtml = '';
                if (!isGenerated) {
                    actionsHtml = '<button type="button" class="billing-invoice-btn px-2 py-1 bg-amber-100 text-amber-700 text-xs rounded border border-amber-200 hover:bg-amber-200 font-bold" ' +
                                  'data-reg-id="' + r.id + '" ' +
                                  'data-payment-id="' + r.payment_id + '" ' +
                                  'data-name="' + escHtml(r.full_name || '') + '" ' +
                                  'data-amount="' + amountRaw + '" ' +
                                  'data-payment-mode="' + escHtml(r.payment_mode || '') + '" ' +
                                  'data-category="' + escHtml(r.category || '') + '" ' +
                                  'data-address="' + escHtml(r.address || '') + '" ' +
                                  'data-city="' + escHtml(r.city || '') + '" ' +
                                  'data-state="' + escHtml(r.state || '') + '" ' +
                                  'data-postal="' + escHtml(r.postal_code || '') + '" ' +
                                  'data-payment-date="' + escHtml(r.reg_date || '') + '" ' +
                                  'data-description="' + escHtml(r.payment_description || '') + '"' +
                                  '>Invoice</button>';
                } else if (isMailSent) {
                    actionsHtml = '<div class="flex items-center justify-end gap-2"><span class="text-[10px] text-emerald-600 font-bold">SENT</span><a href="invoice_print.php?invoice_id=' + encodeURIComponent(invoiceId) + '" target="_blank" class="px-2 py-1 bg-slate-100 text-slate-700 text-xs rounded border border-slate-200 hover:bg-slate-200">View</a></div>';
                } else {
                    actionsHtml = '<div class="flex items-center justify-end gap-2"><button type="button" class="billing-send-mail-btn px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded border border-blue-200 hover:bg-blue-200" data-reg-id="' + r.id + '" data-invoice-id="' + invoiceId + '">Mail</button><a href="invoice_print.php?invoice_id=' + encodeURIComponent(invoiceId) + '" target="_blank" class="px-2 py-1 bg-slate-100 text-slate-700 text-xs rounded border border-slate-200 hover:bg-slate-200">View</a></div>';
                }

                tr.innerHTML = '<td class="py-3 pr-4 text-xs font-medium text-slate-700">' + formatDate(r.reg_date) + '</td>' +
                               '<td class="py-3 pr-4 text-xs text-green-600 font-bold">' + amountFmt + '</td>' +
                               '<td class="py-3 pr-4 text-xs text-slate-500">' + (r.payment_mode || '—') + '</td>' +
                               '<td class="py-3 text-right">' + actionsHtml + '</td>';
                historyTableBody.appendChild(tr);
            });

            historyModal.classList.remove('hidden');
        });

        var closeHistory = function() { historyModal.classList.add('hidden'); };
        document.getElementById('historyCloseBtn').addEventListener('click', closeHistory);
        document.getElementById('historyBackdrop').addEventListener('click', closeHistory);
        document.getElementById('historyCloseFooterBtn').addEventListener('click', closeHistory);

        window.changeRevenueMonth = function(offset) {
            var m = <?php echo $view_month; ?>;
            var y = <?php echo $view_year; ?>;
            var date = new Date(y, m - 1 + offset, 1);
            var url = new URL(window.location.href);
            url.searchParams.set('m', date.getMonth() + 1);
            url.searchParams.set('y', date.getFullYear());
            window.location.href = url.toString();
        };
        // Dynamic Expenditures Modal Handler
        function initExpenditures() {
            var addExpenditureModal = document.getElementById('addExpenditureModal');
            var openAddExpenditureBtn = document.getElementById('openAddExpenditureBtn');
            var closeExpenditureModal = document.getElementById('closeExpenditureModal');
            var cancelExpenditureBtn = document.getElementById('cancelExpenditureBtn');
            var expenditureForm = document.getElementById('expenditureForm');
            var itemsContainer = document.getElementById('itemsContainer');
            var addItemBtn = document.getElementById('addItemBtn');
            var expenditureError = document.getElementById('expenditureError');
            var expenditureBackdrop = document.getElementById('expenditureBackdrop');

            if (openAddExpenditureBtn && addExpenditureModal) {
                openAddExpenditureBtn.addEventListener('click', function() {
                    addExpenditureModal.classList.remove('hidden');
                    // Reset form and container to single row
                    expenditureForm.reset();
                    itemsContainer.innerHTML = `
                        <div class="item-row flex items-center gap-2">
                            <input required type="text" name="product_name[]" class="flex-1 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-xs focus:border-[#005af5] outline-none" placeholder="Product name">
                            <input required type="number" step="0.01" min="0" name="product_amount[]" class="w-24 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-xs focus:border-[#005af5] outline-none" placeholder="Amount">
                            <button type="button" class="remove-item-btn text-red-500 hover:text-red-700 text-xs font-bold px-2">✕</button>
                        </div>
                    `;
                    expenditureError.classList.add('hidden');
                    expenditureError.textContent = '';
                });
            }

            var closeExpModal = function() {
                if (addExpenditureModal) {
                    addExpenditureModal.classList.add('hidden');
                }
            };

            if (closeExpenditureModal) closeExpenditureModal.addEventListener('click', closeExpModal);
            if (cancelExpenditureBtn) cancelExpenditureBtn.addEventListener('click', closeExpModal);
            if (expenditureBackdrop) expenditureBackdrop.addEventListener('click', closeExpModal);

            if (addItemBtn && itemsContainer) {
                addItemBtn.addEventListener('click', function() {
                    var row = document.createElement('div');
                    row.className = 'item-row flex items-center gap-2 mt-2';
                    row.innerHTML = `
                        <input required type="text" name="product_name[]" class="flex-1 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-xs focus:border-[#005af5] outline-none" placeholder="Product name">
                        <input required type="number" step="0.01" min="0" name="product_amount[]" class="w-24 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-xs focus:border-[#005af5] outline-none" placeholder="Amount">
                        <button type="button" class="remove-item-btn text-red-500 hover:text-red-700 text-xs font-bold px-2">✕</button>
                    `;
                    itemsContainer.appendChild(row);
                });
            }

            if (itemsContainer) {
                itemsContainer.addEventListener('click', function(e) {
                    if (e.target.classList.contains('remove-item-btn')) {
                        var rows = itemsContainer.querySelectorAll('.item-row');
                        if (rows.length > 1) {
                            e.target.closest('.item-row').remove();
                        } else {
                            // Clear the single remaining row
                            var inputs = rows[0].querySelectorAll('input');
                            inputs.forEach(function(i) { i.value = ''; });
                        }
                    }
                });
            }

            if (expenditureForm) {
                expenditureForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    expenditureError.classList.add('hidden');
                    expenditureError.textContent = '';

                    var formData = new FormData(expenditureForm);
                    // Attach the active month and year filters
                    formData.append('m', '<?php echo $view_month; ?>');
                    formData.append('y', '<?php echo $view_year; ?>');

                    fetch('ajax_save_expenditure.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            window.location.reload();
                        } else {
                            expenditureError.textContent = data.message || 'Failed to save bill.';
                            expenditureError.classList.remove('hidden');
                        }
                    })
                    .catch(function() {
                        expenditureError.textContent = 'Error connecting to the server.';
                        expenditureError.classList.remove('hidden');
                    });
                });
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initExpenditures);
        } else {
            initExpenditures();
        }

    })();
    </script>

    <!-- Add New Expenditure/Bill Modal -->
    <div id="addExpenditureModal" class="fixed inset-0 z-[100] hidden overflow-y-auto" aria-modal="true">
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/60" id="expenditureBackdrop"></div>
            <div class="relative bg-white/95 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
                <div class="p-4 border-b border-white/50 flex justify-between items-center bg-white/50">
                    <h3 class="text-lg font-bold text-[#0a192f]">Add New Expenditure / Purchase</h3>
                    <button type="button" id="closeExpenditureModal" class="text-slate-500 hover:text-[#005af5] p-1 rounded font-bold">✕</button>
                </div>
                <form id="expenditureForm" class="p-6 space-y-4">
                    <div>
                        <label class="block text-sm font-bold text-[#4b5563] mb-1 uppercase tracking-wide text-[0.7rem]">Bill Name / Description</label>
                        <input required type="text" id="expBillName" name="bill_name" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-[#0a192f] text-sm focus:border-[#005af5] outline-none" placeholder="e.g. Office Supplies June">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-[#4b5563] mb-2 uppercase tracking-wide text-[0.7rem]">Products purchased</label>
                        <div id="itemsContainer" class="space-y-3 max-h-[200px] overflow-y-auto pr-1 font-sans">
                            <div class="item-row flex items-center gap-2">
                                <input required type="text" name="product_name[]" class="flex-1 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-xs focus:border-[#005af5] outline-none" placeholder="Product name">
                                <input required type="number" step="0.01" min="0" name="product_amount[]" class="w-24 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-[#0a192f] text-xs focus:border-[#005af5] outline-none" placeholder="Amount">
                                <button type="button" class="remove-item-btn text-red-500 hover:text-red-700 text-xs font-bold px-2">✕</button>
                            </div>
                        </div>
                        <button type="button" id="addItemBtn" class="mt-2 text-xs font-bold text-[#005af5] hover:underline flex items-center gap-1">
                            ➕ Add Product
                        </button>
                    </div>
                    
                    <div id="expenditureError" class="hidden p-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-xs font-semibold text-center"></div>

                    <div class="mt-6 flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" id="cancelExpenditureBtn" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 text-xs font-bold hover:bg-slate-50 transition">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#005af5] text-white text-xs font-bold hover:bg-blue-600 transition">Save Bill</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
</html>
<?php
// Close the database connection at the very end.
if (isset($conn) && $conn instanceof mysqli) {
    try { @$conn->close(); } catch (Throwable $e) {}
}
?>


