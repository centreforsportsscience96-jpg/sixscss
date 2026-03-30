<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_has_centre_head_dashboard()) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);

$rows = [];
$q = $conn->query(
    "SELECT c.*, COALESCE(u.full_name, u.username) AS applicant_name, u.role AS applicant_role,
            COALESCE(rv.full_name, rv.username) AS reviewed_by_name
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     LEFT JOIN users rv ON rv.id = c.reviewed_by
     ORDER BY c.created_at DESC
     LIMIT 200"
);
if ($q) {
    while ($r = $q->fetch_assoc()) {
        $rows[] = $r;
    }
}
$conn->close();

$nav_active = 'leave_requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave requests — Centre Head</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-[#0b1120] text-slate-100 antialiased flex h-screen min-h-0 overflow-hidden">
    <?php include __DIR__ . '/includes/centre_head_context_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 min-h-0 overflow-y-auto relative">
        <div class="fixed inset-0 bg-[radial-gradient(ellipse_at_top,_#1e293b_0%,_#0b1120_55%)] pointer-events-none"></div>
        <div class="relative z-10 max-w-7xl mx-auto px-4 py-8 w-full">
            <div class="flex items-start gap-3 mb-8">
                <button type="button" id="mobile-menu-btn" class="md:hidden shrink-0 p-2 rounded-xl text-slate-400 hover:bg-slate-800 border border-slate-700" aria-label="Open menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-cyan-400/90 mb-1">Operations</p>
                    <h1 class="text-2xl font-black text-white">Leave requests</h1>
                    <p class="text-slate-400 text-sm mt-1">Applications from staff (EL / SL / UPL). Super Admin approves or rejects; approved leave appears on the clinic scheduler.</p>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-700 bg-slate-900/50 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-bold uppercase tracking-wider text-slate-500 border-b border-slate-800 bg-slate-950/50">
                                <th class="px-3 py-3">Applicant</th>
                                <th class="px-3 py-3">Role</th>
                                <th class="px-3 py-3">Type</th>
                                <th class="px-3 py-3">From</th>
                                <th class="px-3 py-3">To</th>
                                <th class="px-3 py-3">Days</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Submitted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $R): ?>
                            <?php
                            $st = strtolower((string) ($R['status'] ?? ''));
                            $stCls = 'text-slate-300';
                            if ($st === 'approved') {
                                $stCls = 'text-emerald-400 font-semibold';
                            } elseif ($st === 'rejected') {
                                $stCls = 'text-rose-400';
                            } elseif ($st === 'pending') {
                                $stCls = 'text-amber-300';
                            }
                            ?>
                            <tr class="border-b border-slate-800/80 hover:bg-slate-800/30">
                                <td class="px-3 py-2 text-white font-medium"><?php echo htmlspecialchars((string) ($R['applicant_name'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-400"><?php echo htmlspecialchars((string) ($R['applicant_role'] ?? '')); ?></td>
                                <td class="px-3 py-2"><?php echo htmlspecialchars((string) ($R['leave_type'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-400"><?php echo htmlspecialchars((string) ($R['start_date'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-400"><?php echo htmlspecialchars((string) ($R['end_date'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-400"><?php echo (int) ($R['no_of_days'] ?? 0); ?></td>
                                <td class="px-3 py-2 <?php echo $stCls; ?>"><?php echo htmlspecialchars((string) ($R['status'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-slate-500 text-xs"><?php echo htmlspecialchars((string) ($R['created_at'] ?? '')); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rows)): ?>
                            <tr><td colspan="8" class="px-3 py-10 text-center text-slate-500">No leave applications yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-center text-slate-600 text-xs mt-8 pb-6">
                <a href="centre_head_dashboard.php" class="underline hover:text-slate-400">Back to dashboard</a>
            </p>
        </div>
    </main>
</body>
</html>
