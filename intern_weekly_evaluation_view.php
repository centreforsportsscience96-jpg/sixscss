<?php
require_once __DIR__ . '/includes/session_init.php';

if (!rbac_session_is_intern()) {
    header("Location: login.html");
    exit;
}

$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header("Location: intern_attendance.php");
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    header("Location: intern_dashboard.php");
    exit;
}

$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$allowed_types = ['sports_science' => 'Weekly Assessment – Sports Science', 'sports_physio' => 'Weekly Assessment – Sports Physiotherapy', 'clinical_physio' => 'Weekly Assessment – Clinical Physiotherapy', 'snc' => 'Weekly Assessment – Strength and Conditioning'];
if (!isset($allowed_types[$type]) || $id <= 0) {
    header("Location: intern_internship_program.php");
    exit;
}

$tables = [
    'sports_science'   => 'specialist_sports_science_weekly_eval',
    'sports_physio'    => 'specialist_sports_physio_weekly_eval',
    'clinical_physio'  => 'specialist_clinical_physio_weekly_eval',
    'snc'              => 'specialist_snc_weekly_eval',
];
$table = $tables[$type];
$title = $allowed_types[$type];

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    header("Location: intern_internship_program.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM {$table} WHERE id = ? AND registration_id = ?");
$stmt->bind_param("ii", $id, $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if (!$row) {
    header("Location: intern_internship_program.php");
    exit;
}

$skip_cols = ['id', 'registration_id', 'created_at', 'created_by_user_id', 'week_number', 'mentor_name', 'eval_date', 'final_score'];
$comment_cols = ['strengths_demonstrated', 'areas_needing_development', 'learning_recommendation', 'strongest_skill_this_week', 'area_needing_improvement', 'recommended_focus_next_week', 'best_learning_moment_observed', 'clinical_skill_needing_improvement', 'suggested_learning_focus', 'key_strengths_observed_this_week', 'areas_needing_improvement'];
$comment_labels = [
    'strengths_demonstrated' => 'Strengths demonstrated',
    'areas_needing_development' => 'Areas needing development',
    'learning_recommendation' => 'Learning recommendation',
    'strongest_skill_this_week' => 'Strongest skill this week',
    'area_needing_improvement' => 'Area needing improvement',
    'recommended_focus_next_week' => 'Recommended focus next week',
    'best_learning_moment_observed' => 'Best learning moment observed',
    'clinical_skill_needing_improvement' => 'Clinical skill needing improvement',
    'suggested_learning_focus' => 'Suggested learning focus',
    'key_strengths_observed_this_week' => 'Key strengths observed this week',
    'areas_needing_improvement' => 'Areas needing improvement',
];
$rating_cols = [];
$text_cols = [];
foreach ($row as $col => $val) {
    if (in_array($col, $skip_cols, true)) continue;
    $label = isset($comment_labels[$col]) ? $comment_labels[$col] : ucwords(str_replace('_', ' ', $col));
    if (in_array($col, $comment_cols, true)) {
        if ($val !== null && (string)$val !== '') $text_cols[$col] = ['label' => $label, 'value' => $val];
    } else {
        if ($val !== null && $val !== '') $rating_cols[$col] = ['label' => $label, 'value' => $val];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Evaluation Details | Intern</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📋 My Attendance</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 bg-yellow-600/20 border border-yellow-500/50 text-yellow-400 rounded-lg font-medium transition">📅 Internship Program</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-b border-white/50 p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div class="flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <span class="font-bold">Sports Science Engine</span>
            </div>
            <a href="intern_internship_program.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Internship Program</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-3xl">
            <h1 class="text-2xl font-bold text-[#0a192f] mb-1"><?php echo htmlspecialchars($title); ?></h1>
            <p class="text-slate-500 text-sm mb-6">Week <?php echo htmlspecialchars($row['week_number'] ?? '—'); ?>
                <?php if (!empty($row['mentor_name'])): ?> · Mentor: <?php echo htmlspecialchars($row['mentor_name']); endif; ?>
                <?php if (!empty($row['eval_date'])): ?> · Date: <?php echo htmlspecialchars($row['eval_date']); endif; ?>
            </p>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden divide-y divide-white/50">
                <div class="px-6 py-6 bg-slate-800 border-b border-slate-700">
                    <h2 class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Final Score</h2>
                    <p class="text-4xl font-black text-emerald-400"><?php echo $row['final_score'] !== null ? htmlspecialchars($row['final_score']) : '—'; ?></p>
                </div>

                <?php if (!empty($rating_cols)): ?>
                <div class="px-6 py-4">
                    <h2 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Ratings (1–5)</h2>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($rating_cols as $data): ?>
                        <li class="flex justify-between gap-4 items-start text-[#0a192f]"><span class="min-w-0 flex-1"><?php echo htmlspecialchars($data['label']); ?></span><span class="font-semibold text-[#005af5] shrink-0 tabular-nums"><?php echo htmlspecialchars((string) $data['value']); ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <?php foreach ($text_cols as $data): ?>
                <div class="px-6 py-4">
                    <h3 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-1"><?php echo htmlspecialchars($data['label']); ?></h3>
                    <p class="text-[#0a192f] text-sm whitespace-pre-wrap"><?php echo htmlspecialchars($data['value']); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>

