<?php
/**
 * Internship coordinator: read-only view of a completed weekly assessment for an intern.
 */
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/intern_weekly_evaluation_detail_helpers.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');
$has_coordinator_permission = false;
if ($user_id > 0 && !$is_super_admin) {
    $cx = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
    if (!$cx->connect_error) {
        $p = $cx->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) {
            $has_coordinator_permission = true;
        }
        $cx->close();
    }
}
if (!$is_super_admin && !$has_coordinator_permission && !rbac_is_super_user_admin_view()) {
    $eff = rbac_session_effective_role();
    header('Location: ' . ($eff === 'Admin' ? 'admin_dashboard.php' : 'specialist_dashboard.php'));
    exit;
}

$reg_id = (int) ($_GET['registration_id'] ?? 0);
$type = isset($_GET['type']) ? trim((string) $_GET['type']) : '';
$id = (int) ($_GET['id'] ?? 0);

$tables = intern_weekly_evaluation_type_tables();
$titles = intern_weekly_evaluation_type_titles();
if ($reg_id <= 0 || $id <= 0 || !isset($tables[$type])) {
    header('Location: internship_coordinator.php');
    exit;
}

$table = $tables[$type];
$title = $titles[$type];

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    header('Location: internship_coordinator.php');
    exit;
}
$conn->set_charset('utf8mb4');

$st = $conn->prepare('SELECT id, full_name FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,\'\'))) = \'intern\' LIMIT 1');
$st->bind_param('i', $reg_id);
$st->execute();
$intern = $st->get_result()->fetch_assoc();
$st->close();
if (!$intern) {
    $conn->close();
    header('Location: internship_coordinator.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM `{$table}` WHERE id = ? AND registration_id = ? LIMIT 1");
$stmt->bind_param('ii', $id, $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if (!$row) {
    header('Location: internship_coordinator.php');
    exit;
}
// Match coordinator table: only “completed” rows have a final score saved
if ($row['final_score'] === null || $row['final_score'] === '') {
    header('Location: internship_coordinator.php');
    exit;
}

$intern_name = htmlspecialchars($intern['full_name'] ?? 'Intern', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly assessment | Coordinator</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-amber-500/10 blur-[120px] pointer-events-none z-0"></div>

    <header class="relative z-10 bg-white/90 backdrop-blur border-b border-slate-200 px-4 py-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="text-amber-600 text-xl">⚡</span>
            <span class="font-bold text-slate-800">Internship Coordinator</span>
        </div>
        <a href="internship_coordinator.php" class="text-sm font-semibold text-amber-700 hover:text-amber-900 border border-amber-200 bg-amber-50 px-4 py-2 rounded-lg transition">← Back to coordinator</a>
    </header>

    <main class="relative z-10 max-w-3xl mx-auto px-4 py-8">
        <p class="text-sm text-slate-500 mb-1"><?php echo $intern_name; ?></p>
        <h1 class="text-2xl font-bold text-[#0a192f] mb-1"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
        <p class="text-slate-500 text-sm mb-6">Week <?php echo htmlspecialchars((string) ($row['week_number'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
            <?php if (!empty($row['mentor_name'])): ?> · Mentor: <?php echo htmlspecialchars((string) $row['mentor_name'], ENT_QUOTES, 'UTF-8'); endif; ?>
            <?php if (!empty($row['eval_date'])): ?> · Date: <?php echo htmlspecialchars((string) $row['eval_date'], ENT_QUOTES, 'UTF-8'); endif; ?>
        </p>

        <?php include __DIR__ . '/includes/intern_weekly_evaluation_detail_card.php'; ?>
    </main>
</body>
</html>
