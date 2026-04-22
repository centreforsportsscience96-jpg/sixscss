<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

rbac_require_super_admin_or_director();

$athlete_id = (int)($_GET['athlete_id'] ?? 0);
$role = rbac_session_effective_role();
$dashboard_href = $role === 'Director' ? 'director_coach_colleges.php' : 'super_admin_coach_colleges.php';

if ($athlete_id <= 0) {
    header('Location: ' . $dashboard_href);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

$athlete = null;
$st = $conn->prepare('SELECT id, full_name, email, phone, sport_type, category FROM registrations WHERE id = ? LIMIT 1');
if ($st) {
    $st->bind_param('i', $athlete_id);
    $st->execute();
    $athlete = $st->get_result()->fetch_assoc();
    $st->close();
}

if (!$athlete) {
    $conn->close();
    header('Location: ' . $dashboard_href);
    exit;
}

$reports = [];
$push_report = static function (string $department, string $title, string $created_at, string $specialist) use (&$reports): void {
    $reports[] = [
        'department' => $department,
        'title' => $title,
        'created_at' => $created_at,
        'specialist' => $specialist,
        '_ts' => strtotime($created_at) ?: 0,
    ];
};

$tbl = $conn->query("SHOW TABLES LIKE 'physio_session_reports'");
$case_tbl = $conn->query("SHOW TABLES LIKE 'physio_cases'");
if ($tbl && $tbl->num_rows > 0 && $case_tbl && $case_tbl->num_rows > 0) {
    dept_session_ensure_report_department_column($conn, 'physio_session_reports');
    $status_col = $conn->query("SHOW COLUMNS FROM physio_session_reports LIKE 'report_status'");
    $status_expr = ($status_col && $status_col->num_rows > 0) ? "pr.report_status" : "'' AS report_status";
    $q = $conn->prepare("
        SELECT pr.id, pr.created_at, $status_expr, COALESCE(s.full_name, '') AS specialist_name
        FROM physio_session_reports pr
        INNER JOIN physio_cases pc ON pc.id = pr.case_id
        LEFT JOIN staff s ON s.staff_id = pc.specialist_id
        WHERE pc.athlete_id = ? AND pc.specialist_id IS NOT NULL AND pc.specialist_id > 0
        ORDER BY pr.created_at DESC
    ");
    if ($q) {
        $q->bind_param('i', $athlete_id);
        $q->execute();
        $rs = $q->get_result();
        while ($rs && ($row = $rs->fetch_assoc())) {
            $label = trim((string)($row['report_status'] ?? ''));
            $push_report('Physiotherapy', $label !== '' ? $label : 'Physiotherapy session', (string)($row['created_at'] ?? ''), (string)($row['specialist_name'] ?? ''));
        }
        $q->close();
    }
}

$tbl = $conn->query("SHOW TABLES LIKE 'snc_session_reports'");
if ($tbl && $tbl->num_rows > 0) {
    dept_session_ensure_report_department_column($conn, 'snc_session_reports');
    $type_col = $conn->query("SHOW COLUMNS FROM snc_session_reports LIKE 'training_type'");
    $type_expr = ($type_col && $type_col->num_rows > 0) ? "sr.training_type" : "'' AS training_type";
    $q = $conn->prepare("
        SELECT sr.id, sr.created_at, $type_expr, COALESCE(s.full_name, '') AS specialist_name
        FROM snc_session_reports sr
        LEFT JOIN staff s ON s.staff_id = sr.specialist_id
        WHERE sr.athlete_id = ? AND sr.specialist_id IS NOT NULL AND sr.specialist_id > 0
        ORDER BY sr.created_at DESC
    ");
    if ($q) {
        $q->bind_param('i', $athlete_id);
        $q->execute();
        $rs = $q->get_result();
        while ($rs && ($row = $rs->fetch_assoc())) {
            $label = trim((string)($row['training_type'] ?? ''));
            $push_report('Strength & Conditioning', $label !== '' ? str_replace('_', ' ', $label) : 'S&C session', (string)($row['created_at'] ?? ''), (string)($row['specialist_name'] ?? ''));
        }
        $q->close();
    }
}

$tbl = $conn->query("SHOW TABLES LIKE 'psychology_session_reports'");
if ($tbl && $tbl->num_rows > 0) {
    dept_session_ensure_report_department_column($conn, 'psychology_session_reports');
    $q = $conn->prepare("
        SELECT psr.id, psr.created_at, COALESCE(s.full_name, '') AS specialist_name
        FROM psychology_session_reports psr
        LEFT JOIN staff s ON s.staff_id = psr.specialist_id
        WHERE psr.athlete_id = ? AND psr.specialist_id IS NOT NULL AND psr.specialist_id > 0
        ORDER BY psr.created_at DESC
    ");
    if ($q) {
        $q->bind_param('i', $athlete_id);
        $q->execute();
        $rs = $q->get_result();
        while ($rs && ($row = $rs->fetch_assoc())) {
            $push_report('Psychology', 'Psychology session', (string)($row['created_at'] ?? ''), (string)($row['specialist_name'] ?? ''));
        }
        $q->close();
    }
}

$tbl = $conn->query("SHOW TABLES LIKE 'biomech_reports'");
$case_tbl = $conn->query("SHOW TABLES LIKE 'biomech_cases'");
if ($tbl && $tbl->num_rows > 0 && $case_tbl && $case_tbl->num_rows > 0) {
    $q = $conn->prepare("
        SELECT bc.id AS case_id, br.created_at, COALESCE(s.full_name, '') AS specialist_name
        FROM biomech_reports br
        INNER JOIN biomech_cases bc ON bc.id = br.case_id
        LEFT JOIN staff s ON s.staff_id = bc.specialist_id
        WHERE bc.athlete_id = ?
        ORDER BY br.created_at DESC
    ");
    if ($q) {
        $q->bind_param('i', $athlete_id);
        $q->execute();
        $rs = $q->get_result();
        while ($rs && ($row = $rs->fetch_assoc())) {
            $push_report('Biomechanics', 'Biomechanics report', (string)($row['created_at'] ?? ''), (string)($row['specialist_name'] ?? ''));
        }
        $q->close();
    }
}

usort($reports, static fn(array $a, array $b): int => $b['_ts'] <=> $a['_ts']);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Athlete Reports</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">
    <main class="max-w-6xl mx-auto px-4 py-8">
        <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-black text-slate-900">Specialist Reports</h1>
                <p class="text-sm text-slate-500 mt-1"><?php echo htmlspecialchars((string)$athlete['full_name']); ?><?php if (!empty($athlete['sport_type'])): ?> · <?php echo htmlspecialchars((string)$athlete['sport_type']); ?><?php endif; ?></p>
            </div>
            <a href="<?php echo htmlspecialchars($dashboard_href, ENT_QUOTES, 'UTF-8'); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 text-sm font-bold hover:bg-slate-100">Back</a>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider">
                    <tr>
                        <th class="px-4 py-3 text-left">Department</th>
                        <th class="px-4 py-3 text-left">Report</th>
                        <th class="px-4 py-3 text-left">Specialist</th>
                        <th class="px-4 py-3 text-left">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (!empty($reports)): ?>
                        <?php foreach ($reports as $report): ?>
                            <tr class="hover:bg-blue-50/40">
                                <td class="px-4 py-3 font-bold text-slate-800"><?php echo htmlspecialchars($report['department']); ?></td>
                                <td class="px-4 py-3 text-slate-700"><?php echo htmlspecialchars($report['title']); ?></td>
                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($report['specialist'] !== '' ? $report['specialist'] : '-'); ?></td>
                                <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($report['created_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="px-4 py-12 text-center text-slate-400 font-semibold">No specialist reports found for this athlete yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
