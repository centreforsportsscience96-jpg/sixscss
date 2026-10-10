<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !(rbac_user_is_specialist_equivalent() || rbac_session_has_it_console_access())) {
    header("Location: login.html");
    exit;
}

$recall_id = (int)($_GET['recall_id'] ?? 0);
if ($recall_id <= 0) {
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');

$conn->query("CREATE TABLE IF NOT EXISTS nutrition_dietary_recall_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recall_id INT NOT NULL,
    field_key VARCHAR(80) NOT NULL,
    comment_text TEXT NOT NULL,
    commented_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_recall_field (recall_id, field_key),
    INDEX idx_recall_comments_recall (recall_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$rq = $conn->prepare("SELECT r.*, reg.full_name AS registration_name FROM nutrition_dietary_recalls r LEFT JOIN registrations reg ON reg.id = r.registration_id WHERE r.id = ? LIMIT 1");
$rq->bind_param("i", $recall_id);
$rq->execute();
$recall = $rq->get_result()->fetch_assoc() ?: null;
$rq->close();
if (!$recall) {
    $conn->close();
    http_response_code(404);
    echo "Dietary recall not found.";
    exit;
}

// Authorization: the specialist who sent it, an IT console user, or any Nutrition-mapped specialist/HOD may review.
$is_authorized = rbac_session_has_it_console_access();
if (!$is_authorized) {
    $user_id = (int)($_SESSION['user_id'] ?? 0);
    $st = $conn->prepare("
        SELECT s.staff_id, COALESCE(d.name, s.department, '') AS dept_name
        FROM staff s
        INNER JOIN users u ON u.id = s.user_id
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ? AND u.role IN ('Specialist','Centre Head')
        LIMIT 1
    ");
    if ($st) {
        $st->bind_param("i", $user_id);
        $st->execute();
        $spec = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
        if ($spec) {
            $staff_id = (int)$spec['staff_id'];
            if (dept_session_kind_matches_name('nutrition', (string)$spec['dept_name'])) {
                $is_authorized = true;
            } else {
                foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped) {
                    if (dept_session_kind_matches_name('nutrition', (string)($mapped['name'] ?? ''))) {
                        $is_authorized = true;
                        break;
                    }
                }
            }
        }
    }
}
if (!$is_authorized) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: this module is only for Nutrition specialists.";
    exit;
}

$comments = [];
$cq = $conn->prepare("SELECT field_key, comment_text FROM nutrition_dietary_recall_comments WHERE recall_id = ?");
$cq->bind_param("i", $recall_id);
$cq->execute();
$cres = $cq->get_result();
while ($cres && ($crow = $cres->fetch_assoc())) {
    $comments[$crow['field_key']] = $crow['comment_text'];
}
$cq->close();
$conn->close();

function rv(array $arr, string $key): string
{
    return htmlspecialchars((string)($arr[$key] ?? ''), ENT_QUOTES, 'UTF-8');
}

$FIELDS = [
    ['client_name', 'Name'],
    ['recall_date', 'Date'],
    ['height_cm', 'Height'],
    ['weight_kg', 'Weight'],
    ['sport_reason', 'Sport / Reason for Referral'],
    ['age_gender', 'Age / Gender'],
];
$MEALS = [
    ['early_morning', 'Early Morning'],
    ['breakfast', 'Breakfast'],
    ['mid_morning_snack', 'Mid-Morning Snack'],
    ['lunch', 'Lunch'],
    ['evening_snack', 'Evening Snack'],
    ['dinner', 'Dinner'],
    ['total_fluid_intake', 'Total fluid intake throughout the day'],
    ['training_sessions', 'Training Sessions'],
];
$patient_name = (string)($recall['registration_name'] ?? $recall['client_name'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dietary Recall Review — <?php echo htmlspecialchars($patient_name); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .field-row { background:rgba(255,255,255,.9); border:1px solid #e2e8f0; border-radius:1rem; padding:1.25rem; margin-bottom:1rem; }
        .comment-box { width:100%; padding:.5rem .7rem; border:1px solid #fbbf24; border-radius:.6rem; font-size:.8rem; background:#fffbeb; }
        .comment-box:focus { outline:none; border-color:#f59e0b; box-shadow:0 0 0 2px rgba(245,158,11,.15); }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">
    <div class="max-w-4xl mx-auto p-4 md:p-8">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-black">Dietary Recall Review</h1>
                <p class="text-sm text-slate-500"><?php echo htmlspecialchars($patient_name); ?> · Submitted <?php echo htmlspecialchars((string)$recall['submitted_at']); ?></p>
            </div>
            <a href="nutrition_session_report.php?registration_id=<?php echo (int)$recall['registration_id']; ?>" class="px-4 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50">&larr; Back to Nutrition Report</a>
        </div>

        <p class="text-xs text-slate-500 mb-4">Each field below shows the value the client entered. Add a comment on any field to record your clinical interpretation or a note for the athlete's file — comments save automatically per field.</p>

        <?php foreach ($FIELDS as $f): ?>
            <?php [$key, $label] = $f; ?>
            <div class="field-row">
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1"><?php echo htmlspecialchars($label); ?></p>
                <p class="text-sm font-bold text-[#0a192f] mb-3"><?php echo rv($recall, $key) !== '' ? rv($recall, $key) : '<span class="text-slate-300 font-normal">— not provided —</span>'; ?></p>
                <textarea class="comment-box js-recall-comment" data-field-key="<?php echo $key; ?>" rows="2" placeholder="Add a comment on this value…"><?php echo htmlspecialchars($comments[$key] ?? ''); ?></textarea>
            </div>
        <?php endforeach; ?>

        <div class="mt-6 mb-2">
            <p class="text-xs font-black text-slate-500 uppercase tracking-widest">Food / Diet Intake</p>
        </div>
        <?php foreach ($MEALS as $m): ?>
            <?php [$key, $label] = $m; ?>
            <div class="field-row">
                <div class="flex items-center justify-between mb-1">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest"><?php echo htmlspecialchars($label); ?></p>
                    <?php if (rv($recall, 'meal_time_' . $key) !== ''): ?>
                        <span class="text-[10px] font-bold text-slate-400"><?php echo rv($recall, 'meal_time_' . $key); ?></span>
                    <?php endif; ?>
                </div>
                <p class="text-sm font-medium text-[#0a192f] mb-3 whitespace-pre-wrap"><?php echo rv($recall, 'meal_' . $key) !== '' ? rv($recall, 'meal_' . $key) : '<span class="text-slate-300">— not recorded —</span>'; ?></p>
                <textarea class="comment-box js-recall-comment" data-field-key="meal_<?php echo $key; ?>" rows="2" placeholder="Add a comment on this meal…"><?php echo htmlspecialchars($comments['meal_' . $key] ?? ''); ?></textarea>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="recallReviewToast" class="hidden fixed bottom-6 right-6 px-4 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest shadow-xl"></div>

    <script>
        var RECALL_ID = <?php echo (int)$recall_id; ?>;
        var toast = document.getElementById('recallReviewToast');
        function showToast(text, ok) {
            toast.textContent = text;
            toast.className = 'fixed bottom-6 right-6 px-4 py-2.5 rounded-xl text-xs font-black uppercase tracking-widest shadow-xl ' + (ok ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white');
            toast.classList.remove('hidden');
            setTimeout(function () { toast.classList.add('hidden'); }, 2000);
        }
        var saveTimers = {};
        document.querySelectorAll('.js-recall-comment').forEach(function (el) {
            el.addEventListener('input', function () {
                var fieldKey = el.getAttribute('data-field-key');
                clearTimeout(saveTimers[fieldKey]);
                saveTimers[fieldKey] = setTimeout(function () {
                    var fd = new FormData();
                    fd.append('action', 'save_comment');
                    fd.append('recall_id', RECALL_ID);
                    fd.append('field_key', fieldKey);
                    fd.append('comment_text', el.value);
                    fetch('ajax_nutrition_recall.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (d) { showToast(d.ok ? 'Comment saved' : (d.message || 'Failed to save'), !!d.ok); })
                        .catch(function () { showToast('Network error', false); });
                }, 700);
            });
        });
    </script>
</body>
</html>
