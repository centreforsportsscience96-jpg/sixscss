<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    header('Location: login.html');
    exit;
}

$registration_id = (int)($_GET['registration_id'] ?? 0);
if ($registration_id <= 0) {
    header('Location: central_scheduler.php');
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    $registration = null;
    $notes = [];
} else {
    $registration = null;
    $reg_row = $conn->query("SELECT full_name, category, sport_type, visit_purpose, referred_to_department FROM registrations WHERE id = " . (int)$registration_id . " LIMIT 1");
    if ($reg_row && $reg_row->num_rows > 0) {
        $registration = $reg_row->fetch_assoc();
    }
    $notes = [];
    $tbl = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($tbl && $tbl->num_rows > 0) {
        $col_ref = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
        if (!$col_ref || $col_ref->num_rows === 0) {
            $conn->query("ALTER TABLE counselling_notes ADD COLUMN refer_to_department VARCHAR(100) NULL AFTER note_text");
        }
        $has_form = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'")->num_rows > 0;
        $cols = "cn.id, cn.note_date, cn.note_text, cn.refer_to_department, cn.created_at";
        if ($has_form) $cols .= ", cn.form_data";
        $stmt = $conn->prepare("SELECT $cols, s.full_name AS specialist_name FROM counselling_notes cn LEFT JOIN staff s ON s.staff_id = cn.staff_id WHERE cn.registration_id = ? ORDER BY cn.note_date DESC, cn.created_at DESC");
        if ($stmt) {
            $stmt->bind_param("i", $registration_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $note = [
                    'note_date' => $row['note_date'],
                    'note_text' => $row['note_text'] ?? '',
                    'refer_to_department' => $row['refer_to_department'] ?? '',
                    'specialist_name' => $row['specialist_name'] ?? '—',
                    'created_at' => $row['created_at'],
                ];
                if ($has_form && !empty($row['form_data'])) {
                    $note['form_data'] = is_string($row['form_data']) ? json_decode($row['form_data'], true) : $row['form_data'];
                }
                $notes[] = $note;
            }
            $stmt->close();
        }
    }
    $conn->close();
}

function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function nl2($s) { return nl2br(esc($s)); }
$role_sess = $_SESSION['role'] ?? '';
if (rbac_user_is_specialist_equivalent($role_sess) || $role_sess === 'Department Head') {
    $back_url = 'specialist_dashboard.php#counsellor';
} elseif (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'central_scheduler') !== false) {
    $back_url = 'central_scheduler.php';
} elseif (in_array($role_sess, ['Admin', 'Super Admin', 'IT Support', 'Frontdesk'], true)) {
    $back_url = 'admin_dashboard.php';
} else {
    $back_url = 'central_scheduler.php';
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
    <title>Counselling notes – <?php echo esc($registration['full_name'] ?? 'Registration'); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
    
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
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen p-6 relative">
    <div class="max-w-3xl mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Counselling notes</h1>
            <a href="<?php echo esc($back_url); ?>" class="px-4 py-2 rounded-lg border border-slate-600 text-slate-300 hover:bg-slate-700 transition">← Back</a>
        </div>
        <p class="text-slate-400 text-sm mb-6"><?php echo esc($registration['full_name'] ?? 'Registration #' . $registration_id); ?></p>

        <?php if ($registration): ?>
        <div class="mb-6 p-4 bg-[#f4f7fb]/50 border border-slate-600 rounded-xl text-sm">
            <div class="font-medium text-slate-400 uppercase tracking-wider mb-2">Registration</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-slate-300">
                <?php if (!empty($registration['category'])): ?><div><span class="text-slate-500">Category:</span> <?php echo esc($registration['category']); ?></div><?php endif; ?>
                <?php if (!empty($registration['sport_type'])): ?><div><span class="text-slate-500">Sport:</span> <?php echo esc($registration['sport_type']); ?></div><?php endif; ?>
                <?php if (!empty($registration['visit_purpose'])): ?><div><span class="text-slate-500">Visit purpose:</span> <?php echo esc($registration['visit_purpose']); ?></div><?php endif; ?>
                <?php if (!empty($registration['referred_to_department'])): ?><div><span class="text-cyan-400">Referred to:</span> <?php echo esc($registration['referred_to_department']); ?></div><?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (empty($notes)): ?>
            <p class="text-slate-500">No counselling notes yet for this registration.</p>
        <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($notes as $n): ?>
                    <?php
                    $dateStr = $n['note_date'] ? date('M j, Y', strtotime($n['note_date'])) : '—';
                    $referDept = $n['refer_to_department'] ?? '';
                    $form_data = $n['form_data'] ?? null;
                    ?>
                    <div class="border border-slate-600 rounded-lg p-4 bg-[#f4f7fb]/50">
                        <div class="flex justify-between text-sm text-slate-400 mb-2">
                            <span><?php echo esc($dateStr); ?></span>
                            <span><?php echo esc($n['specialist_name'] ?? '—'); ?></span>
                        </div>
                        <?php if ($referDept): ?>
                        <div class="text-cyan-400 text-sm mb-2 font-medium">Referred to: <?php echo esc($referDept); ?></div>
                        <?php endif; ?>
                        <div class="text-slate-300 text-sm"><?php echo nl2($n['note_text'] ?: '—'); ?></div>
                        <?php if ($form_data && is_array($form_data)): ?>
                        <div class="mt-3 pt-3 border-t border-slate-600 text-sm space-y-2">
                            <?php
                            $pkg = isset($form_data['selected_package']) ? trim((string)$form_data['selected_package']) : '';
                            if ($pkg !== ''):
                                if ($pkg === 'Custom_Package') {
                                    $pkgDisplay = trim((string) ($form_data['custom_package_name'] ?? ''));
                                    if ($pkgDisplay === '') {
                                        $pkgDisplay = 'Custom package';
                                    }
                                    $cpPhys = (int) ($form_data['custom_physio_total'] ?? 0);
                                    $cpSnc = (int) ($form_data['custom_snc_total'] ?? 0);
                                    $cpPsych = (int) ($form_data['custom_psych_total'] ?? 0);
                                    $cpDays = (int) ($form_data['custom_package_validity_days'] ?? 30);
                                } else {
                                    $pkgDisplay = str_replace('_', ' ', $pkg);
                                }
                            ?>
                            <div class="p-4 rounded-lg bg-amber-900/30 border-2 border-amber-500/60">
                                <div class="text-amber-300 font-bold uppercase tracking-wider text-xs mb-1">Recommended package</div>
                                <div class="text-white font-semibold text-base"><?php echo esc($pkgDisplay); ?></div>
                                <?php if ($pkg === 'Custom_Package'): ?>
                                <div class="text-slate-300 text-sm mt-2 space-y-0.5">
                                    <div>Physio: <?php echo (int) $cpPhys; ?> · S&amp;C: <?php echo (int) $cpSnc; ?> · Psychology: <?php echo (int) $cpPsych; ?></div>
                                    <div>Validity: <?php echo max(1, $cpDays); ?> days</div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif;
                            $labels = ['occupation' => 'Occupation', 'other_occupation' => 'Other occupation', 'department' => 'Target department', 'physio_complaint' => 'Chief complaint', 'problem_type' => 'Type of problem', 'pain_area' => 'Pain area', 'medical_history' => 'Medical history', 'bio_assessment_category' => 'Biomechanics category', 'snc_category' => 'S&C category', 'snc_goals' => 'S&C goals', 'integrated_goals' => 'Integrated goals', 'referred_to' => 'Referred to department', 'counsellor_remarks' => 'Counsellor remarks'];
                            foreach (['occupation', 'other_occupation', 'department', 'physio_complaint', 'problem_type', 'pain_area', 'medical_history', 'bio_assessment_category', 'snc_category', 'snc_goals', 'integrated_goals', 'referred_to', 'counsellor_remarks'] as $k):
                                if (!array_key_exists($k, $form_data)) continue;
                                $v = $form_data[$k];
                                if (is_array($v)) $v = implode(', ', $v);
                                $v = trim((string)$v);
                                if ($v === '' || $v === '0') continue;
                                $label = isset($labels[$k]) ? $labels[$k] : $k;
                            ?>
                            <div><span class="text-slate-500"><?php echo esc($label); ?>:</span> <span class="text-slate-300"><?php echo nl2($v); ?></span></div>
                            <?php endforeach;
                            if (!empty($form_data['bio_tests']) && is_array($form_data['bio_tests'])): ?>
                            <div><span class="text-slate-500">Bio tests:</span> <span class="text-slate-300"><?php echo esc(implode(', ', $form_data['bio_tests'])); ?></span></div>
                            <?php endif;
                            if (!empty($form_data['psych_params']) && is_array($form_data['psych_params'])): ?>
                            <div><span class="text-slate-500">Psychology params:</span> <span class="text-slate-300"><?php echo esc(implode(', ', $form_data['psych_params'])); ?></span></div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>


