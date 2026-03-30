<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !in_array(($_SESSION['role'] ?? ''), ['Super Admin', 'Director'], true)) {
    header("Location: login.html");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Branches - Super Admin | I Lit My Sport</title>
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
    <?php $nav_active = 'branches'; include __DIR__ . '/includes/super_admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Geographic Nodes';
        $it_header_subtitle = 'Management of physical infrastructure and branch operations.';
        $it_header_extra = '<a href="' . ((($_SESSION['role'] ?? '') === 'Director') ? 'director_dashboard.php' : 'super_admin_dashboard.php') . '" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-20 text-center shadow-xl shadow-slate-200/50">
                <div class="w-20 h-20 bg-slate-50 rounded-3xl flex items-center justify-center mx-auto mb-6 text-slate-300 border border-slate-100">
                    <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                </div>
                <h2 class="text-xl font-black text-[#0a192f] mb-2">Branches Registry Coming Soon</h2>
                <p class="text-slate-400 text-sm max-w-sm mx-auto">The branch management module is undergoing diagnostic calibration. Regional node tracking will be available shortly.</p>
            </div>
        </div>
    </main>
</body>
</html>
