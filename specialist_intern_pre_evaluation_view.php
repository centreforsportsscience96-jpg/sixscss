<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$reg_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
if ($reg_id <= 0) {
    header("Location: specialist_interns_list.php");
    exit;
}

$data = include __DIR__ . '/intern_pre_evaluation_data.php';
$correct = $data['correct'];
$sections = $data['sections'];
$subjective = $data['subjective'];

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { header("Location: specialist_interns_list.php"); exit; }

$intern = null;
$stmt = $conn->prepare("SELECT id, full_name, batch_code FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
$stmt->bind_param("i", $reg_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res && $res->num_rows > 0) $intern = $res->fetch_assoc();
$stmt->close();

$submission = null;
if ($intern) {
    $stmt = $conn->prepare("SELECT * FROM intern_pre_evaluation WHERE registration_id = ?");
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) $submission = $res->fetch_assoc();
    $stmt->close();
}
$conn->close();

if (!$intern || !$submission) {
    header("Location: specialist_interns_list.php");
    exit;
}
$active_role = 'Specialist';
$nav_active = 'interns';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Pre-Evaluation – <?php echo htmlspecialchars($intern['full_name']); ?> | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    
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


    <?php require_once __DIR__ . '/includes/specialist_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-4 flex justify-between items-center">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden flex-shrink-0 mr-2 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            
            <div>
                <h1 class="text-xl font-bold">Pre-Evaluation – <?php echo htmlspecialchars($intern['full_name']); ?></h1>
                <p class="text-gray-400 text-sm"><?php echo htmlspecialchars($intern['batch_code'] ?? ''); ?> · Submitted <?php echo date('M j, Y g:i A', strtotime($submission['submitted_at'])); ?></p>
            </div>
            <a href="specialist_interns.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition text-sm">← Interns</a>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-6 md:p-8 max-w-3xl min-w-0">
            <div class="mb-6 p-4 bg-gray-800 border border-gray-700 rounded-xl">
                <p class="text-xl font-bold text-yellow-400">Marks: <?php echo (int)$submission['total_marks']; ?> / 20</p>
            </div>
            <div class="space-y-6">
                <?php foreach ($sections as $sec): ?>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-4"><?php echo htmlspecialchars($sec['title']); ?></h2>
                    <dl class="space-y-3">
                        <?php foreach ($sec['questions'] as $num => $q):
                            $ans = $submission['q' . $num] ?? '';
                            $right = isset($correct[(string)$num]) && $ans === $correct[(string)$num];
                            $optLabel = $ans && isset($q['options'][$ans]) ? $q['options'][$ans] : $ans;
                        ?>
                        <div class="py-3 border-b border-gray-700/50 min-w-0">
                            <dt class="text-gray-400 text-sm mb-1 break-words"><?php echo (int)$num; ?>. <?php echo htmlspecialchars($q['text']); ?></dt>
                            <dd class="<?php echo $right ? 'text-green-400' : 'text-red-400'; ?> text-sm break-words">
                                <?php echo htmlspecialchars($ans ? $ans . '. ' . $optLabel : '—'); ?>
                                <?php if ($right) echo ' ✓'; else echo ' (Correct: ' . ($correct[(string)$num] ?? '') . ')'; ?>
                            </dd>
                        </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
                <?php endforeach; ?>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-4">SECTION 6: Subjective</h2>
                    <div class="space-y-4">
                        <div>
                            <p class="text-gray-400 text-sm mb-1">21. <?php echo htmlspecialchars($subjective[21]); ?></p>
                            <p class="text-white bg-gray-700/50 p-3 rounded-lg"><?php echo nl2br(htmlspecialchars($submission['q21_text'] ?? '—')); ?></p>
                        </div>
                        <div>
                            <p class="text-gray-400 text-sm mb-1">22. <?php echo htmlspecialchars($subjective[22]); ?></p>
                            <p class="text-white bg-gray-700/50 p-3 rounded-lg"><?php echo nl2br(htmlspecialchars($submission['q22_text'] ?? '—')); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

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

