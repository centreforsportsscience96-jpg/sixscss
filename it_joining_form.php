<?php
require_once __DIR__ . '/includes/session_init.php';

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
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

// Ensure joining form tables exist
$conn->query("CREATE TABLE IF NOT EXISTS joining_form_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(64) NOT NULL UNIQUE,
  setting_value VARCHAR(255) NOT NULL DEFAULT '1',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$conn->query("INSERT IGNORE INTO joining_form_settings (setting_key, setting_value) VALUES ('section_1_enabled', '1'), ('section_2_enabled', '1')");
$conn->query("CREATE TABLE IF NOT EXISTS joining_form_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  joining_date DATE NULL,
  full_name VARCHAR(255) NOT NULL,
  dob DATE NULL,
  gender VARCHAR(20) NULL,
  contact_number VARCHAR(50) NULL,
  email VARCHAR(255) NULL,
  permanent_address_line1 VARCHAR(500) NULL,
  permanent_address_line2 VARCHAR(500) NULL,
  permanent_postal_code VARCHAR(20) NULL,
  permanent_city VARCHAR(100) NULL,
  permanent_state VARCHAR(100) NULL,
  permanent_country VARCHAR(100) NULL,
  present_address_line1 VARCHAR(500) NULL,
  present_address_line2 VARCHAR(500) NULL,
  present_postal_code VARCHAR(20) NULL,
  present_city VARCHAR(100) NULL,
  present_state VARCHAR(100) NULL,
  present_country VARCHAR(100) NULL,
  position_job_title VARCHAR(255) NULL,
  employment_type VARCHAR(255) NULL,
  department VARCHAR(100) NULL,
  documents_submitted VARCHAR(500) NULL,
  bank_name VARCHAR(255) NULL,
  account_holder_name VARCHAR(255) NULL,
  account_number VARCHAR(100) NULL,
  ifsc_code VARCHAR(50) NULL,
  employee_signature_date DATE NULL,
  hr_representative_name VARCHAR(255) NULL,
  hr_signature_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$cr_dept = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'department'");
if ($cr_dept && $cr_dept->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN department VARCHAR(100) NULL AFTER employment_type");
}
$cr_join = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'joining_date'");
if ($cr_join && $cr_join->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN joining_date DATE NULL AFTER id");
}
$cr_pin = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'permanent_postal_code'");
if ($cr_pin && $cr_pin->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN permanent_postal_code VARCHAR(20) NULL AFTER permanent_address_line2");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN permanent_city VARCHAR(100) NULL AFTER permanent_postal_code");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN permanent_state VARCHAR(100) NULL AFTER permanent_city");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN permanent_country VARCHAR(100) NULL AFTER permanent_state");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN present_postal_code VARCHAR(20) NULL AFTER present_address_line2");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN present_city VARCHAR(100) NULL AFTER present_postal_code");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN present_state VARCHAR(100) NULL AFTER present_city");
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN present_country VARCHAR(100) NULL AFTER present_state");
}

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sections'])) {
    $s1 = isset($_POST['section_1_enabled']) ? '1' : '0';
    $s2 = isset($_POST['section_2_enabled']) ? '1' : '0';
    $st1 = $conn->prepare("UPDATE joining_form_settings SET setting_value = ? WHERE setting_key = 'section_1_enabled'");
    $st2 = $conn->prepare("UPDATE joining_form_settings SET setting_value = ? WHERE setting_key = 'section_2_enabled'");
    if ($st1) { $st1->bind_param("s", $s1); $st1->execute(); $st1->close(); }
    if ($st2) { $st2->bind_param("s", $s2); $st2->execute(); $st2->close(); }
    $success_msg = 'Form section visibility saved.';
}

$section_1_enabled = true;
$section_2_enabled = true;
$sr = $conn->query("SELECT setting_key, setting_value FROM joining_form_settings WHERE setting_key IN ('section_1_enabled','section_2_enabled')");
if ($sr && $sr->num_rows > 0) {
    while ($r = $sr->fetch_assoc()) {
        if ($r['setting_key'] === 'section_1_enabled') $section_1_enabled = (int)$r['setting_value'] === 1;
        if ($r['setting_key'] === 'section_2_enabled') $section_2_enabled = (int)$r['setting_value'] === 1;
    }
}

$submissions = [];
$res = $conn->query("SELECT id, joining_date, full_name, dob, gender, contact_number, email, position_job_title, employment_type, department, created_at FROM joining_form_submissions ORDER BY created_at DESC");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) $submissions[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Joining Form – IT Control</title>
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


    <?php $it_nav_active = 'joining_form'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-slate-800 border-b border-slate-700 px-6 py-4 flex-shrink-0">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" class="md:hidden flex-shrink-0 mr-2 text-gray-400 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            
            <h1 class="text-2xl font-bold text-white">Joining Form</h1>
            <p class="text-slate-400 text-sm mt-1">Control which sections appear on the Joining Information Form and view all submissions.</p>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg): ?>
                <div class="mb-4 p-4 bg-green-900/30 border border-green-500/50 text-green-300 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-4 p-4 bg-red-900/30 border border-red-500/50 text-red-300 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="mb-8 bg-slate-800 border border-slate-700 rounded-2xl p-6">
                <h2 class="text-lg font-bold text-white border-b border-slate-600 pb-2 mb-4">Form section visibility</h2>
                <p class="text-slate-400 text-sm mb-4">When a section is unchecked and saved, it will be hidden on the Joining Information Form. Section 1 = Personal Details + Employment. Section 2 = Documents, Bank Details, Declaration.</p>
                <form method="post">
                    <input type="hidden" name="save_sections" value="1">
                    <div class="flex flex-wrap gap-6 mb-4">
                        <label class="flex items-center gap-2 cursor-pointer text-slate-300">
                            <input type="checkbox" name="section_1_enabled" value="1" class="w-4 h-4 rounded text-blue-500" <?php echo $section_1_enabled ? 'checked' : ''; ?>>
                            <span>Show Section 1 (Personal Details & Employment)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer text-slate-300">
                            <input type="checkbox" name="section_2_enabled" value="1" class="w-4 h-4 rounded text-blue-500" <?php echo $section_2_enabled ? 'checked' : ''; ?>>
                            <span>Show Section 2 (Documents, Bank, Declaration)</span>
                        </label>
                    </div>
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white font-medium rounded-lg transition">Save visibility</button>
                </form>
                <p class="mt-4 text-slate-500 text-sm">
                    <a href="joining_information_form.php" target="_blank" class="text-blue-400 hover:underline">Open Joining Information Form →</a>
                </p>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-700 flex items-center justify-between">
                    <h2 class="text-lg font-bold text-white">Joining form registrations</h2>
                    <span class="text-slate-500 text-sm"><?php echo count($submissions); ?> submission(s)</span>
                </div>
                <div class="overflow-x-auto max-h-[60vh] overflow-y-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-900/80 text-slate-400 uppercase tracking-wider sticky top-0">
                            <tr>
                                <th class="p-3 font-medium">Sl.no</th>
                                <th class="p-3 font-medium">Name</th>
                                <th class="p-3 font-medium">Email</th>
                                <th class="p-3 font-medium">Contact</th>
                                <th class="p-3 font-medium">Position</th>
                                <th class="p-3 font-medium">Employment type</th>
                                <th class="p-3 font-medium">Department</th>
                                <th class="p-3 font-medium">Joining date</th>
                                <th class="p-3 font-medium">Submitted at</th>
                                <th class="p-3 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-700">
                            <?php foreach ($submissions as $idx => $s): ?>
                            <tr class="hover:bg-slate-700/30">
                                <td class="p-3 text-slate-400"><?php echo (int)($idx + 1); ?></td>
                                <td class="p-3 font-medium text-white"><?php echo htmlspecialchars($s['full_name']); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($s['email'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($s['contact_number'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($s['position_job_title'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($s['employment_type'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php echo htmlspecialchars($s['department'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-300"><?php
                                    $jd = $s['joining_date'] ?? '';
                                    if ($jd !== '' && $jd !== null && $jd !== '0000-00-00') {
                                        $ts = strtotime($jd);
                                        echo $ts ? date('M j, Y', $ts) : htmlspecialchars($jd);
                                    } else {
                                        // Fallback: show submission date when joining date was not recorded (old submissions)
                                        $created = $s['created_at'] ?? null;
                                        if ($created) {
                                            $t = strtotime($created);
                                            echo $t ? date('M j, Y', $t) . ' <span class="text-slate-500 text-xs">(submitted)</span>' : '—';
                                        } else {
                                            echo '—';
                                        }
                                    }
                                ?></td>
                                <td class="p-3 text-slate-400"><?php echo date('M j, Y g:i A', strtotime($s['created_at'])); ?></td>
                                <td class="p-3 text-right">
                                    <a href="it_joining_form_view.php?id=<?php echo (int)$s['id']; ?>" class="text-blue-400 hover:underline">View</a>
                                    <?php if (!empty(trim($s['email'] ?? ''))): ?>
                                    <span class="inline-block mx-1 text-slate-500">|</span>
                                    <button type="button" class="btn-send-credentials text-green-400 hover:text-green-300 hover:underline" data-id="<?php echo (int)$s['id']; ?>" data-name="<?php echo htmlspecialchars($s['full_name'] ?? ''); ?>" data-email="<?php echo htmlspecialchars($s['email'] ?? ''); ?>">Send email</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($submissions)): ?>
                            <tr><td colspan="10" class="p-8 text-center text-slate-500">No joining form submissions yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal: Send credentials email -->
    <div id="credentialsModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
        <div class="bg-slate-800 border border-slate-600 rounded-xl shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-bold text-white mb-4">Send staff account credentials</h3>
            <p id="modalTo" class="text-slate-400 text-sm mb-4"></p>
            <div class="space-y-4">
                <div>
                    <label class="block text-slate-400 text-sm mb-1">Employee Name</label>
                    <input type="text" id="modalEmployeeName" readonly class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-slate-400 text-sm mb-1">Username <span class="text-red-400">*</span></label>
                    <input type="text" id="modalUsername" required placeholder="e.g. john@css.com" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
                <div>
                    <label class="block text-slate-400 text-sm mb-1">Password <span class="text-red-400">*</span></label>
                    <input type="text" id="modalPassword" required placeholder="Temporary password" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
                <div>
                    <label class="block text-slate-400 text-sm mb-1">Role</label>
                    <select id="modalRole" class="w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-blue-500 outline-none">
                        <option value="IT Support">IT Support</option>
                        <option value="Specialist">Specialist</option>
                        <option value="Admin">Admin</option>
                        <option value="Super Admin">Super Admin</option>
                        <option value="Coach">Coach</option>
                        <option value="Interns">Interns</option>
                        <option value="Staff">Staff</option>
                    </select>
                </div>
            </div>
            <div id="modalStatus" class="mt-4 text-sm hidden"></div>
            <div class="mt-6 flex justify-end gap-2">
                <button type="button" id="modalCancel" class="px-4 py-2 text-slate-400 hover:text-white">Cancel</button>
                <button type="button" id="modalSend" class="px-4 py-2 bg-green-600 hover:bg-green-500 text-white font-medium rounded-lg transition">Send email</button>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var modal = document.getElementById('credentialsModal');
        var modalTo = document.getElementById('modalTo');
        var modalEmployeeName = document.getElementById('modalEmployeeName');
        var modalUsername = document.getElementById('modalUsername');
        var modalPassword = document.getElementById('modalPassword');
        var modalRole = document.getElementById('modalRole');
        var modalStatus = document.getElementById('modalStatus');
        var modalCancel = document.getElementById('modalCancel');
        var modalSend = document.getElementById('modalSend');
        var currentId = null;

        function openModal(id, name, email) {
            currentId = id;
            modalTo.textContent = 'To: ' + email;
            modalEmployeeName.value = name || '';
            modalUsername.value = '';
            modalPassword.value = '';
            modalRole.value = 'Staff';
            modalStatus.classList.add('hidden');
            modalStatus.textContent = '';
            modal.classList.remove('hidden');
            modalUsername.focus();
        }
        function closeModal() {
            modal.classList.add('hidden');
            currentId = null;
        }

        document.querySelectorAll('.btn-send-credentials').forEach(function(btn) {
            btn.addEventListener('click', function() {
                openModal(
                    this.getAttribute('data-id'),
                    this.getAttribute('data-name'),
                    this.getAttribute('data-email')
                );
            });
        });
        modalCancel.addEventListener('click', closeModal);
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
        });

        modalSend.addEventListener('click', function() {
            var username = modalUsername.value.trim();
            var password = modalPassword.value.trim();
            if (!username || !password) {
                modalStatus.classList.remove('hidden');
                modalStatus.className = 'mt-4 text-sm text-red-400';
                modalStatus.textContent = 'Please enter Username and Password.';
                return;
            }
            if (!currentId) return;
            modalSend.disabled = true;
            modalStatus.classList.add('hidden');
            var fd = new FormData();
            fd.append('id', currentId);
            fd.append('username', username);
            fd.append('password', password);
            fd.append('role', modalRole.value);
            fetch('api_send_staff_credentials_email.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.ok) {
                        modalStatus.classList.remove('hidden');
                        modalStatus.className = 'mt-4 text-sm text-green-400';
                        modalStatus.textContent = data.message || 'Email sent.';
                        setTimeout(closeModal, 1500);
                    } else {
                        modalStatus.classList.remove('hidden');
                        modalStatus.className = 'mt-4 text-sm text-red-400';
                        modalStatus.textContent = data.error || 'Failed to send email.';
                    }
                })
                .catch(function() {
                    modalStatus.classList.remove('hidden');
                    modalStatus.className = 'mt-4 text-sm text-red-400';
                    modalStatus.textContent = 'Request failed. Please try again.';
                })
                .finally(function() { modalSend.disabled = false; });
        });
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
<?php $conn->close(); ?>

