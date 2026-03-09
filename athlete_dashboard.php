<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Athlete') {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$page = $_GET['page'] ?? 'profile';
if (!in_array($page, ['profile', 'appointments', 'reports'], true)) {
    $page = 'profile';
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

$user_row = null;
$profile_data = null;

if ($user_id > 0) {
    $stmt = $conn->prepare("SELECT id, username, role, created_at FROM users WHERE id = ? AND role = 'Athlete'");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $user_row = $res->fetch_assoc();
            $login_email = trim($user_row['username'] ?? '');
            if ($login_email !== '') {
                $email_lower = strtolower($login_email);
                $stmt_reg = $conn->prepare("SELECT * FROM registrations WHERE LOWER(TRIM(COALESCE(email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete') ORDER BY reg_date DESC LIMIT 1");
                if ($stmt_reg) {
                    $stmt_reg->bind_param("s", $email_lower);
                    $stmt_reg->execute();
                    $reg_res = $stmt_reg->get_result();
                    if ($reg_res && $reg_res->num_rows > 0) {
                        $profile_data = $reg_res->fetch_assoc();
                    }
                    $stmt_reg->close();
                }
            }
        }
        $stmt->close();
    }
}

// For appointments page: load departments and athlete's current booking
$departments = [];
$my_booking_dept_name = null;
if ($page === 'appointments') {
    $dept_res = $conn->query("SELECT id, name FROM departments ORDER BY name");
    if ($dept_res && $dept_res->num_rows > 0) {
        while ($d = $dept_res->fetch_assoc()) $departments[] = $d;
    }
    if ($profile_data && !empty($profile_data['id'])) {
        $aid = (int)$profile_data['id'];
        $alloc = $conn->query("SELECT r.allotted_department_id, d.name FROM registrations r LEFT JOIN departments d ON d.id = r.allotted_department_id WHERE r.id = $aid AND (r.allotted_staff_id IS NULL OR r.allotted_staff_id = 0) LIMIT 1");
        if ($alloc && $alloc->num_rows > 0) {
            $arow = $alloc->fetch_assoc();
            if (!empty($arow['allotted_department_id']) && !empty($arow['name'])) {
                $my_booking_dept_name = $arow['name'];
            }
        }
    }
}

$conn->close();

$display_name = '';
if ($profile_data) {
    $display_name = trim($profile_data['full_name'] ?? '') ?: trim($user_row['username'] ?? '') ?: 'Athlete';
} else {
    $display_name = trim($user_row['username'] ?? '') ?: 'Athlete';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Athlete Dashboard - I Lit My Sport</title>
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
                <span class="text-orange-500 text-2xl">🏃</span> CSS
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-orange-400 font-bold">Athlete</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="athlete_dashboard.php?page=profile" class="block px-4 py-3 rounded-lg font-medium transition <?php echo $page === 'profile' ? 'bg-orange-600/20 border border-orange-500/50 text-orange-400' : 'text-gray-400 hover:text-white hover:bg-gray-700'; ?>">👤 My Profile</a>
            <a href="athlete_dashboard.php?page=appointments" class="block px-4 py-3 rounded-lg font-medium transition <?php echo $page === 'appointments' ? 'bg-orange-600/20 border border-orange-500/50 text-orange-400' : 'text-gray-400 hover:text-white hover:bg-gray-700'; ?>">📅 Appointments</a>
            <a href="athlete_dashboard.php?page=reports" class="block px-4 py-3 rounded-lg font-medium transition <?php echo $page === 'reports' ? 'bg-orange-600/20 border border-orange-500/50 text-orange-400' : 'text-gray-400 hover:text-white hover:bg-gray-700'; ?>">📋 Reports</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold"><?php echo $page === 'profile' ? 'My Profile' : ($page === 'appointments' ? 'Appointments' : 'Reports'); ?></h1>
                <p class="text-gray-400 text-sm mt-1"><?php echo htmlspecialchars($display_name); ?></p>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($page === 'profile'): ?>
                <div class="max-w-4xl mx-auto">
                    <?php if ($user_row): ?>
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-xl overflow-hidden">
                            <div class="p-8 flex flex-col md:flex-row items-center gap-8 border-b border-gray-700">
                                <?php
                                $photo_path = $profile_data ? trim($profile_data['photo_path'] ?? '') : '';
                                $initial = $display_name ? strtoupper(substr($display_name, 0, 1)) : 'A';
                                ?>
                                <div class="w-32 h-32 rounded-full bg-gray-700 border-4 border-gray-600 flex items-center justify-center text-4xl text-gray-400 flex-shrink-0 overflow-hidden relative">
                                    <?php if ($photo_path): ?>
                                    <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="Profile" class="w-full h-full object-cover" onerror="this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';">
                                    <span class="absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-4xl text-gray-400" style="display:none;"><?php echo $initial; ?></span>
                                    <?php else: ?>
                                    <span><?php echo $initial; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 text-center md:text-left">
                                    <h2 class="text-2xl font-bold text-white"><?php echo htmlspecialchars($display_name); ?></h2>
                                    <p class="text-orange-400 font-medium mt-1">Athlete</p>
                                    <p class="text-gray-400 text-sm mt-2">✉️ <?php echo htmlspecialchars($user_row['username']); ?></p>
                                    <p class="text-gray-500 text-xs mt-1">Account created: <?php echo date('M j, Y', strtotime($user_row['created_at'])); ?></p>
                                </div>
                            </div>
                            <div class="p-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                                <?php if ($profile_data): ?>
                                    <div>
                                        <h3 class="text-lg font-bold border-b border-gray-700 pb-2 mb-4 text-orange-400">👤 Personal Details</h3>
                                        <dl class="space-y-3 text-sm">
                                            <?php if (!empty($profile_data['phone'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Phone</span>
                                                <span class="text-white"><?php echo htmlspecialchars($profile_data['phone']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['dob'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Date of Birth</span>
                                                <span class="text-white"><?php echo date('M j, Y', strtotime($profile_data['dob'])); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['gender'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Gender</span>
                                                <span class="text-white"><?php echo htmlspecialchars($profile_data['gender']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['address'])): ?>
                                            <div class="border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400 block mb-1">Address</span>
                                                <span class="text-white"><?php echo nl2br(htmlspecialchars($profile_data['address'])); ?></span>
                                                <?php if (!empty($profile_data['state']) || !empty($profile_data['postal_code'])): ?>
                                                <span class="text-gray-400 text-xs block mt-1"><?php echo htmlspecialchars(trim(($profile_data['state'] ?? '') . ' ' . ($profile_data['postal_code'] ?? ''))); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php endif; ?>
                                        </dl>
                                    </div>
                                    <div>
                                        <h3 class="text-lg font-bold border-b border-gray-700 pb-2 mb-4 text-orange-400">🎯 Visit Information</h3>
                                        <dl class="space-y-3 text-sm">
                                            <?php if (!empty($profile_data['sport_type'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Sport</span>
                                                <span class="text-white"><?php echo htmlspecialchars($profile_data['sport_type']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['visit_purpose'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Visit Purpose</span>
                                                <span class="text-white"><?php echo htmlspecialchars($profile_data['visit_purpose']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['reg_date'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Registered On</span>
                                                <span class="text-white"><?php echo date('M j, Y', strtotime($profile_data['reg_date'])); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($profile_data['category'])): ?>
                                            <div class="flex justify-between border-b border-gray-700/50 pb-2">
                                                <span class="text-gray-400">Category</span>
                                                <span class="text-white"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $profile_data['category']))); ?></span>
                                            </div>
                                            <?php endif; ?>
                                        </dl>
                                    </div>
                                <?php else: ?>
                                    <div class="md:col-span-2">
                                        <p class="text-gray-400">Profile details will appear here when your registration (athlete/special athlete) is linked to this account email.</p>
                                        <p class="text-gray-500 text-sm mt-2">Login ID: <strong class="text-white"><?php echo htmlspecialchars($user_row['username']); ?></strong></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-10 text-center text-gray-400">
                            <p>Unable to load profile. Please try again later.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($page === 'appointments'): ?>
                <div class="max-w-2xl mx-auto space-y-6">
                    <?php if (isset($_GET['success']) && $_GET['success'] === '1'): ?>
                        <div class="bg-green-500/20 border border-green-500/50 text-green-300 rounded-xl px-4 py-3 text-sm">
                            Session booked. The department HOD will see you under &quot;Allocated to the Department&quot; and can assign you to a specialist.
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($_GET['error'])): ?>
                        <div class="bg-red-500/20 border border-red-500/50 text-red-300 rounded-xl px-4 py-3 text-sm">
                            <?php echo htmlspecialchars($_GET['error']); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!$profile_data): ?>
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-12 text-center">
                            <div class="w-20 h-20 rounded-full bg-orange-500/20 flex items-center justify-center text-4xl mx-auto mb-4">📅</div>
                            <h2 class="text-xl font-bold text-white mb-2">Appointments</h2>
                            <p class="text-gray-400">Your account is not linked to an athlete registration yet. Please register at the centre or ensure your login email matches your registration email to book sessions.</p>
                        </div>
                    <?php else: ?>
                        <?php if ($my_booking_dept_name): ?>
                            <div class="bg-amber-500/20 border border-amber-500/50 rounded-xl px-4 py-3 text-sm text-amber-200">
                                <strong>Current booking:</strong> You are allocated to <strong><?php echo htmlspecialchars($my_booking_dept_name); ?></strong>. The department HOD will assign you to a specialist and you will see your appointment details here once assigned. Booking again will update your requested department.
                            </div>
                        <?php endif; ?>
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 md:p-8">
                            <h2 class="text-xl font-bold text-white mb-2">Book a session</h2>
                            <p class="text-gray-400 text-sm mb-6">Choose a department. Your request will appear under &quot;Allocated to the Department&quot; on that department&apos;s HOD dashboard (e.g. Physiotherapy, Strength &amp; Conditioning).</p>
                            <form action="athlete_book_session.php" method="post" class="space-y-4">
                                <div>
                                    <label for="department_id" class="block text-sm font-medium text-gray-400 mb-2">Department</label>
                                    <select id="department_id" name="department_id" required class="w-full bg-gray-700 border border-gray-600 text-white rounded-lg px-4 py-3 focus:border-orange-500 outline-none">
                                        <option value="">— Select department —</option>
                                        <?php foreach ($departments as $d): ?>
                                        <option value="<?php echo (int)$d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php if (count($departments) === 0): ?>
                                <p class="text-amber-400 text-sm">No departments are set up yet. Contact the centre to enable booking.</p>
                                <?php else: ?>
                                <button type="submit" class="w-full md:w-auto px-6 py-3 bg-orange-600 hover:bg-orange-500 text-white font-medium rounded-lg transition">Book session</button>
                                <?php endif; ?>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="max-w-2xl mx-auto">
                    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-12 text-center">
                        <div class="w-20 h-20 rounded-full bg-orange-500/20 flex items-center justify-center text-4xl mx-auto mb-4">📋</div>
                        <h2 class="text-xl font-bold text-white mb-2">Reports</h2>
                        <p class="text-gray-400">Content coming soon.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
