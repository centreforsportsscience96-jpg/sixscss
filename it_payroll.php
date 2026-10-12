<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');
rbac_require_it_console_access();

$currentUser = strtolower(trim((string) ($_SESSION['login_username'] ?? '')));
if (!in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true)) {
    header('Location: login.html');
    exit;
}

require_once __DIR__ . '/includes/payroll_calc.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
    die("Database connection failed.");
$conn->query("SET time_zone = '+05:30'");

$month_str = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m');
$month_start = $month_str . '-01';
$month_end = date('Y-m-t', strtotime($month_start));
$calc_end = min($month_end, date('Y-m-d'));
$month_label = date('F Y', strtotime($month_start));

$holidays = payroll_get_month_holidays($conn, $month_start, $month_end);
$totalWorkingDays = payroll_count_calendar_days($month_start, $calc_end);

$staff = [];
$sRes = $conn->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS name, u.role,
    COALESCE(sms.monthly_salary, 0) AS monthly_salary
    FROM users u
    LEFT JOIN user_profiles up ON up.user_id = u.id
    LEFT JOIN staff_monthly_salary sms ON (sms.user_id = u.id AND sms.salary_month = '$month_str')
    WHERE u.role IN ('Admin','Frontdesk','Specialist','Department Head','IT Support','Super Admin','Director','Centre Head')
    ORDER BY FIELD(u.role,'Super Admin','Director','IT Support','Admin','Department Head','Frontdesk','Centre Head','Specialist'), name");
while ($r = $sRes->fetch_assoc())
    $staff[] = $r;

foreach ($staff as &$s) {
    $calc = payroll_calc_user($conn, (int) $s['id'], $month_start, $calc_end, $holidays, $totalWorkingDays, (float) $s['monthly_salary']);
    $s = array_merge($s, $calc);
}
unset($s);

$prev_month = date('Y-m', strtotime($month_str . '-01 -1 month'));
$next_month = date('Y-m', strtotime($month_str . '-01 +1 month'));

payroll_ensure_tables($conn);
$isPublished = payroll_is_month_published($conn, $month_str);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll – IT Control</title>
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

    <?php $it_nav_active = 'payroll';
    include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Payroll';
        $it_header_subtitle = 'Generate and manage staff payslips with auto-calculated attendance deductions.';
        $it_header_extra = '<a href="it_salary_management.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">Salary Report</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6">

            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="flex items-center gap-2 bg-white/80 border border-slate-200 rounded-2xl px-4 py-2.5 shadow-sm">
                    <a href="?month=<?php echo $prev_month; ?>" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 transition">&larr;</a>
                    <form method="GET" class="flex items-center gap-2">
                        <input type="month" name="month" value="<?php echo htmlspecialchars($month_str); ?>"
                            onchange="this.form.submit()"
                            class="border-none bg-transparent font-black text-sm text-[#0a192f] focus:ring-0 cursor-pointer">
                    </form>
                    <a href="?month=<?php echo $next_month; ?>" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 transition">&rarr;</a>
                </div>
                <div class="text-xs text-slate-500 font-semibold bg-slate-50 border border-slate-100 rounded-xl px-4 py-2">
                    <?php echo count($staff); ?> staff members
                </div>

                <div id="publishStatusBadge" class="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest px-4 py-2.5 rounded-2xl border shadow-sm <?php echo $isPublished ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200'; ?>">
                    <span class="w-2 h-2 rounded-full <?php echo $isPublished ? 'bg-emerald-500' : 'bg-amber-500'; ?>"></span>
                    <span id="publishStatusText"><?php echo $isPublished ? 'Published to Admin Dashboard' : 'Not Published'; ?></span>
                </div>
                <button type="button" id="btnTogglePublish"
                    class="flex items-center gap-2 text-xs font-bold px-4 py-2.5 rounded-2xl shadow-sm transition border <?php echo $isPublished ? 'bg-red-50 hover:bg-red-100 text-red-700 border-red-200' : 'bg-blue-600 hover:bg-blue-700 text-white border-blue-600'; ?>"
                    data-published="<?php echo $isPublished ? '1' : '0'; ?>">
                    <?php echo $isPublished ? 'Unpublish' : 'Publish to Admin'; ?>
                </button>
            </div>

            <div class="mb-6 p-4 bg-slate-50 border border-slate-100 rounded-2xl text-xs text-slate-600 font-semibold leading-relaxed">
                <?php echo $isPublished
                    ? 'This month is <strong class="text-emerald-700">published</strong> — Admin dashboard users can now view every staff payslip for ' . htmlspecialchars($month_label) . '.'
                    : 'This month is <strong class="text-amber-700">not published yet</strong>. Publish once the month has ended and payroll is finalised, so Admin dashboard users can view payslips for ' . htmlspecialchars($month_label) . '.'; ?>
            </div>

            <div class="bg-white/90 backdrop-blur-xl border border-white/50 rounded-3xl shadow-xl overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h2 class="text-lg font-black text-[#0a192f]">Payslips</h2>
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mt-1"><?php echo strtoupper($month_label); ?></p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="bg-slate-50/70 border-b border-slate-100 text-[9px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="px-5 py-3">Staff</th>
                                <th class="px-4 py-3 text-center">Basic Pay (₹)</th>
                                <th class="px-4 py-3 text-center">Present</th>
                                <th class="px-4 py-3 text-center">Deduction Days</th>
                                <th class="px-4 py-3 text-center">Deduction (₹)</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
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
                                    <td class="px-4 py-4 text-center">
                                        <span class="inline-flex items-center px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-[10px] font-black"><?php echo $s['present_days']; ?> d</span>
                                    </td>
                                    <td class="px-4 py-4 text-center text-xs font-bold text-slate-500"><?php echo $s['deduction_days']; ?> d</td>
                                    <td class="px-4 py-4 text-center">
                                        <?php if ($s['deduction'] > 0): ?>
                                            <span class="text-red-600 font-black text-xs">-₹<?php echo number_format($s['deduction'], 2); ?></span>
                                        <?php else: ?>
                                            <span class="text-slate-300 text-xs">—</span>
                                        <?php endif; ?>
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

            <div class="mt-6 p-5 bg-blue-50 border border-blue-100 rounded-2xl text-xs text-blue-800 font-semibold leading-relaxed">
                <strong>Note:</strong> Set Basic Pay for each staff member in <a href="it_salary_management.php" class="underline">Salary Management</a> before generating a payslip. Leave deductions here are calculated automatically from the Attendance Registry and approved leave applications.
            </div>
        </div>
    </main>

    <div id="toast" class="fixed bottom-6 right-6 z-50 hidden px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all"></div>

    <script>
        var MONTH = '<?php echo $month_str; ?>';

        function showToast(msg, ok) {
            var t = document.getElementById('toast');
            t.textContent = msg;
            t.className = 'fixed bottom-6 right-6 z-50 px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all ' +
                (ok ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-red-50 text-red-700 border-red-200');
            t.classList.remove('hidden');
            setTimeout(function () { t.classList.add('hidden'); }, 2500);
        }

        document.getElementById('btnTogglePublish').addEventListener('click', function () {
            var btn = this;
            var isPublished = btn.getAttribute('data-published') === '1';
            var action = isPublished ? 'unpublish_month' : 'publish_month';
            if (!isPublished && !confirm('Publish payroll for this month? All employee payslips will become visible on the Admin dashboard.')) return;
            if (isPublished && !confirm('Unpublish payroll for this month? Payslips will be hidden from the Admin dashboard again.')) return;

            btn.disabled = true;
            var fd = new FormData();
            fd.append('action', action);
            fd.append('salary_month', MONTH);
            fetch('ajax_payslip_admin.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    btn.disabled = false;
                    if (d.ok) {
                        showToast(isPublished ? 'Payroll unpublished' : 'Payroll published', true);
                        setTimeout(function () { window.location.reload(); }, 600);
                    } else {
                        showToast('Failed to update publish status', false);
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    showToast('Network error', false);
                });
        });
    </script>
</body>

</html>
