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
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'joining_form'; $it_on_dashboard = false; require_once __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-[#f4f7fb] border-b border-white/50 px-6 py-4 flex-shrink-0">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <h1 class="text-2xl font-bold text-[#0a192f]">Joining Form</h1>
            <p class="text-slate-500 text-sm mt-1">Control which sections appear on the Joining Information Form and view all submissions.</p>
        </header>

        <div class="flex-1 overflow-y-auto p-6">
            <?php if ($success_msg): ?>
                <div class="mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>
            <div class="mb-8 bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 class="text-lg font-black text-slate-800 border-b border-slate-100 pb-2 mb-4">Form section visibility</h2>
                <p class="text-slate-500 text-sm mb-4">When a section is unchecked and saved, it will be hidden on the Joining Information Form. Section 1 = Personal Details + Employment. Section 2 = Documents, Bank Details, Declaration.</p>
                <form method="post">
                    <input type="hidden" name="save_sections" value="1">
                    <div class="flex flex-wrap gap-6 mb-4">
                        <label class="flex items-center gap-2 cursor-pointer text-slate-600 font-medium">
                            <input type="checkbox" name="section_1_enabled" value="1" class="w-4 h-4 rounded text-blue-500" <?php echo $section_1_enabled ? 'checked' : ''; ?>>
                            <span>Show Section 1 (Personal Details &amp; Employment)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer text-slate-600 font-medium">
                            <input type="checkbox" name="section_2_enabled" value="1" class="w-4 h-4 rounded text-blue-500" <?php echo $section_2_enabled ? 'checked' : ''; ?>>
                            <span>Show Section 2 (Documents, Bank, Declaration)</span>
                        </label>
                    </div>
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg transition shadow-sm">Save visibility</button>
                </form>
                <p class="mt-4 text-slate-500 text-sm">
                    <a href="joining_information_form.php" target="_blank" class="text-blue-600 hover:underline">Open Joining Information Form →</a>
                </p>
            </div>

            <div class="bg-white rounded-2xl border border-slate-100 overflow-hidden shadow-sm">
                <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-lg font-black text-slate-800">Joining form registrations</h2>
                    <span class="text-slate-400 text-sm font-medium"><?php echo count($submissions); ?> submission(s)</span>
                </div>
                <div class="overflow-x-auto max-h-[60vh] overflow-y-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider sticky top-0 border-b border-slate-100">
                            <tr>
                                <th class="p-3 font-semibold">Sl.no</th>
                                <th class="p-3 font-semibold">Name</th>
                                <th class="p-3 font-semibold">Email</th>
                                <th class="p-3 font-semibold">Contact</th>
                                <th class="p-3 font-semibold">Position</th>
                                <th class="p-3 font-semibold">Employment type</th>
                                <th class="p-3 font-semibold">Department</th>
                                <th class="p-3 font-semibold">Joining date</th>
                                <th class="p-3 font-semibold">Submitted at</th>
                                <th class="p-3 font-semibold text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($submissions as $idx => $s): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-3 text-slate-500"><?php echo (int)($idx + 1); ?></td>
                                <td class="p-3 font-semibold text-slate-800"><?php echo htmlspecialchars($s['full_name']); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($s['email'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($s['contact_number'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($s['position_job_title'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($s['employment_type'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php echo htmlspecialchars($s['department'] ?? '—'); ?></td>
                                <td class="p-3 text-slate-500"><?php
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
                                <td class="p-3 text-slate-500"><?php echo date('M j, Y g:i A', strtotime($s['created_at'])); ?></td>
                                <td class="p-3 text-right">
                                    <a href="it_joining_form_view.php?id=<?php echo (int)$s['id']; ?>" class="text-blue-400 hover:underline">View</a>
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

