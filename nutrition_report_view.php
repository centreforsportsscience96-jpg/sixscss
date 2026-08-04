<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/nutrition_report_fields.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$role = trim((string) ($_SESSION['role'] ?? ''));
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$report_id = (int) ($_GET['report_id'] ?? 0);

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
dept_session_ensure_report_department_column($conn, 'nutrition_session_reports');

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

$tbl = $conn->query("SHOW TABLES LIKE 'nutrition_session_reports'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->close();
    header('Location: athlete_dashboard.php?page=reports');
    exit;
}

$rq = $conn->prepare('
    SELECT nsr.id, nsr.report_payload, nsr.created_at, nsr.appointment_id, nsr.department_id, nsr.specialist_id, COALESCE(s.full_name, \'\') AS specialist_name
    FROM nutrition_session_reports nsr
    LEFT JOIN staff s ON s.staff_id = nsr.specialist_id
    WHERE nsr.id = ? AND nsr.athlete_id = ? AND nsr.specialist_id IS NOT NULL AND nsr.specialist_id > 0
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
    $dept_name = dept_session_department_name_by_id($conn, $dept_id);
}
if ($dept_name === '' && (int)($row['appointment_id'] ?? 0) > 0) {
    [, $dept_name] = dept_session_appointment_department($conn, (int)($row['appointment_id'] ?? 0));
}
$conn->close();
if ($dept_name !== '' && !dept_session_kind_matches_name('nutrition', $dept_name)) {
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

function nrv(array $arr, string $key): string
{
    $v = trim((string)($arr[$key] ?? ''));
    return $v !== '' ? htmlspecialchars($v, ENT_QUOTES, 'UTF-8') : '—';
}

$FORM_SECTIONS = nutrition_report_form_sections();
$ANTHRO_ROWS = nutrition_report_anthro_rows();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nutrition session report</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .field-label { display:block; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#94a3b8; margin-bottom:2px; }
        .section-card { background:#fff; border:1px solid #e2e8f0; border-radius:1.25rem; padding:1.5rem; margin-bottom:1.5rem; }
        .section-title { font-size:.95rem; font-weight:900; color:#0f172a; margin-bottom:1rem; padding-bottom:.5rem; border-bottom:2px solid #0f172a; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">
<div class="max-w-3xl mx-auto px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Nutrition session report</h1>
            <p class="text-sm text-slate-500 mt-1">
                <?php echo htmlspecialchars($athlete_name); ?> · <?php echo htmlspecialchars((string)$row['created_at']); ?>
                <?php if ($spec_name !== ''): ?> · Nutritionist: <?php echo htmlspecialchars($spec_name); ?><?php endif; ?>
            </p>
        </div>
        <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50">Back</a>
    </div>

    <?php foreach ($FORM_SECTIONS as $section): ?>
        <div class="section-card">
            <p class="section-title"><?php echo htmlspecialchars($section['title']); ?></p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($section['fields'] as $f): ?>
                    <?php $key = $f[0]; $label = $f[1]; $wide = ($f[2] === 'textarea'); ?>
                    <div class="<?php echo $wide ? 'md:col-span-2' : ''; ?>">
                        <span class="field-label"><?php echo htmlspecialchars($label); ?></span>
                        <p class="text-sm font-medium text-slate-800 whitespace-pre-wrap"><?php echo nrv($payload, $key); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($section['title'] === 'Section C — Medical & Training History'): ?>
        </div>
        <div class="section-card">
            <p class="section-title">Section D — Anthropometry (ISAK Protocol, Percentile-Referenced)</p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                            <th class="p-2">Measurement</th>
                            <th class="p-2">Value</th>
                            <th class="p-2">Units</th>
                            <th class="p-2">Percentile / Z-score</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($ANTHRO_ROWS as $arow): ?>
                            <?php [$rkey, $rlabel, $unit] = $arow; ?>
                            <tr>
                                <td class="p-2 font-bold text-slate-800"><?php echo htmlspecialchars($rlabel); ?></td>
                                <td class="p-2"><?php echo nrv($payload, 'anthro_' . $rkey . '_value'); ?></td>
                                <td class="p-2 text-slate-500 font-semibold"><?php echo htmlspecialchars($unit); ?></td>
                                <td class="p-2"><?php echo nrv($payload, 'anthro_' . $rkey . '_percentile'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
