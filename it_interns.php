<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}

require_once __DIR__ . '/includes/internship_certificate_data.php';
internship_cert_ensure_table($conn);
$cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr_cert || $cr_cert->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}
$cr_cert_at = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued_at'");
if (!$cr_cert_at || $cr_cert_at->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued_at DATETIME NULL DEFAULT NULL");
}
// Backfill issue timestamp from saved certificate snapshot when the column was never set
$conn->query("UPDATE registrations r INNER JOIN internship_certificate_saved ics ON ics.registration_id = r.id SET r.certificate_issued_at = COALESCE(r.certificate_issued_at, ics.updated_at) WHERE r.certificate_issued = 1 AND r.certificate_issued_at IS NULL");

$has_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
$has_reg = $has_reg && $has_reg->num_rows > 0;

// Ensure column exists for displaying stored password to IT
$col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'");
$sel_password = ($col_disp && $col_disp->num_rows > 0) ? ", u.intern_password_display" : "";

$has_active_col = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if (!$has_active_col || $has_active_col->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1");
}
$sel_active_past = ", COALESCE(u.active, 1) AS account_active";

// All interns from registrations; left join to users for login credentials
$sql = "SELECT r.id AS registration_id, r.full_name, r.email, r.phone, r.batch_code, r.batch_number, r.college, r.reg_date,
        u.id AS user_id, u.username" . $sel_password . "
        FROM registrations r
        LEFT JOIN users u ON u.role = 'Interns' AND " . ($has_reg ? "u.registration_id = r.id" : "u.username = CONCAT('INT', LPAD(r.id, 5, '0'))") . "
        WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
        ORDER BY r.reg_date DESC, r.batch_number ASC, r.full_name";
$res = $conn->query($sql);
$interns = [];
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $interns[] = $row;
    }
}

// Past interns: certificate issued; issue date from saved text, registrations.certificate_issued_at, or saved row timestamp
$sql_past = "SELECT r.id AS registration_id, r.full_name, r.email, r.phone, r.batch_code, r.batch_number, r.college, r.reg_date,
        r.certificate_issued_at,
        u.id AS user_id, u.username" . $sel_password . $sel_active_past . ",
        TRIM(COALESCE(ics.issued_on, '')) AS cert_issued_on,
        ics.updated_at AS cert_saved_updated
        FROM registrations r
        LEFT JOIN internship_certificate_saved ics ON ics.registration_id = r.id
        LEFT JOIN users u ON u.role = 'Interns' AND " . ($has_reg ? "u.registration_id = r.id" : "u.username = CONCAT('INT', LPAD(r.id, 5, '0'))") . "
        WHERE LOWER(TRIM(COALESCE(r.category,''))) = 'intern'
        AND COALESCE(r.certificate_issued, 0) = 1
        ORDER BY COALESCE(ics.updated_at, r.reg_date) DESC, r.full_name ASC";
$past_res = $conn->query($sql_past);
$past_interns = [];
if ($past_res && $past_res->num_rows > 0) {
    while ($row = $past_res->fetch_assoc()) {
        $past_interns[] = $row;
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
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'interns'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Interns';
        $it_header_subtitle = 'All interns and their login credentials (username and password). Use Reset/Create login to set or reset password. Past Interns lists certificate-issued interns with issue date and login activate/deactivate.';
        $it_header_extra = '<a href="it_dashboard.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-shrink-0 border-b border-slate-200 bg-white px-6 flex gap-1 flex-wrap">
            <button type="button" id="tab-interns" class="it-interns-tab px-4 py-3 font-semibold transition rounded-t-lg bg-blue-50 text-blue-600 border-b-2 border-blue-500 -mb-px" data-tab="interns">Interns</button>
            <button type="button" id="tab-past" class="it-interns-tab px-4 py-3 font-semibold transition rounded-t-lg text-slate-500 hover:text-slate-700 hover:bg-slate-50" data-tab="past">Past Interns</button>
            <button type="button" id="tab-management" class="it-interns-tab px-4 py-3 font-semibold transition rounded-t-lg text-slate-500 hover:text-slate-700 hover:bg-slate-50" data-tab="management">Management</button>
        </div>

        <div id="panel-interns" class="flex-1 overflow-y-auto p-6">
            <div class="mb-4 flex items-center gap-3">
                <label for="intern-search" class="text-slate-500 text-sm whitespace-nowrap">Search</label>
                <input type="text" id="intern-search" placeholder="Search by name, email, batch, college, username…" class="flex-1 max-w-md px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 placeholder-slate-400 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
            </div>
            <div class="rounded-xl border border-slate-100 bg-white overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 border-b border-slate-100">
                            <tr>
                                <th class="p-3 font-semibold">#</th>
                                <th class="p-3 font-semibold">Name</th>
                                <th class="p-3 font-semibold">Email</th>
                                <th class="p-3 font-semibold">Batch</th>
                                <th class="p-3 font-semibold">College</th>
                                <th class="p-3 font-semibold">Username</th>
                                <th class="p-3 font-semibold">Password</th>
                                <th class="p-3 font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($interns as $i => $row): 
                                $rid = (int)$row['registration_id'];
                                $username = trim($row['username'] ?? '');
                                $has_login = $username !== '';
                            ?>
                            <tr class="border-b border-slate-100 hover:bg-slate-50" data-reg-id="<?php echo $rid; ?>">
                                <td class="p-3 text-slate-400"><?php echo $i + 1; ?></td>
                                <td class="p-3 text-slate-800 font-semibold"><?php echo htmlspecialchars($row['full_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($row['email'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($row['batch_code'] ?? $row['batch_number'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></td>
                                <td class="p-3 font-mono text-amber-600 font-semibold" data-username-cell><?php echo $has_login ? htmlspecialchars($username) : '—'; ?></td>
                                <td class="p-3 font-mono text-emerald-600 font-semibold" data-password-cell>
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

        <div id="panel-past" class="flex-1 overflow-y-auto p-6 hidden">
            <div class="mb-4 flex items-center gap-3">
                <label for="past-intern-search" class="text-slate-500 text-sm whitespace-nowrap">Search</label>
                <input type="text" id="past-intern-search" placeholder="Search by name, email, batch, college, username…" class="flex-1 max-w-md px-4 py-2 bg-white border border-slate-200 rounded-lg text-slate-700 placeholder-slate-400 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
            </div>
            <div class="rounded-xl border border-slate-100 bg-white overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 border-b border-slate-100">
                            <tr>
                                <th class="p-3 font-semibold">#</th>
                                <th class="p-3 font-semibold">Name</th>
                                <th class="p-3 font-semibold">Email</th>
                                <th class="p-3 font-semibold">Batch</th>
                                <th class="p-3 font-semibold">College</th>
                                <th class="p-3 font-semibold">Certificate issued</th>
                                <th class="p-3 font-semibold">Username</th>
                                <th class="p-3 font-semibold">Login</th>
                                <th class="p-3 font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($past_interns as $i => $row):
                                $rid = (int)$row['registration_id'];
                                $username = trim($row['username'] ?? '');
                                $has_login = $username !== '';
                                $acc_active = (int)($row['account_active'] ?? 1) === 1;
                                $ion = trim($row['cert_issued_on'] ?? '');
                                $issued_at = $row['certificate_issued_at'] ?? null;
                                if ($ion !== '') {
                                    $cert_issued_display = $ion;
                                } elseif (!empty($issued_at)) {
                                    $cert_issued_display = date('M j, Y', strtotime($issued_at));
                                } elseif (!empty($row['cert_saved_updated'])) {
                                    $cert_issued_display = date('M j, Y', strtotime($row['cert_saved_updated']));
                                } else {
                                    $cert_issued_display = '—';
                                }
                            ?>
                            <tr class="border-b border-slate-100 hover:bg-slate-50" data-reg-id="<?php echo $rid; ?>">
                                <td class="p-3 text-slate-400"><?php echo $i + 1; ?></td>
                                <td class="p-3 text-slate-800 font-semibold"><?php echo htmlspecialchars($row['full_name'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($row['email'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($row['batch_code'] ?? $row['batch_number'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($row['college'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-700"><?php echo htmlspecialchars($cert_issued_display); ?></td>
                                <td class="p-3 font-mono text-amber-600 font-semibold" data-past-username-cell><?php echo $has_login ? htmlspecialchars($username) : '—'; ?></td>
                                <td class="p-3" data-login-status-cell>
                                    <?php if (!$has_login): ?>
                                    <span class="text-slate-400 text-xs">No account</span>
                                    <?php elseif ($acc_active): ?>
                                    <span class="inline-flex items-center gap-1.5 text-emerald-700 font-semibold text-xs"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>Active</span>
                                    <?php else: ?>
                                    <span class="inline-flex items-center gap-1.5 text-rose-700 font-semibold text-xs"><span class="w-2 h-2 rounded-full bg-rose-500"></span>Deactivated</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3">
                                    <?php if (!$has_login): ?>
                                    <span class="text-slate-400 text-xs">Create login on Interns tab</span>
                                    <?php else: ?>
                                    <button type="button" class="btn-past-toggle px-3 py-1.5 rounded-lg text-xs font-medium text-white transition <?php echo $acc_active ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'; ?>" data-reg-id="<?php echo $rid; ?>" data-make-active="<?php echo $acc_active ? '0' : '1'; ?>"><?php echo $acc_active ? 'Deactivate' : 'Activate'; ?></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div id="past-intern-search-no-results" class="p-12 text-center text-slate-500 hidden">No past interns match your search.</div>
                <?php if (empty($past_interns)): ?>
                <div class="p-12 text-center text-slate-500">No past interns yet (no issued certificates).</div>
                <?php endif; ?>
            </div>
            <p class="text-slate-500 text-xs mt-4"><strong>Deactivate</strong> blocks sign-in for that username and password. <strong>Activate</strong> restores access. This uses the same account status as other role logins when deactivated.</p>
        </div>

        <div id="panel-management" class="flex-1 overflow-y-auto p-6 hidden">
            <div class="rounded-xl border border-slate-100 bg-white p-6 max-w-xl shadow-sm">
                <h2 class="text-lg font-black text-slate-800 border-b border-slate-100 pb-3 mb-4">Mentor Management</h2>
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-slate-500 font-medium">Mentor Management</p>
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
        var tabPast = document.getElementById('tab-past');
        var tabManagement = document.getElementById('tab-management');
        var panelInterns = document.getElementById('panel-interns');
        var panelPast = document.getElementById('panel-past');
        var panelManagement = document.getElementById('panel-management');
        function setTabButtonActive(btn, on) {
            if (!btn) return;
            btn.classList.toggle('bg-blue-50', on);
            btn.classList.toggle('text-blue-600', on);
            btn.classList.toggle('border-b-2', on);
            btn.classList.toggle('border-blue-500', on);
            btn.classList.toggle('-mb-px', on);
            btn.classList.toggle('text-slate-500', !on);
            btn.classList.toggle('hover:text-slate-700', !on);
            btn.classList.toggle('hover:bg-slate-50', !on);
        }
        function showTab(name) {
            if (panelInterns) panelInterns.classList.toggle('hidden', name !== 'interns');
            if (panelPast) panelPast.classList.toggle('hidden', name !== 'past');
            if (panelManagement) panelManagement.classList.toggle('hidden', name !== 'management');
            setTabButtonActive(tabInterns, name === 'interns');
            setTabButtonActive(tabPast, name === 'past');
            setTabButtonActive(tabManagement, name === 'management');
        }
        if (tabInterns) tabInterns.addEventListener('click', function() { showTab('interns'); });
        if (tabPast) tabPast.addEventListener('click', function() { showTab('past'); });
        if (tabManagement) tabManagement.addEventListener('click', function() { showTab('management'); });

        var pastSearchInput = document.getElementById('past-intern-search');
        var pastTableBody = document.querySelector('#panel-past tbody');
        var pastNoResultsEl = document.getElementById('past-intern-search-no-results');
        if (pastSearchInput && pastTableBody) {
            pastSearchInput.addEventListener('input', function() {
                var q = this.value.trim().toLowerCase();
                var rows = pastTableBody.querySelectorAll('tr');
                var visible = 0;
                rows.forEach(function(tr) {
                    var name = (tr.querySelector('td:nth-child(2)') || {}).textContent || '';
                    var email = (tr.querySelector('td:nth-child(3)') || {}).textContent || '';
                    var batch = (tr.querySelector('td:nth-child(4)') || {}).textContent || '';
                    var college = (tr.querySelector('td:nth-child(5)') || {}).textContent || '';
                    var cert = (tr.querySelector('td:nth-child(6)') || {}).textContent || '';
                    var username = (tr.querySelector('[data-past-username-cell]') || {}).textContent || '';
                    var combined = (name + ' ' + email + ' ' + batch + ' ' + college + ' ' + cert + ' ' + username).toLowerCase();
                    var show = q === '' || combined.indexOf(q) !== -1;
                    tr.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                if (pastNoResultsEl) pastNoResultsEl.classList.toggle('hidden', q === '' || visible > 0);
            });
        }

        document.querySelectorAll('.btn-past-toggle').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var regId = this.getAttribute('data-reg-id');
                var makeActive = this.getAttribute('data-make-active') === '1' ? 1 : 0;
                var tr = this.closest('tr');
                var statusCell = tr ? tr.querySelector('[data-login-status-cell]') : null;
                var originalBtn = this.textContent;
                this.disabled = true;
                var fd = new FormData();
                fd.append('registration_id', regId);
                fd.append('active', String(makeActive));
                fetch('it_intern_toggle_active.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        btn.disabled = false;
                        if (data.ok) {
                            var nowActive = makeActive === 1;
                            btn.setAttribute('data-make-active', nowActive ? '0' : '1');
                            btn.textContent = nowActive ? 'Deactivate' : 'Activate';
                            btn.classList.toggle('bg-rose-600', nowActive);
                            btn.classList.toggle('hover:bg-rose-500', nowActive);
                            btn.classList.toggle('bg-emerald-600', !nowActive);
                            btn.classList.toggle('hover:bg-emerald-500', !nowActive);
                            if (statusCell) {
                                if (nowActive) {
                                    statusCell.innerHTML = '<span class="inline-flex items-center gap-1.5 text-emerald-700 font-semibold text-xs"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>Active</span>';
                                } else {
                                    statusCell.innerHTML = '<span class="inline-flex items-center gap-1.5 text-rose-700 font-semibold text-xs"><span class="w-2 h-2 rounded-full bg-rose-500"></span>Deactivated</span>';
                                }
                            }
                        } else {
                            alert(data.message || 'Failed');
                        }
                    })
                    .catch(function() {
                        btn.disabled = false;
                        alert('Request failed.');
                    });
            });
        });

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

