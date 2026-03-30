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
$conn->close();

$nav_active = 'promotions';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Promotions — Centre Head</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-[#0b1120] text-slate-100 antialiased flex h-screen min-h-0 overflow-hidden">
    <?php include __DIR__ . '/includes/centre_head_context_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 min-h-0 overflow-y-auto relative">
        <div class="fixed inset-0 bg-[radial-gradient(ellipse_at_top,_#1e293b_0%,_#0b1120_55%)] pointer-events-none"></div>
        <div class="relative z-10 max-w-3xl mx-auto px-4 py-8 w-full">
            <div class="flex items-start gap-3 mb-8">
                <button type="button" id="mobile-menu-btn" class="md:hidden shrink-0 p-2 rounded-xl text-slate-400 hover:bg-slate-800 border border-slate-700" aria-label="Open menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-cyan-400/90 mb-1">Operations</p>
                    <h1 class="text-2xl font-black text-white">Promotions manager</h1>
                    <p class="text-slate-400 text-sm mt-1">Draft a campaign, then submit it for management approval.</p>
                </div>
            </div>

            <section class="rounded-2xl border border-slate-700 bg-slate-900/50 p-5 mb-8">
                <form id="promoForm" class="grid grid-cols-1 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Title</label>
                        <input name="title" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="Campaign title">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Description</label>
                        <textarea name="description" rows="3" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="Details"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 mb-1">Target audience</label>
                        <input name="target_audience" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-sm" placeholder="e.g. Athletes, corporate">
                    </div>
                    <div>
                        <button type="submit" class="w-full px-4 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-sm">Submit to management for approval</button>
                    </div>
                </form>
                <div id="promoMsg" class="mt-3 text-sm hidden"></div>
            </section>

            <?php if (!empty($recent_promotions)): ?>
            <section class="rounded-2xl border border-slate-700 bg-slate-900/50 p-5">
                <h2 class="text-xs font-bold uppercase text-slate-500 mb-3">Recent</h2>
                <ul class="text-sm space-y-2">
                    <?php foreach ($recent_promotions as $p): ?>
                    <li class="text-slate-400"><?php echo htmlspecialchars((string) ($p['title'] ?? '')); ?> — <span class="text-cyan-400"><?php echo htmlspecialchars((string) ($p['status'] ?? '')); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <p class="text-center text-slate-600 text-xs mt-8 pb-6">
                <a href="centre_head_dashboard.php" class="underline hover:text-slate-400">Back to dashboard</a>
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
                msg.classList.remove('hidden', 'text-red-400', 'text-emerald-400');
                msg.classList.add(d.ok ? 'text-emerald-400' : 'text-red-400');
                msg.textContent = d.message || '';
                if (d.ok) pf.reset();
            });
        });
    })();
    </script>
</body>
</html>
