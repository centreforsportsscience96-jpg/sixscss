<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/includes/payroll_calc.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$active_role = rbac_session_effective_role();
$payroll_allowed = rbac_user_is_admin_equivalent($active_role) || in_array($active_role, ['Super Admin', 'Director'], true);
if (!$payroll_allowed) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error)
    die("Database connection failed.");
$conn->query("SET time_zone = '+05:30'");

payroll_ensure_tables($conn);

$month_str = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m');
$month_start = $month_str . '-01';
$month_end = date('Y-m-t', strtotime($month_start));
$month_label = date('F Y', strtotime($month_start));
$employee_filter = (int) ($_GET['employee_id'] ?? 0);

$isPublished = payroll_is_month_published($conn, $month_str);

$prev_month = date('Y-m', strtotime($month_str . '-01 -1 month'));
$next_month = date('Y-m', strtotime($month_str . '-01 +1 month'));

$staff = [];
if ($isPublished) {
    $sql = "SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS name, u.role,
        COALESCE(sms.monthly_salary, 0) AS monthly_salary
        FROM users u
        LEFT JOIN user_profiles up ON up.user_id = u.id
        LEFT JOIN staff_monthly_salary sms ON (sms.user_id = u.id AND sms.salary_month = '$month_str')
        WHERE u.role IN ('Admin','Frontdesk','Specialist','Department Head','IT Support','Super Admin','Director','Centre Head')";
    if ($employee_filter > 0) {
        $sql .= " AND u.id = " . $employee_filter;
    }
    $sql .= " ORDER BY FIELD(u.role,'Super Admin','Director','IT Support','Admin','Department Head','Frontdesk','Centre Head','Specialist'), name";
    $sRes = $conn->query($sql);
    while ($r = $sRes->fetch_assoc())
        $staff[] = $r;
}

// Full staff list for the filter dropdown (independent of publish status, so the dropdown always works)
$allStaff = [];
$asRes = $conn->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS name, u.role
    FROM users u LEFT JOIN user_profiles up ON up.user_id = u.id
    WHERE u.role IN ('Admin','Frontdesk','Specialist','Department Head','IT Support','Super Admin','Director','Centre Head')
    ORDER BY name");
while ($r = $asRes->fetch_assoc())
    $allStaff[] = $r;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll – Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
    </style>
</head>

<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php $nav_active = 'payroll';
    include 'includes/admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative p-6 flex flex-col md:flex-row md:items-center justify-between gap-4" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Payroll</h1>
                    <p class="text-slate-500 text-sm mt-1">View staff payslips once payroll is published by IT.</p>
                </div>
            </div>
            <a href="admin_dashboard.php" class="px-5 py-3 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-2xl font-bold text-[10px] uppercase tracking-widest shadow-sm transition-all">&larr; Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto px-6 pb-6">

            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="flex items-center gap-2 bg-white/80 border border-slate-200 rounded-2xl px-4 py-2.5 shadow-sm">
                    <a href="?month=<?php echo $prev_month; ?><?php echo $employee_filter ? '&employee_id=' . $employee_filter : ''; ?>" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 transition">&larr;</a>
                    <form method="GET" class="flex items-center gap-2">
                        <?php if ($employee_filter): ?><input type="hidden" name="employee_id" value="<?php echo $employee_filter; ?>"><?php endif; ?>
                        <input type="month" name="month" value="<?php echo htmlspecialchars($month_str); ?>"
                            onchange="this.form.submit()"
                            class="border-none bg-transparent font-black text-sm text-[#0a192f] focus:ring-0 cursor-pointer">
                    </form>
                    <a href="?month=<?php echo $next_month; ?><?php echo $employee_filter ? '&employee_id=' . $employee_filter : ''; ?>" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 transition">&rarr;</a>
                </div>

                <form method="GET" class="flex items-center gap-2 bg-white/80 border border-slate-200 rounded-2xl px-4 py-2 shadow-sm">
                    <input type="hidden" name="month" value="<?php echo htmlspecialchars($month_str); ?>">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest" for="employeeFilter">Employee</label>
                    <select id="employeeFilter" name="employee_id" onchange="this.form.submit()"
                        class="bg-transparent border-none text-xs font-bold text-[#0a192f] focus:ring-0 cursor-pointer max-w-[220px]">
                        <option value="0">All staff</option>
                        <?php foreach ($allStaff as $as): ?>
                            <option value="<?php echo (int) $as['id']; ?>" <?php echo $employee_filter === (int) $as['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($as['name']); ?> — <?php echo htmlspecialchars($as['role']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest px-4 py-2.5 rounded-2xl border shadow-sm <?php echo $isPublished ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200'; ?>">
                    <span class="w-2 h-2 rounded-full <?php echo $isPublished ? 'bg-emerald-500' : 'bg-amber-500'; ?>"></span>
                    <?php echo $isPublished ? 'Published' : 'Payroll yet to be published'; ?>
                </div>
            </div>

            <?php if (!$isPublished): ?>
                <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-3xl shadow-xl overflow-hidden p-12 text-center">
                    <div class="text-4xl mb-3">🔒</div>
                    <h2 class="text-lg font-black text-[#0a192f] mb-2">Payroll yet to be published</h2>
                    <p class="text-sm text-slate-500 max-w-md mx-auto">Payslips for <strong><?php echo htmlspecialchars($month_label); ?></strong> haven't been published by IT yet. Check back once the month has ended and IT finalises payroll.</p>
                </div>
            <?php else: ?>
                <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-3xl shadow-xl overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-black text-[#0a192f]">Payslips</h2>
                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mt-1"><?php echo strtoupper($month_label); ?></p>
                        </div>
                        <div class="text-xs text-slate-500 font-semibold bg-slate-50 border border-slate-100 rounded-xl px-4 py-2">
                            <?php echo count($staff); ?> staff member<?php echo count($staff) === 1 ? '' : 's'; ?>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="bg-slate-50/70 border-b border-slate-100 text-[9px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="px-5 py-3">Staff</th>
                                    <th class="px-4 py-3 text-center">Basic Pay (₹)</th>
                                    <th class="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                <?php if (empty($staff)): ?>
                                    <tr><td colspan="3" class="px-5 py-10 text-center text-slate-400 text-sm">No staff found for this filter.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($staff as $s): ?>
                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                        <td class="px-5 py-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-slate-100 to-slate-200 flex items-center justify-center text-slate-500 font-black text-xs uppercase">
                                                    <?php echo strtoupper(substr($s['name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <div class="font-bold text-[#0a192f] text-xs uppercase tracking-tight"><?php echo htmlspecialchars($s['name']); ?></div>
                                                    <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($s['role']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 text-center text-xs font-bold text-slate-600">
                                            <?php echo $s['monthly_salary'] > 0 ? '₹' . number_format((float) $s['monthly_salary'], 2) : '—'; ?>
                                        </td>
                                        <td class="px-4 py-4 text-right">
                                            <a href="it_payslip.php?user_id=<?php echo (int) $s['id']; ?>&month=<?php echo urlencode($month_str); ?>"
                                                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest shadow-sm transition-all">
                                                View Payslip
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>

</html>
<?php if (isset($conn)) $conn->close(); ?>
