<?php
/**
 * Shared Intern Navigation & Header (Athlete Style).
 * Include this at the start of <body> after setting $intern_nav_active.
 *   $intern_nav_active = 'dashboard'|'attendance'|'program'|'faq'|'profile'
 */
$intern_nav_active = $intern_nav_active ?? '';

$nav_items = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'url' => 'intern_dashboard.php', 'icon' => '🏠'],
    ['id' => 'attendance', 'label' => 'My Attendance', 'url' => 'intern_attendance.php', 'icon' => '📋'],
    ['id' => 'program', 'label' => 'Internship Program', 'url' => 'intern_internship_program.php', 'icon' => '📅'],
];

// Helper to determine active page title
$page_titles = [
    'dashboard' => 'Intern Dashboard',
    'attendance' => 'My Attendance',
    'program' => 'Internship Program',
    'profile' => 'My Profile'
];
$current_page_title = $page_titles[$intern_nav_active] ?? 'Intern Workspace';
?>

<!-- Desktop Sidebar -->
<aside id="desktop-sidebar" class="hidden md:flex w-72 bg-white/40 backdrop-blur-3xl border-r border-white/40 shadow-sm transition-all duration-300 flex-col flex-shrink-0 min-h-0 overflow-hidden z-20 relative">
    <div class="p-6 border-b border-white/50">
        <div class="text-xl font-black tracking-wider text-[#0a192f] flex items-center gap-2">
            <span class="text-blue-500">⚡</span> SPORTS SCIENCE ENGINE
        </div>
        <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-[#005af5] font-bold">Intern</span></p>
    </div>
    <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto custom-scrollbar">
        <?php foreach ($nav_items as $item): ?>
            <a href="<?php echo $item['url']; ?>" 
               class="flex items-center gap-3 px-4 py-3 rounded-xl font-bold transition-all duration-300 transform hover:translate-x-1 <?php echo $intern_nav_active === $item['id'] ? 'bg-blue-100 text-[#005af5] shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-white shadow-none'; ?>">
                <span class="text-lg"><?php echo $item['icon']; ?></span>
                <span class="text-sm"><?php echo $item['label']; ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="p-4 border-t border-white/50">
        <a href="login.html" class="flex items-center justify-center gap-2 w-full px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-xl transition-all duration-300 transform hover:-translate-y-0.5 shadow-sm font-bold text-sm">
            <span>🚪</span> Logout
        </a>
    </div>
</aside>

<!-- Main Area Start Wrapper (Must be closed in the page) -->
<main class="flex-1 flex flex-col overflow-hidden relative z-10">
    
    <!-- Page Header -->
    <header class="bg-transparent z-10 relative p-4 md:p-6 flex justify-between items-center bg-white/10 backdrop-blur-sm border-b border-white/20">
        <div class="flex items-center justify-between flex-1 gap-3">
            <div>
                <h1 class="text-xl md:text-2xl font-black text-[#0a192f] tracking-tight"><?php echo $current_page_title; ?></h1>
                <p class="text-slate-500 text-[10px] md:text-xs font-medium uppercase tracking-widest mt-0.5">Intern Workspace</p>
            </div>
            
            <div class="flex items-center gap-2 sm:gap-3">
                <!-- Notifications Bell -->
                <div class="relative" id="ath-notif-wrapper">
                    <button id="notificationBell" type="button" class="relative w-10 h-10 flex items-center justify-center rounded-xl border border-white bg-white/60 backdrop-blur hover:bg-white shadow-sm transition-all" aria-label="Notifications">
                        <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <span id="notificationBadge" class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-black text-white bg-red-500 rounded-full hidden">0</span>
                    </button>

                    <!-- Notifications Dropdown -->
                    <div id="notificationPanel" class="absolute right-0 mt-2 w-80 bg-white/95 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-2xl z-50 hidden" style="top:100%;">
                        <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100 bg-blue-50/50 rounded-t-2xl">
                            <p class="text-sm font-black text-slate-800">Notifications</p>
                            <span id="notif-count-badge" class="text-[10px] font-black bg-red-100 text-red-600 px-2 py-0.5 rounded-full hidden">0 new</span>
                        </div>
                        <div id="notificationList" class="divide-y divide-slate-50 max-h-72 overflow-y-auto p-2 space-y-2">
                            <p id="notificationLoading" class="text-slate-400 text-sm py-8 text-center font-medium">Loading notifications…</p>
                            <p id="notificationEmpty" class="text-slate-400 text-sm py-8 text-center font-medium hidden text-center">✅ No new notifications</p>
                        </div>
                    </div>
                </div>

                <!-- User Profile Dropdown -->
                <div class="relative group">
                    <button class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center font-black text-sm shadow-lg shadow-blue-500/20 ring-2 ring-white hover:scale-105 transition-transform active:scale-95">
                        <?php echo strtoupper(substr($_SESSION['user_name'] ?? 'I', 0, 1)); ?>
                    </button>
                    <!-- Dropdown -->
                    <div class="absolute right-0 top-full mt-2 w-48 bg-white/95 backdrop-blur-2xl rounded-2xl shadow-2xl border border-white/50 py-2 hidden group-hover:block animate-in fade-in slide-in-from-top-2 duration-200 z-50">
                        <div class="px-4 py-2 border-b border-slate-100 mb-1">
                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Logged in as</p>
                            <p class="text-xs font-bold text-slate-800 truncate"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Intern'); ?></p>
                        </div>
                        <a href="intern_edit_profile.php" class="flex items-center gap-2 px-4 py-2.5 text-xs text-slate-600 hover:bg-blue-50 hover:text-blue-600 font-bold transition-colors">
                            <span>👤</span> Edit Profile
                        </a>
                        <div class="my-1 border-t border-slate-100"></div>
                        <a href="login.html" class="flex items-center gap-2 px-4 py-2.5 text-xs text-red-600 hover:bg-red-50 font-black transition-colors">
                            <span>🚪</span> Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Mobile Navigation (Horizontal Tabs) -->
    <nav class="md:hidden bg-white/40 backdrop-blur-3xl border-b border-white/30 px-3 py-2 sticky top-0 z-20 overflow-x-auto shadow-sm custom-h-scrollbar no-scrollbar">
        <div class="flex items-center justify-start gap-2 min-w-max">
            <?php foreach ($nav_items as $item): ?>
                <a href="<?php echo $item['url']; ?>" 
                   class="flex items-center gap-2 px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider transition-all duration-300 <?php echo $intern_nav_active === $item['id'] ? 'bg-[#005af5] text-white shadow-lg shadow-[#005af5]/30' : 'text-slate-600 bg-white/60 border border-white/40 hover:bg-white hover:text-[#005af5]'; ?>">
                    <span class="text-sm"><?php echo $item['icon']; ?></span>
                    <?php echo $item['label']; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>

    <!-- Main Content Wrapper Started (Must be closed in the page) -->
    <div class="flex-1 overflow-y-auto p-4 md:p-8 custom-scrollbar">

<style>
    .custom-scrollbar::-webkit-scrollbar { width: 4px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 20px; }
    .custom-h-scrollbar::-webkit-scrollbar { height: 4px; }
    .custom-h-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-h-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 20px; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const bell = document.getElementById('notificationBell');
    const panel = document.getElementById('notificationPanel');
    const badge = document.getElementById('notificationBadge');
    const countBadge = document.getElementById('notif-count-badge');
    const listEl = document.getElementById('notificationList');
    const loadingEl = document.getElementById('notificationLoading');
    const emptyEl = document.getElementById('notificationEmpty');

    if (bell && panel) {
        let cachedMessages = [];

        function fetchNotifications() {
            fetch('api_get_notifications.php')
                .then(r => r.json())
                .then(data => {
                    if (!data.ok) return;
                    cachedMessages = data.messages || [];
                    const unread = data.unread_count || 0;
                    
                    if (unread > 0) {
                        badge.textContent = unread > 99 ? '99+' : unread;
                        badge.classList.remove('hidden');
                        countBadge.textContent = `${unread} new`;
                        countBadge.classList.remove('hidden');
                    } else {
                        badge.classList.add('hidden');
                        countBadge.classList.add('hidden');
                    }
                    renderList();
                })
                .catch(e => console.error('Notif fetch error', e));
        }

        function renderList() {
            loadingEl.classList.add('hidden');
            listEl.querySelectorAll('.notif-item').forEach(n => n.remove());
            
            if (cachedMessages.length === 0) {
                emptyEl.classList.remove('hidden');
                return;
            }
            
            emptyEl.classList.add('hidden');
            cachedMessages.forEach(msg => {
                const isUnread = !msg.read_at;
                const div = document.createElement('div');
                div.className = `notif-item p-3 rounded-xl border transition-all cursor-pointer ${isUnread ? 'bg-blue-50 border-blue-200' : 'bg-white border-slate-100 hover:bg-slate-50'}`;
                div.innerHTML = `
                    <p class="font-bold text-[#0a192f] text-xs leading-tight">${(msg.subject || 'Notification').replace(/</g, '&lt;')}</p>
                    <p class="text-slate-500 text-[10px] mt-1 leading-snug">${(msg.body || '').replace(/</g, '&lt;').substring(0, 80)}...</p>
                    <p class="text-slate-400 text-[9px] mt-2 font-medium">${msg.sender_name || 'System'} · ${msg.created_at || ''}</p>
                `;
                div.addEventListener('click', () => { window.location.href = 'intern_dashboard.php'; });
                listEl.appendChild(div);
            });
        }

        function markAllNotificationsRead(done) {
            fetch('api_mark_all_notifications_read.php', { method: 'POST', credentials: 'same-origin' })
                .then(() => { if (done) done(); })
                .catch(() => { if (done) done(); });
        }
        bell.addEventListener('click', (e) => {
            e.stopPropagation();
            if (panel.classList.contains('hidden')) {
                markAllNotificationsRead(() => {
                    fetchNotifications();
                    panel.classList.remove('hidden');
                });
            } else {
                panel.classList.add('hidden');
            }
        });

        document.addEventListener('click', (e) => {
            if (!panel.contains(e.target) && !bell.contains(e.target)) {
                panel.classList.add('hidden');
            }
        });

        setInterval(fetchNotifications, 60000);
        fetchNotifications();
    }
});
</script>
