<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

$reg_id = (int) ($_SESSION['registration_id'] ?? 0);
$attendance_list = [];
$registration = null;

if ($reg_id) {
    $servername = "localhost";
    $username = "ilitmysport_admin";
    $password = "CSSsixs@123";
    $dbname = "ilitmysport_sportdb";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $stmt = $conn->prepare("SELECT full_name FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
        if ($stmt) {
            $stmt->bind_param("i", $reg_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $row = $res->fetch_assoc()) $registration = $row;
            $stmt->close();
        }
        $tbl = $conn->query("SHOW TABLES LIKE 'intern_attendance'");
        if ($tbl && $tbl->num_rows > 0) {
            $st = $conn->prepare("SELECT attendance_date, status, marked_at FROM intern_attendance WHERE registration_id = ? ORDER BY attendance_date DESC");
            if ($st) {
                $st->bind_param("i", $reg_id);
                $st->execute();
                $rs = $st->get_result();
                while ($r = $rs->fetch_assoc()) $attendance_list[] = $r;
                $st->close();
            }
        }
        $conn->close();
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance | Intern</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 bg-yellow-600/20 border border-yellow-500/50 text-yellow-400 rounded-lg font-medium transition">📋 Attendance</a>
            <a href="intern_rules.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📜 Rules &amp; Regulations</a>
            <a href="intern_upload_documents.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📄 Upload Documents</a>
            <a href="intern_pre_evaluation.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📝 Pre-Evaluation</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6">
            <h1 class="text-2xl font-bold">My Attendance</h1>
            <p class="text-gray-400 text-sm mt-1">Your daily attendance as marked by the Specialist.</p>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <section class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden max-w-2xl">
                <div class="p-6 border-b border-gray-700">
                    <h2 class="text-lg font-bold">Daily attendance</h2>
                </div>
                <div class="overflow-x-auto">
                    <?php if (empty($attendance_list)): ?>
                        <div class="p-8 text-center text-gray-500">No attendance records yet.</div>
                    <?php else: ?>
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                    <th class="p-4 font-medium">Date</th>
                                    <th class="p-4 font-medium">Status</th>
                                    <th class="p-4 font-medium">Marked at</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-700 text-sm">
                                <?php foreach ($attendance_list as $a):
                                    $status = strtolower($a['status'] ?? 'present');
                                    $is_present = ($status === 'present');
                                ?>
                                <tr class="hover:bg-gray-700/50">
                                    <td class="p-4 text-white"><?php echo date('d M Y', strtotime($a['attendance_date'])); ?></td>
                                    <td class="p-4">
                                        <span class="inline-block px-3 py-1 rounded-lg text-xs font-medium <?php echo $is_present ? 'bg-green-600/30 text-green-400' : 'bg-red-600/30 text-red-400'; ?>">
                                            <?php echo $is_present ? 'Present' : 'Absent'; ?>
                                        </span>
                                    </td>
                                    <td class="p-4 text-gray-400"><?php echo isset($a['marked_at']) ? date('d M Y, H:i', strtotime($a['marked_at'])) : '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
<?php
} else {
    header("Location: intern_dashboard.php");
    exit;
}