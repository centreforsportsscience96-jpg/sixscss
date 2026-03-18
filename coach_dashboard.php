<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Coach') {
    header("Location: login.html");
    exit;
}

$coach_email = $_SESSION['coach_email'] ?? '';
$login_type = $_SESSION['coach_login_type'] ?? 'coach'; // 'coordinator' | 'coach'
if ($coach_email === '') {
    session_destroy();
    header("Location: login.html");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

if ($login_type === 'coordinator') {
    $stmt = $conn->prepare("SELECT id, full_name, batch_code, batch_number, college FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY batch_number ASC, full_name");
    $stmt->bind_param("s", $coach_email);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) $list[] = $row;
    $stmt->close();
} else {
    $stmt = $conn->prepare("SELECT id, full_name, category, sport_type, college FROM registrations WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ? ORDER BY reg_date DESC");
    $stmt->bind_param("s", $coach_email);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) $list[] = $row;
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coach/College/Company Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-[#005af5] opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-[#005af5] opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <aside class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 hidden md:flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-[#005af5] text-2xl">🏫</span> CSS
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-[#005af5] font-bold">Coach/College/Company</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="coach_dashboard.php" class="block px-4 py-3 bg-blue-100 text-[#005af5] font-semibold rounded-lg font-medium transition">🏠 Dashboard</a>
            <a href="my_profile.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white rounded-lg transition">👤 My Profile</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]"><?php echo $login_type === 'coordinator' ? 'Interns (your college)' : 'Referred by you'; ?></h1>
                <p class="text-slate-500 text-sm mt-1"><?php echo $login_type === 'coordinator' ? 'Internship coordinator view: profiles, pre-evaluation and attendance.' : 'People who provided your email as Coach/Trainer during registration.'; ?></p>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if (empty($list)): ?>
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-10 text-center text-slate-500">
                <p class="text-lg">No <?php echo $login_type === 'coordinator' ? 'interns' : 'registrations'; ?> found for your account.</p>
            </div>
            <?php else: ?>
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Name</th>
                                <?php if ($login_type === 'coordinator'): ?>
                                <th class="p-4 font-medium">Batch</th>
                                <th class="p-4 font-medium">College</th>
                                <th class="p-4 font-medium text-right">Profile</th>
                                <th class="p-4 font-medium text-right">Pre-evaluation</th>
                                <th class="p-4 font-medium text-right">Attendance</th>
                                <?php else: ?>
                                <th class="p-4 font-medium">Category</th>
                                <th class="p-4 font-medium">College / Sport</th>
                                <th class="p-4 font-medium text-right">Profile</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php foreach ($list as $row): ?>
                            <tr class="hover:bg-white/80 transition">
                                <td class="p-4 font-medium text-[#0a192f]"><?php echo htmlspecialchars($row['full_name']); ?></td>
                                <?php if ($login_type === 'coordinator'): ?>
                                <td class="p-4 text-[#005af5]"><?php echo !empty($row['batch_code']) ? htmlspecialchars($row['batch_code']) : '—'; ?></td>
                                <td class="p-4 text-slate-500"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></td>
                                <td class="p-4 text-right"><a href="view_profile.php?id=<?php echo (int)$row['id']; ?>" class="inline-block bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded border border-blue-600 text-xs transition">View profile</a></td>
                                <td class="p-4 text-right"><a href="coach_intern_pre_evaluation_view.php?registration_id=<?php echo (int)$row['id']; ?>" class="inline-block bg-green-600 hover:bg-green-500 text-white px-3 py-2 rounded border border-green-600 text-xs transition">Pre-evaluation</a></td>
                                <td class="p-4 text-right"><a href="coach_intern_attendance_view.php?registration_id=<?php echo (int)$row['id']; ?>" class="inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition">Attendance</a></td>
                                <?php else: ?>
                                <td class="p-4 text-slate-500"><?php echo htmlspecialchars(ucwords(str_replace('_',' ', $row['category'] ?? ''))); ?></td>
                                <td class="p-4 text-slate-500"><?php echo htmlspecialchars($row['college'] ?? $row['sport_type'] ?? '—'); ?></td>
                                <td class="p-4 text-right"><a href="view_profile.php?id=<?php echo (int)$row['id']; ?>" class="inline-block bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded border border-blue-600 text-xs transition">View profile</a></td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>




