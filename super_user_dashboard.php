<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$role = trim((string) ($_SESSION['role'] ?? ''));
if ($role !== 'Super User') {
    header('Location: login.html');
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$display_name = trim((string) ($_SESSION['login_username'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Super User | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
            }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen flex flex-col">
    <header class="border-b border-white/60 bg-white/70 backdrop-blur-xl">
        <div class="max-w-7xl mx-auto px-6 py-4 flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-[0.65rem] font-bold text-slate-400 uppercase tracking-widest">Sports Science Engine</p>
                <h1 class="text-xl md:text-2xl font-black text-[#0a192f] tracking-tight">Super User</h1>
            </div>
            <div class="flex items-center gap-3">
                <?php if ($display_name !== ''): ?>
                <span class="text-sm text-slate-600 hidden sm:inline"><?php echo htmlspecialchars($display_name); ?></span>
                <?php endif; ?>
                <a href="login.html" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold uppercase tracking-widest hover:bg-slate-50 transition-colors">Logout</a>
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-6 py-10">
        <div class="bg-white/90 backdrop-blur-xl border border-white/60 rounded-[2rem] shadow-sm p-8 md:p-12">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-100/80 text-amber-900 text-xs font-bold uppercase tracking-wider mb-4">Workspace</div>
            <h2 class="text-2xl md:text-3xl font-black text-[#0a192f] mb-3">Welcome</h2>
            <p class="text-slate-600 text-base leading-relaxed max-w-2xl mb-8">
                Open other role dashboards in a supervised session. Your account stays <strong>Super User</strong>; actions use your user id and normal permissions where the app requires them.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 max-w-none">
                <a href="super_user_open_dashboard.php?target=admin"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-[#005af5]/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🛡️</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-[#005af5] transition-colors">Admin / Frontdesk</div>
                        <div class="text-sm text-slate-500 mt-1">Management dashboard, scheduler, billing, interns, and front desk tools.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-[#005af5] mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=director"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-indigo-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🏛️</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-indigo-600 transition-colors">Director</div>
                        <div class="text-sm text-slate-500 mt-1">Executive oversight: staff attendance, interns, departments, revenue, scheduler.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-indigo-600 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=superadmin"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-purple-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">⚡</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-purple-600 transition-colors">Super Admin</div>
                        <div class="text-sm text-slate-500 mt-1">Users &amp; access, staff attendance, interns, departments, IT accounts.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-purple-600 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=it"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-cyan-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">💻</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-cyan-700 transition-colors">IT Support</div>
                        <div class="text-sm text-slate-500 mt-1">IT control panel, onboarding, attendance registry, billing tools, and system logs.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-cyan-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=specialist"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-emerald-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🩺</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-emerald-700 transition-colors">Specialist</div>
                        <div class="text-sm text-slate-500 mt-1">Specialist workspace with sessions, reports, schedule, and attendance.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-emerald-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=hod"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-orange-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🏷️</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-orange-700 transition-colors">Department HOD</div>
                        <div class="text-sm text-slate-500 mt-1">Open any department HOD dashboard view in Specialist context.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-orange-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=centre_head"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-violet-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🏢</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-violet-700 transition-colors">Centre Head</div>
                        <div class="text-sm text-slate-500 mt-1">Centre Head dashboard with scheduler, leave requests, promotions, and cross-department oversight.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-violet-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=athlete"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-teal-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🏃</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-teal-700 transition-colors">Athlete</div>
                        <div class="text-sm text-slate-500 mt-1">Instantly open a Super User-owned athlete account with full athlete dashboard access.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-teal-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=visitor"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-lime-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🧭</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-lime-700 transition-colors">Visitor</div>
                        <div class="text-sm text-slate-500 mt-1">Instantly open a Super User-owned visitor account with full visitor dashboard access.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-lime-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=intern"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-rose-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">🎓</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-rose-700 transition-colors">Intern</div>
                        <div class="text-sm text-slate-500 mt-1">Instantly open a Super User-owned intern account with full intern dashboard access.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-rose-700 mt-auto">Open →</span>
                </a>
                <a href="super_user_open_dashboard.php?target=accountant"
                   class="group flex flex-col items-start gap-3 p-6 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-emerald-500/40 hover:shadow-md transition text-left">
                    <span class="text-2xl">💰</span>
                    <div>
                        <div class="font-bold text-[#0a192f] text-lg group-hover:text-emerald-600 transition-colors">Accountant</div>
                        <div class="text-sm text-slate-500 mt-1">Open Accountant dashboard to view all completed payments with month filters.</div>
                    </div>
                    <span class="text-xs font-bold uppercase tracking-widest text-emerald-600 mt-auto">Open →</span>
                </a>
            </div>
        </div>
    </main>
</body>
</html>
