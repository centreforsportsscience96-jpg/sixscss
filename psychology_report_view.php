<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$role = trim((string) ($_SESSION['role'] ?? ''));
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$report_id = (int) ($_GET['report_id'] ?? 0);
$source = trim((string) ($_GET['source'] ?? 'athlete_reports'));

if ($report_id <= 0) {
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}

if (!in_array($role, ['Athlete', 'Visitor'], true)) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
dept_session_ensure_report_department_column($conn, 'psychology_session_reports');

$stmtReg = $conn->prepare("SELECT r.id, r.full_name FROM registrations r INNER JOIN users u ON LOWER(TRIM(COALESCE(r.email, ''))) = LOWER(TRIM(COALESCE(u.username, ''))) WHERE u.id = ? AND u.role IN ('Athlete', 'Visitor') AND LOWER(TRIM(COALESCE(r.category, ''))) IN ('athlete', 'special_athlete', 'visitor') AND (r.project_id IS NULL OR r.project_id = 0) ORDER BY r.reg_date DESC LIMIT 1");
if (!$stmtReg) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}
$stmtReg->bind_param('i', $user_id);
$stmtReg->execute();
$regRow = $stmtReg->get_result()->fetch_assoc();
$stmtReg->close();
$reg_id = (int) ($regRow['id'] ?? 0);
if ($reg_id <= 0) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}

$tbl = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}

$rq = $conn->prepare('
    SELECT psr.id, psr.report_payload, psr.created_at, psr.appointment_id, psr.department_id, psr.specialist_id, COALESCE(s.full_name, \'\') AS specialist_name
    FROM psychology_session_reports psr
    LEFT JOIN staff s ON s.staff_id = psr.specialist_id
    WHERE psr.id = ? AND psr.athlete_id = ? AND psr.specialist_id IS NOT NULL AND psr.specialist_id > 0
    LIMIT 1
');
$rq->bind_param('ii', $report_id, $reg_id);
$rq->execute();
$row = $rq->get_result()->fetch_assoc();
$rq->close();

if (!$row) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}

$dept_name = '';
$dept_id = (int) ($row['department_id'] ?? 0);
if ($dept_id > 0) {
    $dq = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
    if ($dq) {
        $dq->bind_param('i', $dept_id);
        $dq->execute();
        $dr = $dq->get_result()->fetch_assoc();
        $dq->close();
        $dept_name = trim((string) ($dr['name'] ?? ''));
    }
}
if ($dept_name === '') {
    [, $dept_name] = dept_session_resolve_department($conn, $reg_id, (int) ($row['specialist_id'] ?? 0), (int) ($row['appointment_id'] ?? 0));
}
$conn->close();
if ($dept_name !== '' && !dept_session_kind_matches_name('psych', $dept_name)) {
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}

$payload = [];
$raw = trim((string) ($row['report_payload'] ?? ''));
if ($raw !== '') {
    $d = json_decode($raw, true);
    if (is_array($d)) {
        $payload = $d;
    }
}

$athlete_name = (string) ($regRow['full_name'] ?? '');
$spec_name = trim((string) ($row['specialist_name'] ?? ''));
$back_url = 'athlete_dashboard.php?page=reports';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Psychology session report</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">
<div class="max-w-3xl mx-auto px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Psychology session report</h1>
            <p class="text-sm text-slate-500 mt-1">Report #<?php echo $report_id; ?><?php if ($athlete_name !== ''): ?> · <?php echo htmlspecialchars($athlete_name); ?><?php endif; ?></p>
        </div>
        <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50">Back</a>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm p-6 space-y-4">
        <p class="text-sm text-slate-600">
            <span class="font-semibold text-slate-800">Saved:</span> <?php echo htmlspecialchars((string) ($row['created_at'] ?? '')); ?>
            <?php if ($spec_name !== ''): ?>
                · <span class="font-semibold text-slate-800">Specialist:</span> <?php echo htmlspecialchars($spec_name); ?>
            <?php endif; ?>
        </p>
        <p class="text-xs text-slate-500">This is a read-only copy of the report your psychology specialist saved for you.</p>

        <?php if (empty($payload)): ?>
            <p class="text-slate-500 text-sm">No report details were stored for this entry.</p>
        <?php else: ?>
            <dl class="grid gap-3 text-sm border-t border-slate-100 pt-4">
                <?php foreach ($payload as $k => $v): ?>
                    <?php if (is_array($v)) {
                        continue;
                    } ?>
                    <div class="border-b border-slate-50 pb-3 last:border-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500"><?php echo htmlspecialchars((string) $k); ?></dt>
                        <dd class="mt-1 text-slate-800 whitespace-pre-wrap"><?php echo htmlspecialchars((string) $v); ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </div>
</div>
    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
</html>
