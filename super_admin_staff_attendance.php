<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header('Location: login.html');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

// Ensure staff_attendance table exists
$tbl = $conn->query("SHOW TABLES LIKE 'staff_attendance'");
if (!$tbl || $tbl->num_rows === 0) {
    $conn->query("CREATE TABLE staff_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        role VARCHAR(50) NOT NULL,
        attendance_date DATE NOT NULL,
        start_ts DATETIME NULL,
        end_ts DATETIME NULL,
        status ENUM('Present','Absent','On Leave') NOT NULL DEFAULT 'Present',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user_date (user_id, attendance_date),
        KEY idx_date (attendance_date),
        KEY idx_role (role)
    )");
}

// Ensure holidays table exists
$conn->query("CREATE TABLE IF NOT EXISTS staff_holidays (
    holiday_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_holiday_date (holiday_date)
)");

$date_filter = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$isSunday = date('w', strtotime($date_filter)) === '0';
$isHoliday = false;
$hStmt = $conn->prepare("SELECT 1 FROM staff_holidays WHERE holiday_date = ? LIMIT 1");
if ($hStmt) {
    $hStmt->bind_param("s", $date_filter);
    $hStmt->execute();
    $hRes = $hStmt->get_result();
    $isHoliday = ($hRes && $hRes->num_rows > 0);
    $hStmt->close();
}
$list = [];
$sql = "SELECT t.user_id,
        COALESCE(CASE WHEN sa.role IN ('Admin','Specialist','IT Support') THEN sa.role ELSE NULL END, t.role) AS role,
        t.staff_name,
        sa.attendance_date, sa.start_ts, sa.end_ts, sa.status
        FROM (
            SELECT u2.id AS user_id,
                   COALESCE(u2.full_name, u2.username) AS staff_name,
                   LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) AS role_clean,
                   CASE
                       WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE 'super%' THEN NULL
                       WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%admin%' THEN 'Admin'
                       WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%it%' THEN 'IT Support'
                       WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%specialist%' THEN 'Specialist'
                       WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%frontdesk%' THEN 'Specialist'
                       WHEN (LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%department%' AND LOWER(REPLACE(REPLACE(REPLACE(TRIM(u2.role), ' ', ''), '-', ''), '_', '')) LIKE '%head%') THEN 'Specialist'
                       ELSE NULL
                   END AS role
            FROM users u2
        ) t
        LEFT JOIN staff_attendance sa
            ON sa.user_id = t.user_id AND sa.attendance_date = ?
        WHERE COALESCE(CASE WHEN sa.role IN ('Admin','Specialist','IT Support') THEN sa.role ELSE NULL END, t.role) IN ('Admin','Specialist','IT Support')
        ORDER BY FIELD(COALESCE(CASE WHEN sa.role IN ('Admin','Specialist','IT Support') THEN sa.role ELSE NULL END, t.role), 'Admin','Specialist','IT Support'), t.staff_name";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $date_filter);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        // Normalize role values to canonical labels expected by the helper/UI.
        $roleRaw = (string)($row['role'] ?? '');
        $roleNorm = strtolower(trim($roleRaw));

        if ($roleNorm === '' || str_starts_with($roleNorm, 'super')) {
            continue;
        }

        if (strpos($roleNorm, 'admin') !== false) {
            $row['role'] = 'Admin';
        } elseif (strpos($roleNorm, 'it') !== false) {
            $row['role'] = 'IT Support';
        } elseif (
            strpos($roleNorm, 'specialist') !== false ||
            (strpos($roleNorm, 'front') !== false && strpos($roleNorm, 'desk') !== false) ||
            (strpos($roleNorm, 'department') !== false && strpos($roleNorm, 'head') !== false)
        ) {
            $row['role'] = 'Specialist';
        } else {
            continue;
        }

        $row['attendance_date'] = $date_filter;
        $rawStatus = $row['status'] === null ? 'Absent' : (string)$row['status'];
        if ($isHoliday && $rawStatus === 'Absent') $rawStatus = 'Holiday';
        if (!$isHoliday && $isSunday && $rawStatus === 'Absent') $rawStatus = 'Sunday';
        $row['status'] = $rawStatus;
        $list[] = $row;
    }
    $stmt->close();
}

require_once __DIR__ . '/includes/super_admin_staff_out_in_helper.php';
$out_in_map = super_admin_fetch_out_in_map($conn, $list, $date_filter);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Staff Attendance – Super Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'staff_attendance'; include __DIR__ . '/includes/super_admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Presence Registry</h1>
                    <p class="text-slate-500 text-sm mt-1">Cross-departmental staff presence audit logs.</p>
                </div>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <form method="GET" class="flex items-center gap-2 bg-white/80 backdrop-blur-xl border border-white/50 p-2 rounded-2xl shadow-sm">
                    <input type="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>" onchange="this.form.submit()" class="bg-transparent border-none text-xs font-black text-[#0a192f] focus:ring-0 cursor-pointer">
                </form>
                <a href="super_admin_staff_attendance_csv.php?date=<?php echo urlencode($date_filter); ?>" class="px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-blue-200 transition-all active:scale-95 flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    Export Archive
                </a>
                <a href="super_admin_dashboard.php" class="px-5 py-3 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-2xl font-bold text-[10px] uppercase tracking-widest shadow-sm transition-all">&larr; Dashboard</a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-black text-[#0a192f]">Staff Attendance Detail</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Diagnostic Log: <?php echo date('M d, Y', strtotime($date_filter)); ?></p>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                <th class="p-5">Staff Identity</th>
                                <th class="p-5 text-center">Authorization</th>
                                <th class="p-5 text-center">Status Constraint</th>
                                <th class="p-5 text-center">Log Intervals</th>
                                <th class="p-5 text-right">In/Out Map</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($list as $row): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="p-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-bold text-xs uppercase">
                                            <?php echo strtoupper(substr($row['staff_name'], 0, 1)); ?>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($row['staff_name']); ?></span>
                                            <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">ENTITY_ID: #<?php echo str_pad($row['user_id'], 3, '0', STR_PAD_LEFT); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-5 text-center">
                                    <span class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-black uppercase tracking-widest border border-slate-200">
                                        <?php echo htmlspecialchars($row['role']); ?>
                                    </span>
                                </td>
                                <td class="p-5 text-center">
                                    <?php 
                                        $s = $row['status'];
                                        $stStyle = "bg-slate-50 text-slate-400 border-slate-100";
                                        if ($s === 'Present') $stStyle = "bg-emerald-50 text-emerald-600 border-emerald-100";
                                        if ($s === 'Absent') $stStyle = "bg-red-50 text-red-600 border-red-100";
                                        if ($s === 'Sunday') $stStyle = "bg-indigo-50 text-indigo-600 border-indigo-100";
                                        if ($s === 'Holiday') $stStyle = "bg-amber-50 text-amber-600 border-amber-100";
                                    ?>
                                    <span class="px-3 py-1 <?php echo $stStyle; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border">
                                        <?php echo htmlspecialchars($s); ?>
                                    </span>
                                </td>
                                <td class="p-5 text-center">
                                    <div class="flex flex-col items-center">
                                        <div class="text-[10px] font-black text-[#0a192f] tracking-widest uppercase flex items-center gap-2">
                                            <span class="text-slate-400">IN</span> <?php echo $row['start_ts'] ? date('G:i', strtotime($row['start_ts'])) : '--:--'; ?>
                                            <span class="text-slate-200">|</span>
                                            <span class="text-slate-400">OUT</span> <?php echo $row['end_ts'] ? date('G:i', strtotime($row['end_ts'])) : '--:--'; ?>
                                        </div>
                                        <?php if ($row['start_ts'] && $row['end_ts']): ?>
                                            <span class="text-[9px] text-emerald-500 font-black mt-1 uppercase tracking-widest italic">Session Terminated</span>
                                        <?php elseif ($row['start_ts']): ?>
                                            <span class="text-[9px] text-blue-500 font-black mt-1 uppercase tracking-widest italic animate-pulse">Cycle Active</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="p-5 text-right">
                                    <div class="flex justify-end gap-1 font-mono text-[9px] font-black">
                                        <?php
                                        $m = $out_in_map[$row['user_id']] ?? [];
                                        if (empty($m)):
                                            echo '<span class="text-slate-300">NO_DATA_STREAM</span>';
                                        else:
                                            foreach ($m as $ev):
                                                $cl = $ev['type'] === 'out' ? 'text-red-500' : 'text-emerald-500';
                                                echo '<span class="'.$cl.' border border-slate-50 p-1 rounded-md bg-white">['.strtoupper($ev['type']).' '.date('G:i', strtotime($ev['event_ts'])).']</span>';
                                            endforeach;
                                        endif;
                                        ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-center text-slate-400 text-[10px] font-black uppercase tracking-[0.3em] mt-12 mb-8 italic">End of Cross-Departmental Presence Diagnostic Archive</p>
        </div>
    </main>
</body>
</html>
