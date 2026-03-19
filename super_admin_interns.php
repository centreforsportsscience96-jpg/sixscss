<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Super Admin') {
    header("Location: login.html");
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

$success_msg = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_user_id'])) {
    $del_id = (int)$_POST['delete_user_id'];
    $conn->query("DELETE FROM users WHERE id = $del_id AND role = 'Interns'");
    $success_msg = "Intern user removed.";
}

$interns_list = $conn->query("SELECT u.id, u.username, u.created_at, u.registration_id, r.full_name, r.photo_path, r.email FROM users u LEFT JOIN registrations r ON r.id = u.registration_id WHERE u.role = 'Interns' ORDER BY u.created_at DESC");

// Build list and resolve names: when full_name is empty, try registration by id from username (INT00123 -> id 123)
$intern_rows = [];
if ($interns_list && $interns_list->num_rows > 0) {
    $need_fallback_ids = [];
    while ($row = $interns_list->fetch_assoc()) {
        $intern_rows[] = $row;
        $fn = trim($row['full_name'] ?? '');
        if ($fn === '' && preg_match('/^INT(\d+)$/i', trim($row['username'] ?? ''), $m)) {
            $need_fallback_ids[(int)$m[1]] = true;
        }
    }
    if (!empty($need_fallback_ids)) {
        $ids = array_keys($need_fallback_ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT id, full_name, photo_path, email FROM registrations WHERE id IN ($placeholders)");
        if ($stmt) {
            $types = str_repeat('i', count($ids));
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();
            $res = $stmt->get_result();
            $fallback_by_id = [];
            while ($r = $res->fetch_assoc()) $fallback_by_id[(int)$r['id']] = $r;
            $stmt->close();
            foreach ($intern_rows as &$ir) {
                $fn = trim($ir['full_name'] ?? '');
                if ($fn === '' && preg_match('/^INT(\d+)$/i', trim($ir['username'] ?? ''), $m)) {
                    $fid = (int)$m[1];
                    if (isset($fallback_by_id[$fid])) {
                        $ir['full_name'] = $fallback_by_id[$fid]['full_name'] ?? '';
                        if (empty($ir['photo_path']) && !empty($fallback_by_id[$fid]['photo_path'])) {
                            $ir['photo_path'] = $fallback_by_id[$fid]['photo_path'];
                        }
                        if (empty($ir['email']) && !empty($fallback_by_id[$fid]['email'])) {
                            $ir['email'] = $fallback_by_id[$fid]['email'];
                        }
                    }
                }
            }
            unset($ir);
        }
    }
}

$batch_counts = [];
$cap_per_batch = 50;
$batch_res = $conn->query("SELECT batch_number, COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_number IS NOT NULL GROUP BY batch_number ORDER BY batch_number");
if ($batch_res) while ($r = $batch_res->fetch_assoc()) $batch_counts[(int)$r['batch_number']] = (int)$r['c'];
$current_batch = $batch_counts ? max(array_keys($batch_counts)) : 0;
$intern_reg_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern'")->fetch_row()[0] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Interns - Super Admin | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <p class="text-xs text-slate-400 font-bold uppercase tracking-widest">Super Admin</p>
            <p class="text-slate-700 font-black text-sm mt-1">Centre for Sports Science</p>
        </div>
        <nav class="p-4 space-y-1 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                Dashboard
            </a>
            <a href="my_profile.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                My Profile
            </a>
            <a href="central_scheduler.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Live Calendar
            </a>
            <a href="super_admin_interns.php" class="flex items-center gap-3 px-4 py-3 bg-blue-50 text-blue-600 border border-blue-100 font-black rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                Interns
            </a>
            <a href="super_admin_departments.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                Departments
            </a>
            <a href="super_admin_coach_colleges.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/></svg>
                Coach/Colleges
            </a>
            <a href="super_admin_branches.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                Branches
            </a>
            <a href="super_admin_revenue.php" class="flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Revenue
            </a>
        </nav>
        <div class="p-4 border-t border-slate-100">
            <a href="login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-2.5 bg-red-50 text-red-500 hover:bg-red-500 hover:text-white border border-red-200 rounded-xl transition font-bold text-sm">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Interns</h1>
                <p class="text-slate-500 text-sm mt-1">Users with role <strong>Interns</strong> — created via registration or Super Admin.</p>
            </div>
            <a href="super_admin_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-green-900/30 border border-green-500 text-green-400 rounded-lg"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>

            <div class="mb-6 flex flex-wrap items-center gap-4">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 px-6 py-3 rounded-xl">
                    <span class="text-slate-500 text-sm">Intern registrations</span>
                    <span class="text-2xl font-bold text-[#0a192f] ml-2"><?php echo (int)$intern_reg_count; ?></span>
                </div>
                <?php if (!empty($batch_counts)): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 px-6 py-3 rounded-xl">
                    <span class="text-slate-500 text-sm">Current batch</span>
                    <span class="text-2xl font-bold text-[#0a192f] ml-2">Batch <?php echo $current_batch; ?></span>
                </div>
                <div class="text-slate-500 text-sm">Cap: <?php echo $cap_per_batch; ?> per batch</div>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <span class="px-3 py-1 bg-gray-700 rounded-lg text-xs">Batch <?php echo (int)$bn; ?>: <?php echo (int)$cnt; ?>/<?php echo $cap_per_batch; ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-white/50">
                    <h2 class="text-lg font-bold text-[#0a192f]">Intern Users</h2>
                    <div class="mt-3">
                        <label class="sr-only" for="saInternSearch">Search intern users</label>
                        <input type="text" id="saInternSearch" placeholder="Search by name or username..." class="bg-slate-50 border border-slate-200 text-slate-700 rounded-xl px-3 py-2 text-sm w-72 max-w-full focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none placeholder-slate-400">
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                <th class="p-4 font-medium w-16">Sl.no</th>
                                <th class="p-4 font-medium w-14">Photo</th>
                                <th class="p-4 font-medium">Name</th>
                                <th class="p-4 font-medium">Created</th>
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/50 text-sm">
                            <?php
                            if (!empty($intern_rows)) {
                                $sl = 0;
                                foreach ($intern_rows as $row) {
                                    $sl++;
                                    $fn = trim($row['full_name'] ?? '');
                                    $display_name = $fn !== '' ? $row['full_name'] : (trim($row['email'] ?? '') !== '' ? $row['email'] : $row['username']);
                                    $display_name = trim($display_name);
                                    if ($display_name === '') $display_name = $row['username'];
                                    $reg_id = (int)($row['registration_id'] ?? 0);
                                    if ($reg_id <= 0 && preg_match('/^INT(\d+)$/i', trim($row['username'] ?? ''), $m)) {
                                        $reg_id = (int)$m[1];
                                    }
                                    $name_cell = $reg_id > 0
                                        ? "<a href='specialist_intern_view.php?id=" . $reg_id . "' class='text-slate-800 hover:text-blue-600 underline underline-offset-2 transition'>" . htmlspecialchars($display_name) . "</a>"
                                        : htmlspecialchars($display_name);
                                    $sa_photo = trim($row['photo_path'] ?? '');
                                    $sa_initial = $display_name !== '' ? strtoupper(substr($display_name, 0, 1)) : '?';
                                    $sa_avatar = $sa_photo
                                        ? "<div class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0 relative'><img src='" . htmlspecialchars($sa_photo, ENT_QUOTES) . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; this.nextElementSibling.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-100 flex items-center justify-center text-sm font-bold text-slate-500' style='display:none'>" . htmlspecialchars($sa_initial) . "</span></div>"
                                        : "<div class='w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-500'>" . htmlspecialchars($sa_initial) . "</div>";
                                    $search_text = strtolower($display_name . ' ' . ($row['username'] ?? '') . ' ' . date('M j, Y g:i A', strtotime($row['created_at'])));
                                    echo "<tr class='hover:bg-blue-50/50 transition sa-intern-row' data-search='" . htmlspecialchars($search_text, ENT_QUOTES) . "'>";
                                    echo "<td class='p-4 text-slate-500 font-medium'>" . $sl . "</td>";
                                    echo "<td class='p-4'>" . $sa_avatar . "</td>";
                                    echo "<td class='p-4 font-medium text-slate-800'>" . $name_cell . "</td>";
                                    echo "<td class='p-4 text-slate-500'>" . date('M j, Y g:i A', strtotime($row['created_at'])) . "</td>";
                                    echo "<td class='p-4 text-right'>";
                                    echo "<form method='POST' class='inline' onsubmit=\"return confirm('Remove this intern user?');\">";
                                    echo "<input type='hidden' name='delete_user_id' value='" . (int)$row['id'] . "'>";
                                    echo "<button type='submit' class='text-red-400 hover:text-red-300 text-xs'>Remove</button>";
                                    echo "</form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                                echo "<tr id='saNoMatchRow' class='hidden'><td colspan='5' class='p-8 text-center text-slate-500'>No matching intern users.</td></tr>";
                            } else {
                                echo "<tr id='saNoInternsRow'><td colspan='5' class='p-8 text-center text-slate-500'>No Intern users yet. They appear here when created via registration or from the Dashboard.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
    <script>
    (function() {
        var searchEl = document.getElementById('saInternSearch');
        var rows = document.querySelectorAll('.sa-intern-row');
        var noMatchRow = document.getElementById('saNoMatchRow');
        if (searchEl && rows.length > 0) {
            searchEl.addEventListener('input', function() {
                var q = (this.value || '').trim().toLowerCase();
                var visible = 0;
                rows.forEach(function(tr) {
                    var text = (tr.getAttribute('data-search') || '');
                    var show = q === '' || text.indexOf(q) !== -1;
                    tr.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                if (noMatchRow) noMatchRow.classList.toggle('hidden', visible > 0 || q === '');
            });
        }
    })();
    </script>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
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
<?php if (isset($conn)) $conn->close(); ?>

