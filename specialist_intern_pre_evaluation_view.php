<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$reg_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
if ($reg_id <= 0) {
    header("Location: specialist_interns.php");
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
if ($conn->connect_error) { header("Location: specialist_interns.php"); exit; }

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
    header("Location: specialist_interns.php");
    exit;
}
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
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        @supports (padding-top: env(safe-area-inset-top)) {
            body { padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom); padding-left: env(safe-area-inset-left); padding-right: env(safe-area-inset-right); }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php
    $nav_active = 'interns';
    include __DIR__ . '/includes/specialist_sidebar.php';
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <header class="h-[100px] min-h-[100px] specialist-header bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative px-6 flex justify-between items-center shrink-0" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Pre-Evaluation – <?php echo htmlspecialchars($intern['full_name']); ?></h1>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1"><?php echo htmlspecialchars($intern['batch_code'] ?? ''); ?> · Submitted <?php echo date('M j, Y g:i A', strtotime($submission['submitted_at'])); ?></p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="specialist_interns.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 rounded-lg font-medium transition text-sm">← Interns</a>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto overflow-x-hidden p-6 md:p-8 max-w-3xl min-w-0">
            <div class="mb-6 p-6 bg-slate-800 border border-slate-700 rounded-2xl shadow-xl">
                <p class="text-xs font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Evaluation Marks</p>
                <div class="flex items-center gap-3">
                    <span class="text-4xl font-black text-emerald-400"><?php echo (int)$submission['total_marks']; ?></span>
                    <span class="text-xl font-bold text-slate-500">/ 20</span>
                </div>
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
                                <?php if ($right) echo ' ✓'; else echo ' (Correct: ' . ($correct[(string)$num] ?? '') . ')'; ?>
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
        </div>
    </main>
</body>
</html>
