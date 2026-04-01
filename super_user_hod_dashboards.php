<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}
if (trim((string)($_SESSION['role'] ?? '')) !== 'Super User') {
    header('Location: login.html');
    exit;
}

$_SESSION['super_user_view_as'] = 'Specialist';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$departments = [];
$res = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $departments[] = $row;
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department HOD Dashboards</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
    <main class="max-w-6xl mx-auto px-6 py-10">
        <div class="bg-white/90 border border-white/60 rounded-3xl p-8 shadow-sm">
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div>
                    <p class="text-[11px] uppercase tracking-widest font-bold text-slate-500">Super User</p>
                    <h1 class="text-2xl md:text-3xl font-black mt-1">Department HOD Dashboards</h1>
                    <p class="text-slate-600 mt-2">Select a department to open the HOD dashboard view.</p>
                </div>
                <a href="super_user_dashboard.php" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold uppercase tracking-widest hover:bg-slate-50">← Super User hub</a>
            </div>

            <div class="mt-8 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($departments as $dept): ?>
                <a href="specialist_dashboard.php?hod_department_id=<?php echo (int)$dept['id']; ?>"
                   class="group flex flex-col gap-2 p-5 rounded-2xl border border-slate-200 bg-white hover:border-orange-400/60 hover:shadow-md transition">
                    <div class="text-xs uppercase tracking-widest text-slate-400 font-bold">HOD View</div>
                    <div class="text-lg font-bold text-[#0a192f] group-hover:text-orange-700 transition-colors"><?php echo htmlspecialchars((string)$dept['name']); ?></div>
                    <div class="text-xs font-bold uppercase tracking-widest text-orange-700 mt-1">Open →</div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</body>
</html>
