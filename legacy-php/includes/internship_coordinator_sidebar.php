<?php
$coord_nav_active = $coord_nav_active ?? 'coordinator';
$dashboard_url = $dashboard_url ?? 'specialist_dashboard.php';
$selected_batch = isset($selected_batch) ? (string)$selected_batch : '';
$coordinator_home_href = 'internship_coordinator.php';
if ($selected_batch !== '') {
    $coordinator_home_href .= '?batch=' . rawurlencode($selected_batch);
}
?>

<div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-white border-r border-slate-200 shadow-sm z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 transition duration-300 flex flex-col min-h-0">
    <div class="p-6 border-b border-slate-100">
        <div class="text-xl font-bold tracking-wider flex items-center gap-2 text-slate-800">
            <span class="text-amber-500 text-2xl">⚡</span> Sports Science Engine
        </div>
        <p class="text-xs text-slate-500 mt-2 font-medium">Internship Coordinator</p>
    </div>
    <nav class="p-4 space-y-2 flex-1 overflow-y-auto w-full">
        <a href="<?php echo htmlspecialchars($coordinator_home_href, ENT_QUOTES, 'UTF-8'); ?>" class="block px-4 py-3 rounded-lg text-sm transition <?php echo $coord_nav_active === 'coordinator' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">🎓 Internship Coordinator</a>
        <a href="batch_link.php" class="block px-4 py-3 rounded-lg text-sm transition <?php echo $coord_nav_active === 'batch_link' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">🔗 Batch Link</a>
        <a href="internship_assessments.php" class="block px-4 py-3 rounded-lg text-sm transition <?php echo $coord_nav_active === 'assessments' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">📝 Assessments</a>
        <a href="intern_feedback_responses.php" class="block px-4 py-3 rounded-lg text-sm transition <?php echo $coord_nav_active === 'feedback' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">💬 Intern feedback</a>
        <a href="manage_holidays.php" class="block px-4 py-3 rounded-lg text-sm transition <?php echo $coord_nav_active === 'holidays' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">📅 Manage Holidays</a>
        <a href="manage_colleges.php" class="block px-4 py-3 rounded-lg text-sm transition <?php echo $coord_nav_active === 'colleges' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">🏫 College</a>
        <?php if (!empty($_SESSION['ams_permission'])): ?>
        <a href="ams.php" class="block px-4 py-3 rounded-lg text-sm transition <?php echo ($coord_nav_active ?? '') === 'ams' ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold shadow-sm' : 'text-slate-600 hover:text-blue-600 hover:bg-blue-50 font-medium'; ?>">📊 AMS</a>
        <?php endif; ?>
        <a href="<?php echo htmlspecialchars($dashboard_url, ENT_QUOTES, 'UTF-8'); ?>" class="block px-4 py-3 text-slate-600 text-sm hover:text-blue-600 hover:bg-blue-50 font-medium rounded-lg transition">← Back to Dashboard</a>
    </nav>
    <div class="p-4 border-t border-slate-100">
        <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-50 text-red-600 hover:bg-red-600 hover:text-white border border-red-200 rounded-lg transition font-medium text-sm">Logout</a>
    </div>
</aside>

<?php include __DIR__ . '/floating_faq_roles.php'; ?>

<?php include __DIR__ . '/sidebar_collapse.inc.php'; ?>
