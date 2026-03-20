<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/internship_assessment_config.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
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
{
    $cx = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$cx->connect_error) {
        $data = internship_assessment_get($cx, 'pre_evaluation');
        $cx->close();
    }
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

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Ensure table exists (single-line SQL for compatibility)
$create_sql = "CREATE TABLE IF NOT EXISTS intern_pre_evaluation (id INT AUTO_INCREMENT PRIMARY KEY, registration_id INT NOT NULL, q1 CHAR(1) NULL, q2 CHAR(1) NULL, q3 CHAR(1) NULL, q4 CHAR(1) NULL, q5 CHAR(1) NULL, q6 CHAR(1) NULL, q7 CHAR(1) NULL, q8 CHAR(1) NULL, q9 CHAR(1) NULL, q10 CHAR(1) NULL, q11 CHAR(1) NULL, q12 CHAR(1) NULL, q13 CHAR(1) NULL, q14 CHAR(1) NULL, q15 CHAR(1) NULL, q16 CHAR(1) NULL, q17 CHAR(1) NULL, q18 CHAR(1) NULL, q19 CHAR(1) NULL, q20 CHAR(1) NULL, q21_text TEXT NULL, q22_text TEXT NULL, total_marks INT NOT NULL DEFAULT 0, submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY unique_registration (registration_id), KEY idx_registration (registration_id))";
$conn->query($create_sql);

$submission = null;
$stmt = $conn->prepare("SELECT * FROM intern_pre_evaluation WHERE registration_id = ?");
if ($stmt) {
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) $submission = $res->fetch_assoc();
    $stmt->close();
} else {
    $err[] = 'Pre-evaluation table is not set up. Please run create_intern_pre_evaluation_table.sql on your database.';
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
    }
    if ($auto_submit) {
        if ($q21 === '') $q21 = '— (Time expired)';
        if ($q22 === '') $q22 = '— (Time expired)';
    }

    if (empty($err)) {
        $marks = 0;
        for ($i = 1; $i <= 20; $i++) {
            if (isset($correct[(string)$i]) && $q[$i] === $correct[(string)$i]) $marks++;
        }
        
        // THE BUG WAS HERE: Added the missing 24th question mark placeholder!
        $ins = $conn->prepare("INSERT INTO intern_pre_evaluation (registration_id, q1,q2,q3,q4,q5,q6,q7,q8,q9,q10,q11,q12,q13,q14,q15,q16,q17,q18,q19,q20, q21_text, q22_text, total_marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        if ($ins) {
            $ins->bind_param("issssssssssssssssssssssi", $reg_id, $q[1],$q[2],$q[3],$q[4],$q[5],$q[6],$q[7],$q[8],$q[9],$q[10],$q[11],$q[12],$q[13],$q[14],$q[15],$q[16],$q[17],$q[18],$q[19],$q[20], $q21, $q22, $marks);
            if ($ins->execute()) {
                $ins->close();
                // Show results in the same request instead of redirecting, so session is not lost
                // (redirect after timer auto-submit could hit expired session and log the user out)
                $res = $conn->query("SELECT * FROM intern_pre_evaluation WHERE registration_id = " . (int)$reg_id . " LIMIT 1");
                if ($res && $res->num_rows > 0) {
                    $submission = $res->fetch_assoc();
                }
                // fall through to render results; do not redirect
            } else {
                $ins->close();
                $err[] = 'Could not save. Please try again.';
            }
        } else {
            $err[] = 'Database error. Please ensure the pre-evaluation table exists.';
        }
    }
}

if (!$submission) {
    $stmt = $conn->prepare("SELECT * FROM intern_pre_evaluation WHERE registration_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $reg_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) $submission = $res->fetch_assoc();
        $stmt->close();
    }
}
$conn->close();

$show_form = ($submission === null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Pre-Evaluation | Intern</title>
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
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📋 My Attendance</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Internship Program</a>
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
                <span class="font-bold">Centre for Sports Science</span>
            </div>
            <div class="flex items-center gap-4">
                <div id="timer_display" class="hidden items-center gap-2 px-4 py-2 bg-gray-700/80 border border-slate-200 rounded-lg font-mono text-lg font-bold text-yellow-400">
                    <span aria-hidden="true">⏱</span>
                    <span id="timer_text">15:00</span>
                </div>
                <a href="intern_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm">← Dashboard</a>
            </div>
        </div>
</header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-6 md:p-8 max-w-3xl min-w-0">
            <h1 class="text-2xl font-bold text-[#0a192f] mb-2">Pre-Evaluation</h1>
            <p class="text-slate-500 text-sm mb-6">Questions 1–20 carry 1 mark each. Questions 21–22 are mandatory (no marks). You can submit only once.</p>

            <?php if (!empty($err)): ?>
            <div class="mb-6 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl text-sm">
                <ul class="list-disc list-inside">
                    <?php foreach ($err as $e): echo '<li>' . htmlspecialchars($e) . '</li>'; endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <?php if ($show_form): ?>
            <form id="evaluation_form" method="post" action="intern_pre_evaluation.php" class="space-y-8">
                <?php foreach ($sections as $sec): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-4"><?php echo htmlspecialchars($sec['title']); ?></h2>
                    <div class="space-y-4">
                        <?php foreach ($sec['questions'] as $num => $q): ?>
                        <div>
                            <p class="text-[#0a192f] font-medium mb-2"><?php echo (int)$num; ?>. <?php echo htmlspecialchars($q['text']); ?> <span class="text-slate-500 text-sm">(1 mark)</span></p>
                            <div class="space-y-2 pl-2">
                                <?php foreach ($q['options'] as $opt => $label): ?>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="q<?php echo $num; ?>" value="<?php echo htmlspecialchars($opt); ?>" required class="w-4 h-4 text-yellow-500">
                                    <span class="text-[#0a192f]"><?php echo htmlspecialchars($opt); ?>. <?php echo htmlspecialchars($label); ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-4">SECTION 6: Subjective Type</h2>
                    <div class="space-y-4">
                        <div>
                            <label for="q21_text" class="block text-[#0a192f] font-medium mb-2">21. <?php echo htmlspecialchars($subjective[21]); ?> <span class="text-slate-500 text-sm">(Mandatory)</span></label>
                            <textarea id="q21_text" name="q21_text" rows="4" required class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 resize-none" placeholder="Enter your answer"><?php echo htmlspecialchars($_POST['q21_text'] ?? ''); ?></textarea>
                        </div>
                        <div>
                            <label for="q22_text" class="block text-[#0a192f] font-medium mb-2">22. <?php echo htmlspecialchars($subjective[22]); ?> <span class="text-slate-500 text-sm">(Mandatory)</span></label>
                            <textarea id="q22_text" name="q22_text" rows="4" required class="w-full px-4 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 resize-none" placeholder="Enter your answer"><?php echo htmlspecialchars($_POST['q22_text'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-3 bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-bold rounded-xl transition">Submit Pre-Evaluation</button>
                </div>
            </form>
            <?php elseif ($submission !== null): ?>
            <div class="mb-6 p-4 bg-green-900/30 border border-green-500/50 rounded-xl">
                <p class="text-xl font-bold text-green-400">Your score: <?php echo (int)$submission['total_marks']; ?> / 20</p>
                <p class="text-slate-500 text-sm mt-1">Submitted on <?php echo date('M j, Y g:i A', strtotime($submission['submitted_at'])); ?>. This form cannot be edited.</p>
            </div>
            <div class="space-y-6">
                <?php foreach ($sections as $sec): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-4"><?php echo htmlspecialchars($sec['title']); ?></h2>
                    <dl class="space-y-3">
                        <?php foreach ($sec['questions'] as $num => $q): 
                            $ans = $submission['q' . $num] ?? '';
                            $right = isset($correct[(string)$num]) && $ans === $correct[(string)$num];
                            $optLabel = $ans && isset($q['options'][$ans]) ? $q['options'][$ans] : $ans;
                        ?>
                        <div class="py-3 border-b border-white/50 min-w-0">
                            <dt class="text-slate-500 text-sm mb-1 break-words"><?php echo (int)$num; ?>. <?php echo htmlspecialchars($q['text']); ?></dt>
                            <dd class="<?php echo $right ? 'text-green-400' : 'text-red-400'; ?> text-sm break-words">
                                <?php echo htmlspecialchars($ans ? $ans . '. ' . $optLabel : '—'); ?>
                                <?php if ($right) echo ' ✓'; else echo ' (Correct: ' . $correct[(string)$num] . ')'; ?>
                            </dd>
                        </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
                <?php endforeach; ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-4">SECTION 6: Subjective</h2>
                    <div class="space-y-4">
                        <div>
                            <p class="text-slate-500 text-sm mb-1">21. <?php echo htmlspecialchars($subjective[21]); ?></p>
                            <p class="text-white bg-gray-700/50 p-3 rounded-lg"><?php echo nl2br(htmlspecialchars($submission['q21_text'] ?? '—')); ?></p>
                        </div>
                        <div>
                            <p class="text-slate-500 text-sm mb-1">22. <?php echo htmlspecialchars($subjective[22]); ?></p>
                            <p class="text-white bg-gray-700/50 p-3 rounded-lg"><?php echo nl2br(htmlspecialchars($submission['q22_text'] ?? '—')); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <?php if ($show_form): ?>
    <!-- Pre-evaluation start modal -->
    <div id="pre_eval_modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70">
        <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-2xl max-w-md w-full p-6">
            <h2 class="text-xl font-bold text-white mb-3">Pre-Evaluation</h2>
            <p class="text-[#0a192f] mb-6">You must complete this test within 15 minutes. If the time expires, the form will be automatically submitted.</p>
            <div class="flex gap-3 justify-end">
                <button type="button" id="modal_cancel" class="px-5 py-2.5 bg-gray-600 hover:bg-gray-500 text-white rounded-lg font-medium transition">Cancel</button>
                <button type="button" id="modal_ok" class="px-5 py-2.5 bg-yellow-600 hover:bg-yellow-500 text-gray-900 rounded-lg font-medium transition">OK</button>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var form = document.getElementById('evaluation_form');
        var modal = document.getElementById('pre_eval_modal');
        var timerDisplay = document.getElementById('timer_display');
        var timerText = document.getElementById('timer_text');
        if (!form || !modal) return;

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
            timerId = null;
            // Do NOT disable form fields before submit: disabled fields are not sent in POST,
            // which would cause the server to receive no answers and save total_marks = 0.
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'auto_submit';
            input.value = '1';
            form.appendChild(input);
            form.submit();
        }

        function startTimer() {
            remaining = totalSeconds;
            timerText.textContent = formatTime(remaining);
            timerDisplay.classList.remove('hidden');
            timerDisplay.classList.add('flex');
            timerId = setInterval(function() {
                remaining--;
                timerText.textContent = formatTime(remaining);
                if (remaining <= 0) {
                    clearInterval(timerId);
                    timerId = null;
                    doAutoSubmit();
                }
            }, 1000);
        }

        document.getElementById('modal_ok').addEventListener('click', function() {
            modal.classList.add('hidden');
            startTimer();
        });

        document.getElementById('modal_cancel').addEventListener('click', function() {
            window.location.href = 'intern_dashboard.php';
        });
    })();
    </script>
    <?php endif; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>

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
