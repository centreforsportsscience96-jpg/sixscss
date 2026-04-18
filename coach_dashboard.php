<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Coach') {
    header("Location: login.html");
    exit;
}

$coach_email = $_SESSION['coach_email'] ?? '';
$login_type = $_SESSION['coach_login_type'] ?? 'coach'; // 'coordinator' | 'coach'
$coordinator_college = trim((string) ($_SESSION['coordinator_college'] ?? ''));
$role_display_label = ($login_type === 'coordinator') ? 'College / Company' : 'Coach';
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
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

if ($login_type === 'coordinator') {
    if ($coordinator_college === '') {
        $st = $conn->prepare(
            "SELECT college, COUNT(*) AS cnt FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' AND TRIM(COALESCE(college,'')) <> '' GROUP BY college ORDER BY cnt DESC, college ASC LIMIT 1"
        );
        if ($st) {
            $st->bind_param("s", $coach_email);
            $st->execute();
            $r1 = $st->get_result();
            if ($r1 && ($row1 = $r1->fetch_assoc())) {
                $coordinator_college = trim((string) ($row1['college'] ?? ''));
                $_SESSION['coordinator_college'] = $coordinator_college;
            }
            $st->close();
        }
    }
    $crIss = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
    if (!$crIss || $crIss->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
    }

    if ($coordinator_college !== '') {
        $stmt = $conn->prepare("SELECT id, full_name, batch_code, batch_number, college, COALESCE(certificate_issued, 0) AS certificate_issued FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' AND LOWER(TRIM(COALESCE(college,''))) = LOWER(TRIM(?)) ORDER BY batch_number ASC, full_name");
        $stmt->bind_param("ss", $coach_email, $coordinator_college);
    } else {
        $stmt = $conn->prepare("SELECT id, full_name, batch_code, batch_number, college, COALESCE(certificate_issued, 0) AS certificate_issued FROM registrations WHERE LOWER(TRIM(COALESCE(coord_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' ORDER BY batch_number ASC, full_name");
        $stmt->bind_param("s", $coach_email);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    $stmt->close();
} else {
    $stmt = $conn->prepare("SELECT id, full_name, category, sport_type, college FROM registrations WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ? AND LOWER(TRIM(COALESCE(category,''))) != 'coach' ORDER BY reg_date DESC");
    $stmt->bind_param("s", $coach_email);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc())
        $list[] = $row;
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title><?php echo htmlspecialchars($role_display_label); ?> Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        ::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div
        class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0">
    </div>
    <div
        class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0">
    </div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar"
        class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-[#005af5] text-2xl">🏫</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span
                    class="text-[#005af5] font-bold"><?php echo htmlspecialchars($role_display_label); ?></span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="coach_dashboard.php"
                class="block px-4 py-3 bg-blue-100 text-[#005af5] font-semibold rounded-lg font-medium transition">🏠
                Dashboard</a>
            <a href="my_profile.php"
                class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white rounded-lg transition">👤 My
                Profile</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html"
                class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16">
                    </path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
                <div>
                    <h1 class="text-2xl font-bold text-[#0a192f]"><?php
                    if ($login_type === 'coordinator') {
                        $hdr = $coordinator_college !== '' ? $coordinator_college : 'your college';
                        echo 'Interns (' . htmlspecialchars($hdr) . ')';
                    } else {
                        echo 'Referred by you';
                    }
                    ?></h1>
                    <p class="text-slate-500 text-sm mt-1">
                        <?php echo $login_type === 'coordinator' ? 'Click a student’s name to open their profile, assessments, and feedback. Use Attendance and Certificate from the list as needed.' : 'People who provided your email as Coach/Trainer during registration.'; ?>
                    </p>
                </div>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if (empty($list)): ?>
                <div
                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-10 text-center text-slate-500">
                    <p class="text-lg">No <?php echo $login_type === 'coordinator' ? 'interns' : 'registrations'; ?> found
                        for your account.</p>
                </div>
            <?php else: ?>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr
                                    class="bg-slate-50/50 backdrop-blur-sm shadow-inner text-slate-500 text-xs uppercase tracking-wider">
                                    <th class="p-4 font-medium">Name</th>
                                    <?php if ($login_type === 'coordinator'): ?>
                                        <th class="p-4 font-medium">Batch</th>
                                        <th class="p-4 font-medium">College</th>
                                        <th class="p-4 font-medium text-right">Attendance</th>
                                        <th class="p-4 font-medium text-right">Certificate</th>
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
                                        <td class="p-4 font-medium">
                                            <?php if ($login_type === 'coordinator'): ?>
                                                <a href="coach_intern_hub.php?registration_id=<?php echo (int) $row['id']; ?>"
                                                    class="text-[#005af5] hover:text-blue-700 hover:underline font-semibold"><?php echo htmlspecialchars($row['full_name']); ?></a>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($row['full_name']); ?>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($login_type === 'coordinator'): ?>
                                            <td class="p-4 text-[#005af5]">
                                                <?php echo !empty($row['batch_code']) ? htmlspecialchars($row['batch_code']) : '—'; ?>
                                            </td>
                                            <td class="p-4 text-slate-500"><?php echo htmlspecialchars($row['college'] ?? '—'); ?>
                                            </td>
                                            <td class="p-4 text-right"><a
                                                    href="coach_intern_attendance_view.php?registration_id=<?php echo (int) $row['id']; ?>"
                                                    class="inline-block bg-[#005af5] hover:bg-blue-700 text-white px-3 py-2 rounded border border-[#005af5] text-xs transition">Attendance</a>
                                            </td>
                                            <td class="p-4 text-right">
                                                <?php if (!empty($row['certificate_issued'])): ?>
                                                    <a href="coach_intern_certificate_view.php?registration_id=<?php echo (int) $row['id']; ?>"
                                                        class="inline-block bg-emerald-600 hover:bg-emerald-500 text-white px-3 py-2 rounded border border-emerald-600 text-xs transition"
                                                        target="_blank" rel="noopener noreferrer">View certificate</a>
                                                <?php else: ?>
                                                    <span class="text-slate-400 text-xs"
                                                        title="Available after the internship certificate is issued by the centre">—</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php else: ?>
                                            <td class="p-4 text-slate-500">
                                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $row['category'] ?? ''))); ?>
                                            </td>
                                            <td class="p-4 text-slate-500">
                                                <?php echo htmlspecialchars($row['college'] ?? $row['sport_type'] ?? '—'); ?></td>
                                            <td class="p-4 text-right"><a href="view_profile.php?id=<?php echo (int) $row['id']; ?>"
                                                    class="inline-block bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded border border-blue-600 text-xs transition">View
                                                    profile</a></td>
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

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');

            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }

                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>

</html>