<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/internship_assessment_config.php';

if (!rbac_session_is_intern()) {
    header("Location: login.html");
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    header("Location: intern_dashboard.php");
    exit;
}

$err = [];
$data = null;
$cx = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$cx->connect_error) {
    $data = internship_assessment_get($cx, 'pre_evaluation');
} else {
    die("Database Connection Failed.");
}

if (!is_array($data) || !isset($data['correct'], $data['sections'])) {
    $data = @include __DIR__ . '/intern_pre_evaluation_data.php';
}

if (!is_array($data) || !isset($data['correct'], $data['sections'])) {
    $err[] = 'Pre-evaluation data could not be loaded. Please contact support.';
    $correct = [];
    $sections = [];
    $subjective = [21 => 'Question 21', 22 => 'Question 22'];
} else {
    $correct = $data['correct'];
    $sections = $data['sections'];
    $subjective = $data['subjective'] ?? [21 => 'Question 21', 22 => 'Question 22'];
}

// Ensure table exists
$create_sql = "CREATE TABLE IF NOT EXISTS intern_pre_evaluation (
    id INT AUTO_INCREMENT PRIMARY KEY, 
    registration_id INT NOT NULL, 
    q1 CHAR(1) NULL, q2 CHAR(1) NULL, q3 CHAR(1) NULL, q4 CHAR(1) NULL, q5 CHAR(1) NULL, 
    q6 CHAR(1) NULL, q7 CHAR(1) NULL, q8 CHAR(1) NULL, q9 CHAR(1) NULL, q10 CHAR(1) NULL, 
    q11 CHAR(1) NULL, q12 CHAR(1) NULL, q13 CHAR(1) NULL, q14 CHAR(1) NULL, q15 CHAR(1) NULL, 
    q16 CHAR(1) NULL, q17 CHAR(1) NULL, q18 CHAR(1) NULL, q19 CHAR(1) NULL, q20 CHAR(1) NULL, 
    q21_text TEXT NULL, q22_text TEXT NULL, 
    total_marks INT NOT NULL DEFAULT 0, 
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, 
    UNIQUE KEY unique_registration (registration_id), 
    KEY idx_registration (registration_id)
)";
$cx->query($create_sql);

$submission = null;
$stmt = $cx->prepare("SELECT * FROM intern_pre_evaluation WHERE registration_id = ?");
if ($stmt) {
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) $submission = $res->fetch_assoc();
    $stmt->close();
}

// Handle POST (submit form) — only if not already submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $submission === null) {
    $err = [];
    $q = [];
    $auto_submit = !empty($_POST['auto_submit']);
    for ($i = 1; $i <= 20; $i++) {
        $v = strtoupper(trim($_POST['q' . $i] ?? ''));
        if (!in_array($v, ['A','B','C','D'], true)) {
            if (!$auto_submit) $err[] = "Question $i: Please select an option.";
            $v = '';
        }
        $q[$i] = $v;
    }
    $q21 = trim($_POST['q21_text'] ?? '');
    $q22 = trim($_POST['q22_text'] ?? '');
    
    if (!$auto_submit) {
        if ($q21 === '') $err[] = 'Question 21 is required.';
        if ($q22 === '') $err[] = 'Question 22 is required.';
    } else {
        if ($q21 === '') $q21 = '— (Time expired)';
        if ($q22 === '') $q22 = '— (Time expired)';
    }

    if (empty($err)) {
        $marks = 0;
        for ($i = 1; $i <= 20; $i++) {
            if (isset($correct[(string)$i]) && $q[$i] === $correct[(string)$i]) $marks++;
        }
        
        $ins = $cx->prepare("INSERT INTO intern_pre_evaluation (registration_id, q1,q2,q3,q4,q5,q6,q7,q8,q9,q10,q11,q12,q13,q14,q15,q16,q17,q18,q19,q20, q21_text, q22_text, total_marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        if ($ins) {
            $ins->bind_param("issssssssssssssssssssssi", $reg_id, $q[1],$q[2],$q[3],$q[4],$q[5],$q[6],$q[7],$q[8],$q[9],$q[10],$q[11],$q[12],$q[13],$q[14],$q[15],$q[16],$q[17],$q[18],$q[19],$q[20], $q21, $q22, $marks);
            if ($ins->execute()) {
                $ins->close();
                $res = $cx->query("SELECT * FROM intern_pre_evaluation WHERE registration_id = " . (int)$reg_id . " LIMIT 1");
                if ($res && $res->num_rows > 0) {
                    $submission = $res->fetch_assoc();
                }
            } else {
                $ins->close();
                $err[] = 'Could not save. Please try again.';
            }
        }
    }
}
$cx->close();

$show_form = ($submission === null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Pre-Evaluation | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .animate-in { animation: fade-in 0.4s ease-out forwards; }
        .slide-up { animation: slide-up 0.4s ease-out forwards; }
        @keyframes fade-in { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        .glass {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        /* Visible Score Section Enhancements */
        .score-box {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        .score-highlight {
            color: #10b981; /* Emerald 500 */
            text-shadow: 0 0 20px rgba(16, 185, 129, 0.3);
        }
    </style>
</head>
<body class="bg-[#f4f8fb] text-[#0a192f] overflow-hidden antialiased">
    <!-- Decorative Blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <div class="flex h-screen relative z-10">
        <!-- Sidebar -->
        <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
        <aside id="sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 hidden md:flex flex-col flex-shrink-0 relative z-50 transition-all duration-300">
            <div class="p-6 border-b border-white/50">
                <div class="text-xl font-bold tracking-tight flex items-center gap-2">
                    <span class="text-blue-500 text-2xl">⚡</span>
                    <div class="leading-tight">
                        <span class="block text-blue-900 font-black tracking-tighter uppercase">CSS</span>
                    </div>
                </div>
                <p class="text-[0.65rem] text-slate-400 mt-4 uppercase font-black tracking-widest">
                    Logged in as: <span class="text-amber-500 font-bold">Intern</span>
                </p>
            </div>
            <nav class="p-4 space-y-1 flex-1 overflow-y-auto">
                <a href="intern_dashboard.php" class="flex items-center gap-3 px-4 py-3.5 rounded-xl transition-all font-bold text-xs text-slate-500 hover:text-blue-500 hover:bg-white group">
                    <i data-lucide="home" class="w-[18px] h-[18px] text-slate-400 group-hover:text-blue-500"></i>
                    <span class="flex-1 text-left">Dashboard</span>
                </a>
                <a href="intern_attendance.php" class="flex items-center gap-3 px-4 py-3.5 rounded-xl transition-all font-bold text-xs text-slate-500 hover:text-blue-500 hover:bg-white group">
                    <i data-lucide="user-check" class="w-[18px] h-[18px] text-slate-400 group-hover:text-blue-500"></i>
                    <span class="flex-1 text-left">My Attendance</span>
                </a>
                <a href="intern_internship_program.php" class="flex items-center gap-3 px-4 py-3.5 rounded-xl transition-all font-bold text-xs text-blue-600 bg-blue-100 shadow-sm group">
                    <i data-lucide="calendar" class="w-[18px] h-[18px]"></i>
                    <span class="flex-1 text-left">Internship Program</span>
                    <div class="w-1.5 h-1.5 bg-blue-500 rounded-full shadow-[0_0_8px_rgba(59,130,246,0.5)]"></div>
                </a>
            </nav>
            <div class="p-4 border-t border-white/50">
                <a href="login.html" class="w-full flex items-center justify-center gap-2 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl font-bold transition-all text-sm">
                    <i data-lucide="log-out" class="w-4 h-4"></i> LOGOUT
                </a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
            <!-- Header -->
            <header class="bg-white/80 backdrop-blur-xl z-30 relative p-4 border-b border-white/50 flex justify-between items-center px-8">
                <div class="flex items-center gap-2">
                    <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500">
                        <i data-lucide="menu" class="w-6 h-6"></i>
                    </button>
                    <span class="text-blue-500 text-2xl">⚡</span>
                    <span class="font-black text-slate-800 tracking-tight uppercase text-sm">Sports Science Engine</span>
                </div>
                <div class="flex items-center gap-4">
                    <div id="timer_container" class="hidden items-center gap-2 px-4 py-2 bg-slate-800 border border-slate-700 rounded-xl font-mono text-lg font-bold text-yellow-400 shadow-lg">
                        <i data-lucide="clock" class="w-[18px] h-[18px] animate-pulse"></i>
                        <span id="timer_text">15:00</span>
                    </div>
                    <div class="relative">
                        <button type="button" id="notificationBell" class="p-2 rounded-lg text-slate-500 hover:text-[#005af5] hover:bg-white transition relative" aria-label="Notifications">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                            <span id="notificationBadge" class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
                        </button>
                        <div id="notificationPanel" class="hidden absolute right-0 top-full mt-2 w-[360px] max-h-[420px] bg-white/80 backdrop-blur-2xl border border-white rounded-xl shadow-xl z-50 flex flex-col overflow-hidden">
                            <div class="p-3 border-b border-white/50 flex justify-between items-center">
                                <span class="font-semibold text-[#0a192f]">Notifications</span>
                                <button type="button" id="notificationPanelClose" class="p-1 text-slate-500 hover:text-white">✕</button>
                            </div>
                            <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                                <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                                <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar relative z-10">
                <div class="max-w-5xl mx-auto">

                    <?php if ($submission === null): ?>
                        <!-- VIEW: PRE-EVALUATION START -->
                        <div id="start_view" class="space-y-8 animate-in">
                            <div>
                                <h1 class="text-3xl font-black text-slate-800 tracking-tight">Pre-Evaluation</h1>
                                <p class="text-slate-400 font-bold text-xs uppercase tracking-widest mt-2">Required for Internship Verification</p>
                            </div>

                            <div class="bg-white rounded-[2rem] border border-slate-100 p-8 shadow-sm relative overflow-hidden group">
                                <div class="absolute top-0 right-0 w-32 h-32 bg-blue-50 rounded-full blur-3xl opacity-50 group-hover:bg-blue-100 transition-colors"></div>
                                <h3 class="text-xl font-black text-blue-600 mb-6 flex items-center gap-3">
                                    Ready to Begin?
                                </h3>
                                <p class="text-slate-500 font-medium text-sm leading-relaxed mb-4">
                                    This evaluation consists of 20 MCQ questions and 2 subjective questions. You have exactly 15 minutes to complete it.
                                </p>
                                <p class="text-slate-400 text-xs font-bold uppercase tracking-wider mb-8">
                                    Questions 1–20 carry 1 mark each. Questions 21–22 are mandatory (no marks). You can submit only once.
                                </p>
                                <button id="start_eval_btn" class="bg-blue-600 text-white px-8 py-3 rounded-xl font-black text-xs uppercase tracking-widest shadow-xl shadow-blue-500/20 hover:bg-blue-700 transition-all flex items-center gap-2 w-fit">
                                    Start Evaluation <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </div>

                        <!-- VIEW: ACTIVE TEST -->
                        <div id="test_view" class="hidden space-y-10 animate-in slide-up">
                            <div class="bg-white/95 backdrop-blur-2xl border border-white/50 rounded-[2.5rem] p-8 md:p-10 shadow-sm relative overflow-hidden">
                                <h2 class="text-2xl font-black text-slate-800 mb-2">Physio Pre-Evaluation</h2>
                                <p class="text-slate-400 font-bold text-xs uppercase tracking-widest mb-10">Please do not refresh the page.</p>

                                <form id="evaluation_form" method="post" action="intern_pre_evaluation.php" class="space-y-12">
                                    <?php foreach ($sections as $sec): ?>
                                        <div class="space-y-8">
                                            <h3 class="text-blue-600 font-black text-xs uppercase tracking-[0.2em]"><?php echo htmlspecialchars($sec['title']); ?></h3>
                                            <div class="space-y-10">
                                                <?php foreach ($sec['questions'] as $num => $q): ?>
                                                    <div class="bg-slate-50/50 p-8 rounded-3xl border border-slate-100">
                                                        <p class="text-base font-black text-slate-800 mb-6 flex gap-4">
                                                            <span class="text-slate-300">#<?php echo $num; ?></span> <?php echo htmlspecialchars($q['text']); ?>
                                                        </p>
                                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                                            <?php foreach ($q['options'] as $opt => $label): ?>
                                                                <label class="option-label flex items-center gap-4 p-4 rounded-2xl border-2 cursor-pointer transition-all border-white bg-white/50 text-slate-500 hover:border-blue-100">
                                                                    <input type="radio" name="q<?php echo $num; ?>" value="<?php echo htmlspecialchars($opt); ?>" class="hidden" required>
                                                                    <span class="w-6 h-6 rounded-lg bg-blue-50 flex items-center justify-center font-black text-[0.6rem] text-blue-600"><?php echo htmlspecialchars($opt); ?></span>
                                                                    <span class="text-sm font-bold"><?php echo htmlspecialchars($label); ?></span>
                                                                </label>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>

                                    <div class="space-y-8">
                                        <h3 class="text-blue-600 font-black text-xs uppercase tracking-[0.2em]">Subjective Type</h3>
                                        <div class="space-y-6">
                                            <div class="bg-slate-50/50 p-8 rounded-3xl border border-slate-100">
                                                <label for="q21_text" class="block text-base font-black text-slate-800 mb-4">21. <?php echo htmlspecialchars($subjective[21]); ?></label>
                                                <textarea id="q21_text" name="q21_text" rows="4" required class="w-full px-6 py-4 bg-white border border-slate-100 rounded-2xl text-slate-700 placeholder-slate-400 focus:ring-2 focus:ring-blue-500 focus:outline-none resize-none font-medium shadow-sm" placeholder="Enter your answer..."><?php echo htmlspecialchars($_POST['q21_text'] ?? ''); ?></textarea>
                                            </div>
                                            <div class="bg-slate-50/50 p-8 rounded-3xl border border-slate-100">
                                                <label for="q22_text" class="block text-base font-black text-slate-800 mb-4">22. <?php echo htmlspecialchars($subjective[22]); ?></label>
                                                <textarea id="q22_text" name="q22_text" rows="4" required class="w-full px-6 py-4 bg-white border border-slate-100 rounded-2xl text-slate-700 placeholder-slate-400 focus:ring-2 focus:ring-blue-500 focus:outline-none resize-none font-medium shadow-sm" placeholder="Enter your answer..."><?php echo htmlspecialchars($_POST['q22_text'] ?? ''); ?></textarea>
                                            </div>
                                        </div>
                                    </div>

                                    <button type="submit" class="w-full bg-blue-600 text-white py-5 rounded-2xl font-black shadow-xl shadow-blue-500/20 hover:bg-blue-700 transition-all">
                                        Submit Final Evaluation
                                    </button>
                                </form>
                            </div>
                        </div>

                    <?php else: ?>
                        <!-- VIEW: RESULT (Visible & Professional) -->
                        <div class="space-y-8 animate-in slide-up pb-20">
                            <div class="mb-4">
                                <h1 class="text-3xl font-black text-slate-800 tracking-tight">Pre-Evaluation Result</h1>
                                <p class="text-slate-400 font-bold text-xs uppercase tracking-widest mt-2">Questions 1–20 carry 1 mark each. Questions 21–22 are mandatory (no marks).</p>
                            </div>

                            <div class="score-box rounded-[2rem] p-8 md:p-10 text-center relative overflow-hidden">
                                <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-transparent via-emerald-500 to-transparent opacity-50"></div>
                                <div class="relative z-10">
                                    <div class="inline-flex items-center justify-center w-14 h-14 rounded-full bg-emerald-500/10 mb-5">
                                        <i data-lucide="award" class="w-7 h-7 text-emerald-500"></i>
                                    </div>
                                    <h2 class="text-white text-[0.7rem] font-bold opacity-60 uppercase tracking-[0.2em] mb-3">Your Overall Score</h2>
                                    <div class="flex items-center justify-center gap-3">
                                        <span class="text-5xl font-black score-highlight"><?php echo (int)$submission['total_marks']; ?></span>
                                        <span class="text-2xl font-bold text-slate-500">/ 20</span>
                                    </div>
                                    <div class="mt-8 pt-6 border-t border-white/5 flex flex-col md:flex-row items-center justify-center gap-5">
                                        <div class="flex items-center gap-2.5 text-slate-400">
                                            <i data-lucide="calendar" class="w-3.5 h-3.5"></i>
                                            <span class="text-[0.6rem] font-bold uppercase tracking-widest">Submitted on: <?php echo date('M j, Y g:i A', strtotime($submission['submitted_at'])); ?></span>
                                        </div>
                                        <div class="px-3 py-1 rounded-full bg-slate-800 border border-slate-700 text-[0.6rem] font-black text-slate-400 uppercase tracking-widest">
                                            This form cannot be edited
                                        </div>
                                    </div>
                                </div>
                                <!-- Decorative background element -->
                                <div class="absolute -bottom-24 -right-24 w-64 h-64 bg-emerald-500/5 rounded-full blur-3xl"></div>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                                <div class="lg:col-span-2 space-y-6">
                                    <div class="bg-white rounded-[2.5rem] p-8 md:p-10 border border-slate-100 shadow-sm space-y-6">
                                        <h3 class="text-lg font-black text-slate-800 border-b border-slate-50 pb-4 flex items-center gap-2">
                                            <i data-lucide="list-checks" class="w-5 h-5 text-blue-500"></i> MCQ Breakdown
                                        </h3>
                                        <div class="grid grid-cols-1 gap-3">
                                            <?php foreach ($sections as $sec): ?>
                                                <?php foreach ($sec['questions'] as $num => $q): 
                                                    $ans = $submission['q' . $num] ?? '';
                                                    $right = isset($correct[(string)$num]) && $ans === $correct[(string)$num];
                                                ?>
                                                    <div class="flex items-center justify-between p-4 bg-slate-50/50 rounded-2xl border border-slate-100 group hover:border-blue-100 transition-colors">
                                                        <div class="flex items-center gap-4 overflow-hidden">
                                                            <span class="text-xs font-black text-slate-300">#<?php echo $num; ?></span>
                                                            <p class="text-sm font-bold text-slate-600 truncate"><?php echo htmlspecialchars($q['text']); ?></p>
                                                        </div>
                                                        <div class="px-3 py-1 rounded-full text-[0.6rem] font-black uppercase tracking-widest flex-shrink-0 <?php echo $right ? 'bg-emerald-100 text-emerald-600 border border-emerald-200' : 'bg-red-100 text-red-600 border border-red-200'; ?>">
                                                            <?php echo $right ? 'Correct' : 'Wrong (' . ($ans ?: 'N/A') . ')'; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="space-y-6">
                                    <div class="bg-white rounded-[2.5rem] p-8 border border-slate-100 shadow-sm">
                                        <h3 class="text-lg font-black text-slate-800 border-b border-slate-50 pb-4 mb-6">Subjective</h3>
                                        <div class="space-y-8">
                                            <div>
                                                <p class="text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-3 flex items-center gap-2">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span> #21 <?php echo htmlspecialchars($subjective[21]); ?>
                                                </p>
                                                <div class="bg-blue-50/30 p-5 rounded-2xl border border-blue-50/50 text-xs font-bold text-slate-700 italic leading-relaxed">
                                                    "<?php echo nl2br(htmlspecialchars($submission['q21_text'] ?? '—')); ?>"
                                                </div>
                                            </div>
                                            <div>
                                                <p class="text-[0.6rem] font-black text-slate-400 uppercase tracking-widest mb-3 flex items-center gap-2">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span> #22 <?php echo htmlspecialchars($subjective[22]); ?>
                                                </p>
                                                <div class="bg-blue-50/30 p-5 rounded-2xl border border-blue-50/50 text-xs font-bold text-slate-700 italic leading-relaxed">
                                                    "<?php echo nl2br(htmlspecialchars($submission['q22_text'] ?? '—')); ?>"
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </main>
    </div>

    <script>
        // Initialize Lucide Icons
        lucide.createIcons();

        // View Toggling & Timer Logic
        (function() {
            var startView = document.getElementById('start_view');
            var testView = document.getElementById('test_view');
            var startBtn = document.getElementById('start_eval_btn');
            var form = document.getElementById('evaluation_form');
            var timerContainer = document.getElementById('timer_container');
            var timerText = document.getElementById('timer_text');

            if (!startBtn || !testView) return;

            var totalSeconds = 15 * 60;
            var remaining = totalSeconds;
            var timerId = null;
            var submittedByTimer = false;

            function pad(n) { return n < 10 ? '0' + n : '' + n; }
            function formatTime(secs) {
                var m = Math.floor(secs / 60);
                var s = secs % 60;
                return pad(m) + ':' + pad(s);
            }

            function doAutoSubmit() {
                if (submittedByTimer) return;
                submittedByTimer = true;
                if (timerId) clearInterval(timerId);
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'auto_submit';
                input.value = '1';
                form.appendChild(input);
                form.submit();
            }

            function startTimer() {
                timerContainer.classList.remove('hidden');
                timerContainer.classList.add('flex');
                timerId = setInterval(function() {
                    remaining--;
                    timerText.textContent = formatTime(remaining);
                    if (remaining <= 0) {
                        clearInterval(timerId);
                        doAutoSubmit();
                    }
                }, 1000);
            }

            startBtn.addEventListener('click', function() {
                startView.classList.add('hidden');
                testView.classList.remove('hidden');
                startTimer();
            });

            // Radio button styling
            document.querySelectorAll('.option-label').forEach(function(label) {
                var input = label.querySelector('input');
                input.addEventListener('change', function() {
                    label.closest('.grid').querySelectorAll('.option-label').forEach(function(l) {
                        l.classList.remove('border-blue-600', 'bg-white', 'shadow-md', 'text-blue-700');
                        l.classList.add('border-white', 'bg-white/50', 'text-slate-500');
                    });
                    if (input.checked) {
                        label.classList.add('border-blue-600', 'bg-white', 'shadow-md', 'text-blue-700');
                        label.classList.remove('border-white', 'bg-white/50', 'text-slate-500');
                    }
                });
            });

            // Sidebar Toggle (Mobile)
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var sidebar = document.getElementById('sidebar');
            var backdrop = document.getElementById('sidebar-backdrop');

            if (mobileMenuBtn && sidebar && backdrop) {
                function toggleSidebar() {
                    var isHidden = sidebar.classList.contains('hidden');
                    if (isHidden) {
                        sidebar.classList.remove('hidden');
                        sidebar.classList.add('fixed', 'inset-y-0', 'left-0', 'shadow-2xl');
                        backdrop.classList.remove('hidden');
                    } else {
                        sidebar.classList.add('hidden');
                        sidebar.classList.remove('fixed', 'inset-y-0', 'left-0', 'shadow-2xl');
                        backdrop.classList.add('hidden');
                    }
                }
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                backdrop.addEventListener('click', toggleSidebar);
            }
        })();

        // Notifications: poll every 30s, show badge, panel with list, mark read on click
        (function() {
            var bell = document.getElementById('notificationBell');
            var badge = document.getElementById('notificationBadge');
            var panel = document.getElementById('notificationPanel');
            var listEl = document.getElementById('notificationList');
            var loadingEl = document.getElementById('notificationLoading');
            var emptyEl = document.getElementById('notificationEmpty');
            var closeBtn = document.getElementById('notificationPanelClose');
            if (!bell || !badge || !panel || !listEl) return;

            var cachedMessages = [];
            function fetchNotifications() {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', 'api_get_notifications.php');
                xhr.onload = function() {
                    if (xhr.status !== 200) return;
                    try {
                        var data = JSON.parse(xhr.responseText);
                        if (!data.ok) return;
                        cachedMessages = data.messages || [];
                        var unread = data.unread_count || 0;
                        if (unread > 0) {
                            badge.textContent = unread > 99 ? '99+' : unread;
                            badge.classList.remove('hidden');
                            badge.classList.add('animate-pulse');
                        } else {
                            badge.classList.add('hidden');
                            badge.classList.remove('animate-pulse');
                        }
                        renderList();
                    } catch (e) {}
                };
                xhr.send();
            }
            function renderList() {
                loadingEl.classList.add('hidden');
                if (cachedMessages.length === 0) {
                    emptyEl.classList.remove('hidden');
                    listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
                    return;
                }
                emptyEl.classList.add('hidden');
                var existing = listEl.querySelectorAll('.notif-item');
                existing.forEach(function(n) { n.remove(); });
                cachedMessages.forEach(function(msg) {
                    var isUnread = !msg.read_at;
                    var div = document.createElement('div');
                    div.className = 'notif-item p-3 rounded-lg border ' + (isUnread ? 'bg-blue-100 border-blue-500/40' : 'bg-white/80 border-slate-300');
                    div.setAttribute('data-id', msg.id);
                    var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
                    var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
                    div.innerHTML = '<p class="font-medium text-[#0a192f] text-sm">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                        '<p class="notif-body-short text-slate-500 text-xs mt-1">' + bodyShort + '</p>' +
                        '<p class="notif-body-full text-slate-500 text-xs mt-1 hidden whitespace-pre-wrap">' + bodyFull + '</p>' +
                        '<p class="text-slate-500 text-xs mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>';
                    div.style.cursor = 'pointer';
                    div.addEventListener('click', function() {
                        markRead(msg.id);
                        div.classList.remove('bg-blue-100', 'border-blue-500/40');
                        div.classList.add('bg-white/80', 'border-slate-300');
                        var shortP = div.querySelector('.notif-body-short');
                        var fullP = div.querySelector('.notif-body-full');
                        if (shortP && fullP) { shortP.classList.add('hidden'); fullP.classList.remove('hidden'); }
                        msg.read_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
                        var b = document.getElementById('notificationBadge');
                        var c = parseInt(b.textContent, 10) || 0;
                        if (c > 1) b.textContent = c - 1; else { b.classList.add('hidden'); b.classList.remove('animate-pulse'); }
                    });
                    listEl.appendChild(div);
                });
            }
            function markRead(messageId) {
                var form = new FormData();
                form.append('message_id', messageId);
                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'api_mark_message_read.php');
                xhr.send(form);
            }
            function markAllNotificationsRead(done) {
                var x = new XMLHttpRequest();
                x.open('POST', 'api_mark_all_notifications_read.php');
                x.onload = function() { if (done) done(); };
                x.onerror = function() { if (done) done(); };
                x.send();
            }
            bell.addEventListener('click', function(e) {
                e.stopPropagation();
                if (panel.classList.contains('hidden')) {
                    loadingEl.classList.remove('hidden');
                    emptyEl.classList.add('hidden');
                    listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
                    markAllNotificationsRead(function() {
                        fetchNotifications();
                        panel.classList.remove('hidden');
                    });
                } else {
                    panel.classList.add('hidden');
                }
            });
            closeBtn.addEventListener('click', function() { panel.classList.add('hidden'); });
            document.addEventListener('click', function(e) {
                if (panel && !panel.classList.contains('hidden') && !panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
            });
            setInterval(fetchNotifications, 30000);
            fetchNotifications();
        })();
    </script>
</body>
</html>
