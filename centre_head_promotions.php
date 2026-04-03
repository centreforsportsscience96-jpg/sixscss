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
$conn->query("CREATE TABLE IF NOT EXISTS promotions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_by INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    target_audience VARCHAR(200) NULL,
    status ENUM('Draft', 'Pending Management Approval', 'Approved', 'Rejected') NOT NULL DEFAULT 'Draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_promo_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$recent_promotions = [];
$rp = $conn->query('SELECT id, title, status, created_at FROM promotions ORDER BY created_at DESC LIMIT 12');
if ($rp) {
    while ($row = $rp->fetch_assoc()) {
        $recent_promotions[] = $row;
    }
}
$nav_active = 'promotions';

$user_id = (int) ($_SESSION['user_id'] ?? 0);

// Quick notification count for bell badge
$_notif_promo = 0;
$_nq_p = $conn->query("SELECT COUNT(*) AS c FROM promotions WHERE LOWER(TRIM(status)) IN ('pending management approval','draft')");
if ($_nq_p && ($_npr = $_nq_p->fetch_assoc())) {
    $_notif_promo = (int) ($_npr['c'] ?? 0);
}

require_once __DIR__ . '/includes/dashboard_notification_ack.php';
$ack_promo_page = dashboard_notification_ack_get($conn, $user_id, 'centre_head_promo');
$_notif_promo_badge = $_notif_promo > 0 && ($ack_promo_page === null || $_notif_promo > (int) ($ack_promo_page['n'] ?? -1));

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Promotions — Centre Head</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Inter', system-ui, sans-serif; background: #f1f5f9; }
        .page-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 24px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
        }
        .dash-input {
            width: 100%;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 9px 14px;
            font-size: 14px;
            color: #334155;
            outline: none;
            transition: border-color 0.15s;
        }
        .dash-input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.1); }
        .field-label { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.1em; margin-bottom: 6px; }
    </style>
</head>
<body class="antialiased flex h-screen min-h-0 overflow-hidden">
    <?php include __DIR__ . '/includes/centre_head_context_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 min-h-0 overflow-y-auto" style="background:#f1f5f9;">
        <div class="max-w-2xl mx-auto px-4 md:px-8 py-8 w-full">

            <!-- Header -->
            <header class="flex items-start gap-3 mb-8 pb-6 border-b border-slate-200">
                <button type="button" id="mobile-menu-btn" class="md:hidden shrink-0 p-2 rounded-xl text-slate-500 hover:bg-slate-100 border border-slate-200" aria-label="Open menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-1">Operations</p>
                    <h1 class="text-2xl font-black text-slate-800">Promotions Manager</h1>
                    <p class="text-slate-500 text-sm mt-1">Draft a campaign, then submit it for management approval.</p>
                </div>
                <!-- Notification Bell -->
                <div class="relative flex-shrink-0" id="notifWrapper">
                    <button id="notifBtn" type="button"
                        class="relative w-10 h-10 flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 shadow-sm transition-colors"
                        aria-label="Notifications">
                        <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <?php if ($_notif_promo_badge): ?>
                        <span id="ch-sub-notif-badge" class="absolute -top-1 -right-1 w-5 h-5 flex items-center justify-center rounded-full bg-red-500 text-white text-[10px] font-black shadow">
                            <?php echo min($_notif_promo, 9); ?>
                        </span>
                        <?php endif; ?>
                    </button>
                    <!-- Dropdown -->
                    <div id="notifPanel" class="absolute right-0 mt-2 w-72 bg-white border border-slate-200 rounded-2xl shadow-xl z-50 hidden" style="top:100%;">
                        <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                            <p class="text-sm font-bold text-slate-800">Promotions</p>
                            <?php if ($_notif_promo > 0): ?>
                            <span class="text-xs font-bold bg-amber-100 text-amber-600 px-2 py-0.5 rounded-full"><?php echo $_notif_promo; ?> pending</span>
                            <?php else: ?>
                            <span class="text-xs text-slate-400">All clear</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($_notif_promo > 0): ?>
                        <div class="px-4 py-3">
                            <p class="text-sm text-slate-700 font-medium"><?php echo $_notif_promo; ?> campaign<?php echo $_notif_promo > 1 ? 's' : ''; ?> need attention (draft or pending approval).</p>
                        </div>
                        <?php else: ?>
                        <div class="px-4 py-5 text-center">
                            <span class="text-2xl block mb-1">✅</span>
                            <p class="text-sm text-slate-400">No campaigns need attention</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </header>

            <!-- New Campaign Form -->
            <div class="page-card mb-6">
                <h2 class="text-sm font-bold text-slate-700 mb-5">New Campaign</h2>
                <form id="promoForm" class="grid grid-cols-1 gap-5">
                    <div>
                        <label class="field-label">Title</label>
                        <input name="title" required class="dash-input" placeholder="Campaign title">
                    </div>
                    <div>
                        <label class="field-label">Description</label>
                        <textarea name="description" rows="3" class="dash-input" placeholder="Details about the campaign"></textarea>
                    </div>
                    <div>
                        <label class="field-label">Target Audience</label>
                        <input name="target_audience" class="dash-input" placeholder="e.g. Athletes, corporate">
                    </div>
                    <div>
                        <button type="submit"
                            class="w-full px-4 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm shadow-sm transition-colors">
                            Submit to Management for Approval
                        </button>
                    </div>
                </form>
                <div id="promoMsg" class="mt-3 text-sm hidden"></div>
            </div>

            <!-- Recent Campaigns -->
            <?php if (!empty($recent_promotions)): ?>
            <div class="page-card">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Recent Campaigns</h2>
                <ul class="divide-y divide-slate-100">
                    <?php foreach ($recent_promotions as $p): ?>
                    <?php
                        $pst = strtolower((string)($p['status'] ?? ''));
                        $badge = 'bg-slate-100 text-slate-500';
                        if ($pst === 'approved')   $badge = 'bg-green-100 text-green-700';
                        elseif ($pst === 'rejected') $badge = 'bg-red-100 text-red-600';
                        elseif (str_contains($pst,'pending')) $badge = 'bg-amber-100 text-amber-700';
                        elseif ($pst === 'draft')   $badge = 'bg-slate-100 text-slate-500';
                    ?>
                    <li class="flex items-center justify-between gap-3 py-3">
                        <span class="text-sm font-semibold text-slate-700"><?php echo htmlspecialchars((string)($p['title'] ?? '')); ?></span>
                        <span class="text-xs font-bold px-2.5 py-1 rounded-full <?php echo $badge; ?>"><?php echo htmlspecialchars((string)($p['status'] ?? '')); ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <p class="text-center text-slate-400 text-xs mt-8 pb-6">
                <a href="centre_head_dashboard.php" class="underline hover:text-blue-600 transition-colors">← Back to dashboard</a>
            </p>
        </div>
    </main>
    <script>
    (function() {
        var pf = document.getElementById('promoForm');
        if (!pf) return;
        pf.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(pf);
            var msg = document.getElementById('promoMsg');
            fetch('ajax_submit_promotion.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    title: fd.get('title'),
                    description: fd.get('description'),
                    target_audience: fd.get('target_audience')
                }),
                credentials: 'same-origin'
            }).then(function(r) { return r.json(); }).then(function(d) {
                msg.classList.remove('hidden', 'text-red-500', 'text-green-600');
                msg.classList.add(d.ok ? 'text-green-600' : 'text-red-500');
                msg.textContent = d.message || '';
                if (d.ok) pf.reset();
            });
        });
    })();
    </script>
    <script>
    // Notification bell toggle
    (function() {
        var btn   = document.getElementById('notifBtn');
        var panel = document.getElementById('notifPanel');
        if (!btn || !panel) return;
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var wasHidden = panel.classList.contains('hidden');
            panel.classList.toggle('hidden');
            if (wasHidden && !panel.classList.contains('hidden')) {
                fetch('api_ack_dashboard_notifications.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'context=centre_head_promo'
                }).then(function() {
                    var b = document.getElementById('ch-sub-notif-badge');
                    if (b) b.classList.add('hidden');
                }).catch(function() {});
            }
        });
        document.addEventListener('click', function(e) {
            if (!panel.contains(e.target) && e.target !== btn) panel.classList.add('hidden');
        });
    })();
    </script>
</body>
</html>
