<?php
/**
 * Centre Head nav: use on centre_head_dashboard.php and central_scheduler.php (dark accent).
 * Expects: $nav_active optional: 'calendar' | 'dashboard' | 'leave_requests' | 'promotions'
 */
$nav_active = $nav_active ?? 'calendar';
?>
<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-[#0f172a] border-r border-slate-700/80 z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition-transform duration-300 flex flex-col flex-shrink-0 min-h-0 overflow-hidden text-slate-100">
    <div class="p-6 border-b border-slate-700/80">
        <p class="font-black text-white text-sm tracking-tight">Centre Head</p>
        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mt-1">Operations</p>
    </div>
    <nav class="p-4 space-y-1 flex-1 overflow-y-auto">
        <a href="centre_head_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold <?php echo $nav_active === 'dashboard' ? 'bg-violet-600/30 text-violet-200 border border-violet-500/40' : 'text-slate-400 hover:bg-slate-800 hover:text-white'; ?>">
            <span>🏛️</span> Dashboard
        </a>
        <a href="central_scheduler.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold <?php echo $nav_active === 'calendar' ? 'bg-cyan-600/25 text-cyan-200 border border-cyan-500/40' : 'text-slate-400 hover:bg-slate-800 hover:text-white'; ?>">
            <span>📅</span> Clinic scheduler
        </a>
        <a href="centre_head_leave_requests.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold <?php echo $nav_active === 'leave_requests' ? 'bg-amber-600/20 text-amber-200 border border-amber-500/35' : 'text-slate-400 hover:bg-slate-800 hover:text-white'; ?>">
            <span>📋</span> Leave requests
        </a>
        <a href="centre_head_promotions.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold <?php echo $nav_active === 'promotions' ? 'bg-amber-600/20 text-amber-200 border border-amber-500/35' : 'text-slate-400 hover:bg-slate-800 hover:text-white'; ?>">
            <span>📣</span> Promotions
        </a>
        <a href="specialist_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-slate-400 hover:bg-slate-800 hover:text-white">
            <span>🩺</span> Specialist workspace
        </a>
    </nav>
    <div class="p-4 border-t border-slate-700/80">
        <a href="login.html" class="block text-center px-3 py-2 rounded-xl bg-rose-900/40 text-rose-300 text-xs font-bold uppercase tracking-wider hover:bg-rose-800/50">Logout</a>
    </div>
</aside>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var btn = document.getElementById('mobile-menu-btn');
    var side = document.getElementById('mobile-sidebar');
    var bd = document.getElementById('sidebar-backdrop');
    if (btn && side && bd && !btn.hasAttribute('data-ch-bound')) {
        btn.setAttribute('data-ch-bound', '1');
        function toggle() {
            var open = side.classList.contains('-translate-x-full');
            if (open) { side.classList.remove('-translate-x-full'); bd.classList.remove('hidden'); }
            else { side.classList.add('-translate-x-full'); bd.classList.add('hidden'); }
        }
        btn.addEventListener('click', toggle);
        bd.addEventListener('click', toggle);
    }
});
</script>
