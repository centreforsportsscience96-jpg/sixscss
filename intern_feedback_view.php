<?php
/**
 * Read-only view of the logged-in intern's submitted program feedback.
 */
require_once __DIR__ . '/includes/session_init.php';

if (!rbac_session_is_intern()) {
    header('Location: login.html');
    exit;
}

$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header('Location: intern_attendance.php');
    exit;
}

$reg_id = (int) ($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    header('Location: intern_dashboard.php');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    http_response_code(500);
    echo 'Database connection failed.';
    exit;
}
$conn->set_charset('utf8mb4');

require_once __DIR__ . '/includes/intern_feedback_db.php';
intern_feedback_ensure_tables($conn);

$stmt = $conn->prepare(
    'SELECT s.id, s.answers_json, s.submitted_at, f.title AS form_title, f.description AS form_description, f.questions_json '
    . 'FROM intern_feedback_submissions s '
    . 'INNER JOIN intern_feedback_forms f ON f.id = s.form_id '
    . 'WHERE s.registration_id = ? '
    . 'ORDER BY s.submitted_at DESC, s.id DESC LIMIT 1'
);
$stmt->bind_param('i', $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if (!$row) {
    header('Location: intern_internship_program.php#feedback');
    exit;
}

$qlist = json_decode((string)($row['questions_json'] ?? '[]'), true);
if (!is_array($qlist)) {
    $qlist = [];
}
$ans = json_decode((string)($row['answers_json'] ?? '{}'), true);
if (!is_array($ans)) {
    $ans = [];
}

$submitted_ts = strtotime((string)($row['submitted_at'] ?? ''));
$submitted_disp = $submitted_ts ? date('M j, Y g:i A', $submitted_ts) : '';

$intern_nav_active = 'program';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Your feedback | Internship Program</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative font-sans">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php require_once __DIR__ . '/includes/intern_header.php'; ?>

            <div class="max-w-2xl mx-auto w-full">
                <a href="intern_internship_program.php#feedback" class="inline-flex items-center text-sm font-semibold text-[#673ab7] hover:text-violet-900 mb-4">&larr; Back to Internship Program</a>
                <h1 class="text-2xl font-bold text-[#0a192f] mb-1">Submitted feedback</h1>
                <p class="text-slate-500 text-sm mb-6">Read-only copy of what you submitted.</p>

                <div class="rounded-2xl overflow-hidden shadow-sm border border-violet-200 bg-white">
                    <div class="bg-[#673ab7] text-white px-6 py-4">
                        <h2 class="text-lg font-bold"><?php echo htmlspecialchars($row['form_title'] ?: 'Program feedback'); ?></h2>
                        <?php if (!empty($row['form_description'])): ?>
                            <p class="text-sm text-violet-100 mt-1"><?php echo nl2br(htmlspecialchars((string)$row['form_description'])); ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-violet-200 font-semibold mt-2"><?php echo htmlspecialchars($submitted_disp); ?></p>
                    </div>
                    <div class="p-6 space-y-5">
                        <?php foreach ($qlist as $q): ?>
                            <?php if (!is_array($q) || empty($q['id'])) {
                                continue;
                            } ?>
                            <?php
                            $qid = (string)$q['id'];
                            $label = trim((string)($q['title'] ?? 'Question')) ?: 'Question';
                            $val = $ans[$qid] ?? null;
                            $display = '';
                            if (is_array($val)) {
                                $display = implode(', ', array_map('strval', $val));
                            } elseif ($val !== null && $val !== '') {
                                $display = (string)$val;
                            } else {
                                $display = '—';
                            }
                            ?>
                            <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/60">
                                <p class="text-sm font-bold text-[#0a192f]"><?php echo htmlspecialchars($label); ?></p>
                                <p class="mt-2 text-sm text-slate-700 whitespace-pre-wrap"><?php echo htmlspecialchars($display); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>
</body>
</html>
