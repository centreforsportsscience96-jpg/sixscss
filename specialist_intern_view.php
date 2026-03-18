<?php
require_once __DIR__ . '/includes/session_init.php';

$role = $_SESSION['role'] ?? '';
$allowed = ($role === 'Specialist' || $role === 'Super Admin');
if (!isset($_SESSION['is_logged_in']) || !$allowed) {
    header("Location: login.html");
    exit;
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$intern = null;
$intern_user = null;

if ($id > 0) {
    $servername = "localhost";
    $username = "ilitmysport_admin";
    $password = "CSSsixs@123";
    $dbname = "ilitmysport_sportdb";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) $intern = $res->fetch_assoc();
        $stmt->close();
        $ac = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
        $has_active = $ac && $ac->num_rows > 0;
        $user_sql = $has_active
            ? "SELECT id, active FROM users WHERE role = 'Interns' AND registration_id = ?"
            : "SELECT id FROM users WHERE role = 'Interns' AND registration_id = ?";
        $ustmt = $conn->prepare($user_sql);
        if ($ustmt) {
            $ustmt->bind_param("i", $id);
            $ustmt->execute();
            $ures = $ustmt->get_result();
            if ($ures && $ures->num_rows > 0) {
                $intern_user = $ures->fetch_assoc();
                if (!$has_active) $intern_user['active'] = 1;
            }
            $ustmt->close();
        }
        $conn->close();
    }
}
$active_role = $role === 'Super Admin' ? 'Super Admin' : 'Specialist';
$nav_active = ($role === 'Specialist') ? 'interns' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Intern Details<?php echo $role === 'Super Admin' ? ' | Super Admin' : ' | Specialist'; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    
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


    <?php if ($role === 'Super Admin'): ?>
    
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>
<aside id="mobile-sidebar" class="w-64 bg-gray-800 border-r border-gray-700 fixed inset-y-0 left-0 z-50 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-purple-500 text-2xl">⚡</span> Super Admin
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-purple-400 font-bold">Super Admin</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="super_admin_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard</a>
            <a href="super_admin_interns.php" class="block px-4 py-3 bg-purple-600/20 border border-purple-500/50 text-purple-400 rounded-lg font-medium transition">🎓 Interns</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>
    <?php else: ?>
    <?php require_once __DIR__ . '/includes/specialist_sidebar.php'; ?>
    <?php endif; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex flex-wrap justify-between items-center gap-4">

            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center flex-1">


            <div>
                <h1 class="text-2xl font-bold">Intern Details</h1>
                <p class="text-gray-400 text-sm mt-1">View full registration and academic information.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <?php if ($intern && $intern_user !== null): ?>
                    <?php if ((int)($intern_user['active'] ?? 1) === 1): ?>
                        <button type="button" id="btnDeactivate" class="bg-red-600 hover:bg-red-500 text-white px-5 py-2 rounded-lg font-medium transition border border-red-500/50">Deactivate</button>
                    <?php else: ?>
                        <button type="button" id="btnActivate" class="bg-green-600 hover:bg-green-500 text-white px-5 py-2 rounded-lg font-medium transition border border-green-500/50">Activate</button>
                    <?php endif; ?>
                <?php endif; ?>
                <a href="<?php echo $role === 'Super Admin' ? 'super_admin_interns.php' : 'specialist_interns.php'; ?>" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition">← Back to Interns</a>
            </div>
        </div>
</header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <?php if (!$intern): ?>
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-10 text-center">
                    <p class="text-gray-400">Intern not found or you do not have access to this record.</p>
                    <a href="<?php echo $role === 'Super Admin' ? 'super_admin_interns.php' : 'specialist_interns.php'; ?>" class="inline-block mt-4 text-green-400 hover:text-green-300">← Back to Interns</a>
                </div>
            <?php else:
                $d = $intern;
                $batch = isset($d['batch_number']) && $d['batch_number'] !== null && $d['batch_number'] !== '' ? 'Batch ' . (int)$d['batch_number'] : ($d['batch_code'] ?? '—');
            ?>
                <div class="max-w-4xl space-y-6">
                    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 flex flex-col md:flex-row items-center gap-6">
                        <div class="w-24 h-24 rounded-full bg-green-600/20 border-2 border-green-500/50 flex items-center justify-center text-3xl font-bold text-green-400 overflow-hidden flex-shrink-0 relative">
                            <?php
                            $sp_photo = trim($d['photo_path'] ?? '');
                            $sp_photo_url = $sp_photo ? htmlspecialchars($sp_photo, ENT_QUOTES, 'UTF-8') : '';
                            $sp_initial = strtoupper(substr($d['full_name'] ?? '?', 0, 1));
                            if ($sp_photo_url): ?>
                            <img src="<?php echo $sp_photo_url; ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; var f=document.getElementById('specInternPhotoFallback'); if(f) f.style.display='flex';">
                            <span id="specInternPhotoFallback" class="absolute inset-0 rounded-full bg-green-600/20 flex items-center justify-center text-3xl font-bold text-green-400" style="display:none;"><?php echo $sp_initial; ?></span>
                            <?php else: ?>
                            <span><?php echo $sp_initial; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <h2 class="text-2xl font-bold text-white"><?php echo htmlspecialchars($d['full_name'] ?? '—'); ?></h2>
                            <p class="text-gray-400 mt-1"><?php echo htmlspecialchars($batch); ?></p>
                            <p class="text-gray-500 text-sm mt-2">Registered on <?php echo isset($d['reg_date']) ? date('M j, Y', strtotime($d['reg_date'])) : '—'; ?></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Personal Details</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Date of Birth</dt><dd class="text-white"><?php echo !empty($d['dob']) ? date('M j, Y', strtotime($d['dob'])) : '—'; ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Gender</dt><dd class="text-white"><?php echo htmlspecialchars($d['gender'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Phone</dt><dd class="text-white"><?php echo htmlspecialchars($d['phone'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Email</dt><dd class="text-white"><?php echo htmlspecialchars($d['email'] ?? '—'); ?></dd></div>
                                <div class="border-b border-gray-700/50 pb-2">
                                    <dt class="text-gray-400 mb-1">Address</dt>
                                    <dd class="text-white"><?php echo nl2br(htmlspecialchars($d['address'] ?? '—')); ?></dd>
                                    <dd class="text-gray-400 text-xs mt-1"><?php echo htmlspecialchars(($d['state'] ?? '') . ' - ' . ($d['postal_code'] ?? '')); ?></dd>
                                </div>
                                <?php if (!empty($d['aadhaar_number'])): $aad = preg_replace('/\D/', '', $d['aadhaar_number']); ?>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Aadhaar</dt><dd class="text-white">XXXX XXXX <?php echo htmlspecialchars(substr($aad, -4)); ?></dd></div>
                                <?php endif; ?>
                            </dl>
                        </div>

                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Academic & Internship</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">College</dt><dd class="text-white text-right"><?php echo htmlspecialchars($d['college'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Course</dt><dd class="text-white"><?php echo htmlspecialchars($d['course_type'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Degree Year</dt><dd class="text-white"><?php echo htmlspecialchars($d['degree_year'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-400">Batch code</dt><dd class="text-white font-mono text-xs"><?php echo htmlspecialchars($d['batch_code'] ?? '—'); ?></dd></div>
                                <div class="pt-2 border-t border-gray-700">
                                    <dt class="text-gray-400 mb-2">Coordinator</dt>
                                    <dd class="text-white"><?php echo htmlspecialchars($d['coord_name'] ?? '—'); ?></dd>
                                    <dd class="text-gray-400 text-xs"><?php echo htmlspecialchars($d['coord_phone'] ?? ''); ?> · <?php echo htmlspecialchars($d['coord_email'] ?? ''); ?></dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <?php if (!empty(trim($d['reason_for_internship'] ?? ''))): ?>
                    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Reason for joining internship</h3>
                        <p class="text-gray-300 whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($d['reason_for_internship'])); ?></p>
                    </div>
                    <?php endif; ?>

                    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Documents & Verification</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between items-center"><dt class="text-gray-400">Photo</dt><dd class="text-white flex items-center gap-2"><?php
                            if (!empty($d['photo_path'])) {
                                $pv = htmlspecialchars($d['photo_path'], ENT_QUOTES);
                                $pv_initial = htmlspecialchars(strtoupper(substr($d['full_name'] ?? '?', 0, 1)));
                                echo "<a href='" . $pv . "' target='_blank' class='flex items-center gap-2'><span class='relative w-12 h-12 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0'><img src='" . $pv . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-lg font-bold text-gray-400' style='display:none'>" . $pv_initial . "</span></span><span>" . htmlspecialchars(basename($d['photo_path'])) . "</span></a>";
                            } else {
                                echo '—';
                            }
                            ?></dd></div>
                            <div class="flex justify-between"><dt class="text-gray-400">NOC</dt><dd class="text-white"><?php echo !empty($d['noc_path']) ? basename($d['noc_path']) : (!empty($d['noc_brought']) ? 'Brought along' : '—'); ?></dd></div>
                            <?php if (isset($d['photo_verified']) || isset($d['noc_verified']) || isset($d['pre_paid']) || isset($d['amount_paid'])): ?>
                            <div class="flex justify-between mt-2 pt-2 border-t border-gray-700"><dt class="text-gray-400">Photo verified</dt><dd class="text-white"><?php echo !empty($d['photo_verified']) ? 'Yes' : 'No'; ?></dd></div>
                            <div class="flex justify-between"><dt class="text-gray-400">NOC received</dt><dd class="text-white"><?php echo !empty($d['noc_verified']) ? 'Yes' : 'No'; ?></dd></div>
                            <div class="flex justify-between"><dt class="text-gray-400">Pre-paid</dt><dd class="text-white"><?php echo !empty($d['pre_paid']) ? 'Yes' : 'No'; ?></dd></div>
                            <div class="flex justify-between"><dt class="text-gray-400">Amount paid</dt><dd class="text-white"><?php echo htmlspecialchars($d['amount_paid'] ?? '—'); ?></dd></div>
                            <?php endif; ?>
                        </dl>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
    <?php if ($intern && $intern_user !== null): ?>
    <script>
    (function() {
        var registrationId = <?php echo (int)$id; ?>;
        var deactivateMsg = "Do you want to deactivate this Intern? When you click OK, the Intern's login credentials will become invalid until you activate it manually.";
        var activateMsg = "Do you want to activate this Intern? They will be able to log in again to their dashboard.";
        function sendActive(value) {
            var fd = new FormData();
            fd.append('registration_id', registrationId);
            fd.append('active', value);
            fetch('set_intern_active.php', { method: 'POST', body: fd, credentials: 'include' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.ok) window.location.reload();
                    else alert(data.message || 'Action failed.');
                })
                .catch(function() { alert('Request failed.'); });
        }
        var btnDeactivate = document.getElementById('btnDeactivate');
        if (btnDeactivate) {
            btnDeactivate.addEventListener('click', function() {
                if (confirm(deactivateMsg)) sendActive(0);
            });
        }
        var btnActivate = document.getElementById('btnActivate');
        if (btnActivate) {
            btnActivate.addEventListener('click', function() {
                if (confirm(activateMsg)) sendActive(1);
            });
        }
    })();
    </script>
    <?php endif; ?>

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

