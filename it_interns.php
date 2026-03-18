<?php
require_once __DIR__ . '/includes/session_init.php';

$role = trim((string)($_SESSION['role'] ?? ''));
$allowed = (stripos($role, 'Super Admin') !== false) || (stripos($role, 'IT Support') !== false);
if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in'] || !$allowed) {
    header("Location: login.html");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}

$has_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$has_reg = $has_reg && $has_reg->num_rows > 0;

// Ensure column exists for displaying stored password to IT
$col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'");
$sel_password = ($col_disp && $col_disp->num_rows > 0) ? ", u.intern_password_display" : "";

// All interns from registrations; left join to users for login credentials
$sql = "SELECT r.id AS registration_id, r.full_name, r.email, r.phone, r.batch_code, r.batch_number, r.college, r.reg_date,
        u.id AS user_id, u.username" . $sel_password . "
        FROM registrations r
        LEFT JOIN users u ON u.role = 'Interns' AND " . ($has_reg ? "u.registration_id = r.id" : "u.username = CONCAT('INT', LPAD(r.id, 5, '0'))") . "
        WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
        ORDER BY r.batch_number ASC, r.full_name";
$res = $conn->query($sql);
$interns = [];
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $interns[] = $row;
    }
}

// Mentor Management setting (default activated = 1)
$mentor_management_enabled = 1;
$conn->query("CREATE TABLE IF NOT EXISTS app_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) NOT NULL, setting_value TEXT, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uk_setting_key (setting_key))");
$ar = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'mentor_management_enabled' LIMIT 1");
if ($ar && $ar->num_rows > 0) {
    $rv = $ar->fetch_assoc();
    $mentor_management_enabled = (int)($rv['setting_value'] ?? 1);
} else {
    $conn->query("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('mentor_management_enabled', '1')");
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
    <title>Interns – Login credentials | IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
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


    <?php $it_nav_active = 'interns'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-slate-800 border-b border-slate-700 px-6 py-4 flex-shrink-0 flex justify-between items-center">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden flex-shrink-0 mr-2 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            
            <div>
                <h1 class="text-2xl font-bold text-white">Interns</h1>
                <p class="text-slate-400 text-sm mt-1">All interns and their login credentials (username and password). Use Reset/Create login to set or reset password.</p>
            </div>
            <a href="it_dashboard.php" class="px-4 py-2 bg-slate-600 hover:bg-slate-500 text-white rounded-lg font-medium transition">← Back to IT Dashboard</a>
        </header>

        <div class="flex-shrink-0 border-b border-slate-700 bg-slate-800/80 px-6 flex gap-1">
            <button type="button" id="tab-interns" class="it-interns-tab px-4 py-3 font-medium transition rounded-t-lg bg-slate-700 text-white border-b-2 border-blue-400 -mb-px" data-tab="interns">Interns</button>
            <button type="button" id="tab-management" class="it-interns-tab px-4 py-3 font-medium transition rounded-t-lg text-slate-400 hover:text-white hover:bg-slate-700/50" data-tab="management">Management</button>
        </div>

        <div id="panel-interns" class="flex-1 overflow-y-auto p-6">
            <div class="mb-4 flex items-center gap-3">
                <label for="intern-search" class="text-slate-400 text-sm whitespace-nowrap">Search</label>
                <input type="text" id="intern-search" placeholder="Search by name, email, batch, college, username…" class="flex-1 max-w-md px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
            </div>
            <div class="rounded-xl border border-slate-700 bg-slate-800/50 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-800 text-slate-300 border-b border-slate-700">
                            <tr>
                                <th class="p-3 font-medium">#</th>
                                <th class="p-3 font-medium">Name</th>
                                <th class="p-3 font-medium">Email</th>
                                <th class="p-3 font-medium">Batch</th>
                                <th class="p-3 font-medium">College</th>
                                <th class="p-3 font-medium">Username</th>
                                <th class="p-3 font-medium">Password</th>
                                <th class="p-3 font-medium">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($interns as $i => $row): 
                                $rid = (int)$row['registration_id'];
                                $username = trim($row['username'] ?? '');
                                $has_login = $username !== '';
                            ?>
                            <tr class="border-b border-slate-700/50 hover:bg-slate-700/20" data-reg-id="<?php echo $rid; ?>">
                                <td class="p-3 text-slate-400"><?php echo $i + 1; ?></td>
                                <td class="p-3 text-white font-medium"><?php echo htmlspecialchars($row['full_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($row['email'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($row['batch_code'] ?? $row['batch_number'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></td>
                                <td class="p-3 font-mono text-amber-300" data-username-cell><?php echo $has_login ? htmlspecialchars($username) : '—'; ?></td>
                                <td class="p-3 font-mono text-green-300" data-password-cell>
                                    <span data-password-display><?php 
                                    $disp_pass = isset($row['intern_password_display']) ? trim($row['intern_password_display']) : '';
                                    echo $disp_pass !== '' ? htmlspecialchars($disp_pass) : '—';
                                    ?></span>
                                </td>
                                <td class="p-3">
                                    <button type="button" class="btn-reset px-3 py-1.5 rounded-lg text-xs font-medium bg-amber-600 hover:bg-amber-500 text-white transition" data-reg-id="<?php echo $rid; ?>"><?php echo $has_login ? 'Reset password' : 'Create login'; ?></button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div id="intern-search-no-results" class="p-12 text-center text-slate-500 hidden">No interns match your search.</div>
                <?php if (empty($interns)): ?>
                <div class="p-12 text-center text-slate-500">No interns in the database.</div>
                <?php endif; ?>
            </div>
            <p class="text-slate-500 text-xs mt-4">Password shown is the last one set via Reset/Create login. For interns who still show &quot;—&quot;, click &quot;Reset password&quot; once to set and display credentials.</p>
        </div>

        <div id="panel-management" class="flex-1 overflow-y-auto p-6 hidden">
            <div class="rounded-xl border border-slate-700 bg-slate-800/50 p-6 max-w-xl">
                <h2 class="text-lg font-bold text-white border-b border-slate-600 pb-3 mb-4">Mentor Management</h2>
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-slate-300 font-medium">Mentor Management</p>
                        <p class="text-slate-500 text-sm mt-1">When <strong>activated</strong>, specialists (mentors) see only interns assigned to them for the current week. When <strong>deactivated</strong>, all interns are visible to all specialists.</p>
                    </div>
                    <button type="button" id="mentorManagementToggle" role="switch" aria-checked="<?php echo $mentor_management_enabled ? 'true' : 'false'; ?>" class="relative inline-flex h-7 w-12 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 focus:ring-offset-slate-900 <?php echo $mentor_management_enabled ? 'bg-blue-600' : 'bg-slate-600'; ?>">
                        <span class="pointer-events-none inline-block h-6 w-5 translate-x-1 rounded-full bg-white shadow ring-0 transition translate-y-0.5 <?php echo $mentor_management_enabled ? 'translate-x-6' : 'translate-x-1'; ?>" id="mentorToggleThumb"></span>
                    </button>
                </div>
                <p class="text-slate-500 text-xs mt-4" id="mentorManagementStatus"><?php echo $mentor_management_enabled ? 'Activated: specialists see only their assigned interns.' : 'Deactivated: all specialists see all interns.'; ?></p>
            </div>
        </div>
    </main>

    <script>
    (function() {
        var searchInput = document.getElementById('intern-search');
        var tableBody = document.querySelector('#panel-interns tbody');
        var noResultsEl = document.getElementById('intern-search-no-results');
        if (searchInput && tableBody) {
            searchInput.addEventListener('input', function() {
                var q = this.value.trim().toLowerCase();
                var rows = tableBody.querySelectorAll('tr');
                var visible = 0;
                rows.forEach(function(tr) {
                    var name = (tr.querySelector('td:nth-child(2)') || {}).textContent || '';
                    var email = (tr.querySelector('td:nth-child(3)') || {}).textContent || '';
                    var batch = (tr.querySelector('td:nth-child(4)') || {}).textContent || '';
                    var college = (tr.querySelector('td:nth-child(5)') || {}).textContent || '';
                    var username = (tr.querySelector('td[data-username-cell]') || {}).textContent || '';
                    var combined = (name + ' ' + email + ' ' + batch + ' ' + college + ' ' + username).toLowerCase();
                    var show = q === '' || combined.indexOf(q) !== -1;
                    tr.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                if (noResultsEl) noResultsEl.classList.toggle('hidden', q === '' || visible > 0);
            });
        }

        var tabInterns = document.getElementById('tab-interns');
        var tabManagement = document.getElementById('tab-management');
        var panelInterns = document.getElementById('panel-interns');
        var panelManagement = document.getElementById('panel-management');
        function showTab(name) {
            var isInterns = name === 'interns';
            if (panelInterns) panelInterns.classList.toggle('hidden', !isInterns);
            if (panelManagement) panelManagement.classList.toggle('hidden', isInterns);
            if (tabInterns) {
                tabInterns.classList.toggle('bg-slate-700', isInterns);
                tabInterns.classList.toggle('text-white', isInterns);
                tabInterns.classList.toggle('border-b-2', isInterns);
                tabInterns.classList.toggle('border-blue-400', isInterns);
                tabInterns.classList.toggle('-mb-px', isInterns);
                tabInterns.classList.toggle('text-slate-400', !isInterns);
            }
            if (tabManagement) {
                tabManagement.classList.toggle('bg-slate-700', !isInterns);
                tabManagement.classList.toggle('text-white', !isInterns);
                tabManagement.classList.toggle('border-b-2', !isInterns);
                tabManagement.classList.toggle('border-blue-400', !isInterns);
                tabManagement.classList.toggle('-mb-px', !isInterns);
                tabManagement.classList.toggle('text-slate-400', isInterns);
            }
        }
        if (tabInterns) tabInterns.addEventListener('click', function() { showTab('interns'); });
        if (tabManagement) tabManagement.addEventListener('click', function() { showTab('management'); });

        var toggle = document.getElementById('mentorManagementToggle');
        var thumb = document.getElementById('mentorToggleThumb');
        var statusEl = document.getElementById('mentorManagementStatus');
        if (toggle) {
            toggle.addEventListener('click', function() {
                var on = this.getAttribute('aria-checked') === 'true';
                on = !on;
                this.setAttribute('aria-checked', on ? 'true' : 'false');
                this.classList.toggle('bg-blue-600', on);
                this.classList.toggle('bg-slate-600', !on);
                if (thumb) {
                    thumb.classList.toggle('translate-x-6', on);
                    thumb.classList.toggle('translate-x-1', !on);
                }
                if (statusEl) statusEl.textContent = on ? 'Activated: specialists see only their assigned interns.' : 'Deactivated: all specialists see all interns.';
                var fd = new FormData();
                fd.append('enabled', on ? '1' : '0');
                fetch('save_mentor_management_setting.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!data.ok) alert(data.message || 'Could not save.');
                    })
                    .catch(function() { alert('Could not save.'); });
            });
        }
    })();
    document.querySelectorAll('.btn-reset').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var regId = this.getAttribute('data-reg-id');
            var tr = this.closest('tr');
            var passwordCell = tr.querySelector('[data-password-cell]');
            var usernameCell = tr.querySelector('[data-username-cell]');
            var originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = '…';
            var fd = new FormData();
            fd.append('registration_id', regId);
            fetch('it_reset_intern_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    btn.disabled = false;
                    btn.textContent = data.ok ? 'Reset password' : originalText;
                    if (data.ok) {
                        if (usernameCell) usernameCell.textContent = data.username || usernameCell.textContent;
                        var displaySpan = passwordCell.querySelector('[data-password-display]');
                        if (displaySpan) displaySpan.textContent = data.password || '—';
                    } else {
                        alert(data.message || 'Failed');
                    }
                })
                .catch(function() {
                    btn.disabled = false;
                    btn.textContent = originalText;
                    alert('Request failed.');
                });
        });
    });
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

