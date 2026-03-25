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
  blood_group VARCHAR(20) NULL,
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
$obcol = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'onboarded_at'");
if ($obcol && $obcol->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN onboarded_at DATETIME NULL DEFAULT NULL");
    $conn->query("UPDATE joining_form_submissions SET onboarded_at = COALESCE(created_at, NOW()) WHERE onboarded_at IS NULL");
}
$bgcol = $conn->query("SHOW COLUMNS FROM joining_form_submissions LIKE 'blood_group'");
if ($bgcol && $bgcol->num_rows === 0) {
    $conn->query("ALTER TABLE joining_form_submissions ADD COLUMN blood_group VARCHAR(20) NULL DEFAULT NULL AFTER email");
}

$conn->query("CREATE TABLE IF NOT EXISTS registration_form_registry (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  description TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

$success_msg = '';
$error_msg = '';

$edit_reg_form_id = isset($_GET['edit_reg_form']) ? (int)$_GET['edit_reg_form'] : 0;
$edit_reg_form = null;
if ($edit_reg_form_id > 0) {
    $est = $conn->prepare("SELECT id, name, description, is_active FROM registration_form_registry WHERE id = ? LIMIT 1");
    if ($est) {
        $est->bind_param("i", $edit_reg_form_id);
        $est->execute();
        $er = $est->get_result();
        $edit_reg_form = $er ? $er->fetch_assoc() : null;
        $est->close();
    }
    if (!$edit_reg_form) {
        $edit_reg_form_id = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reg_form_create'])) {
    $nm = trim((string)($_POST['new_reg_form_name'] ?? ''));
    $ds = trim((string)($_POST['new_reg_form_description'] ?? ''));
    if ($nm === '') {
        $error_msg = 'Registration form name is required.';
    } else {
        $ins = $conn->prepare("INSERT INTO registration_form_registry (name, description, is_active) VALUES (?, ?, 1)");
        if ($ins) {
            $ins->bind_param("ss", $nm, $ds);
            if ($ins->execute()) {
                $success_msg = 'Registration form created.';
            } else {
                $error_msg = 'Could not create registration form.';
            }
            $ins->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reg_form_update'])) {
    $rid = (int)($_POST['reg_form_id'] ?? 0);
    $nm = trim((string)($_POST['reg_form_name'] ?? ''));
    $ds = trim((string)($_POST['reg_form_description'] ?? ''));
    $act = isset($_POST['reg_form_active']) ? 1 : 0;
    if ($rid <= 0 || $nm === '') {
        $error_msg = 'Invalid registration form update.';
    } else {
        $upd = $conn->prepare("UPDATE registration_form_registry SET name = ?, description = ?, is_active = ? WHERE id = ?");
        if ($upd) {
            $upd->bind_param("ssii", $nm, $ds, $act, $rid);
            if ($upd->execute()) {
                $success_msg = 'Registration form updated.';
                header('Location: it_joining_form.php');
                exit;
            }
            $error_msg = 'Could not update registration form.';
            $upd->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reg_form_delete'])) {
    $rid = (int)($_POST['reg_form_delete_id'] ?? 0);
    if ($rid > 0) {
        $del = $conn->prepare("DELETE FROM registration_form_registry WHERE id = ?");
        if ($del) {
            $del->bind_param("i", $rid);
            if ($del->execute()) {
                $success_msg = 'Registration form removed.';
            }
            $del->close();
        }
    }
}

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

$submissions_list = $conn->query("SELECT id, full_name, joining_date, position_job_title, department, created_at, onboarded_at FROM joining_form_submissions ORDER BY created_at DESC");
$submission_count = ($submissions_list && $submissions_list->num_rows > 0) ? (int) $submissions_list->num_rows : 0;
$registration_forms_list = $conn->query("SELECT id, name, description, is_active, updated_at FROM registration_form_registry ORDER BY name ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Forms Control - IT Admin | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .animate-in { animation: slide-up 0.4s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php $it_nav_active = 'joining_form'; include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-transparent z-10 relative p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center">
                <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-[#0a192f]">Forms Hub</h1>
                    <p class="text-slate-500 text-sm mt-1">Joining gateway calibration, registration form registry, and candidate submissions.</p>
                </div>
            </div>
            <a href="it_dashboard.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">
                &larr; Dashboard
            </a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <?php if ($success_msg): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 rounded-2xl text-sm font-bold animate-in">
                    <?php echo htmlspecialchars($success_msg); ?>
                </div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">
                    <?php echo htmlspecialchars($error_msg); ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                <!-- Visibility Control (Left) -->
                <div class="lg:col-span-4 space-y-6">
                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 animate-in">
                        <h2 class="text-lg font-black text-[#0a192f] mb-4">Form Calibration</h2>
                        <p class="text-slate-500 text-xs font-bold uppercase tracking-widest mb-6 leading-relaxed">Toggle visible sections on the public-facing joining gateway.</p>
                        
                        <form method="POST" class="space-y-6">
                            <input type="hidden" name="save_sections" value="1">
                            
                            <label class="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition-all group">
                                <span class="text-sm font-bold text-slate-700 group-hover:text-[#0a192f]">Section 1: Global Identity</span>
                                <input type="checkbox" name="section_1_enabled" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20" <?php echo $section_1_enabled ? 'checked' : ''; ?>>
                            </label>
                            
                            <label class="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition-all group">
                                <span class="text-sm font-bold text-slate-700 group-hover:text-[#0a192f]">Section 2: Banking & Payroll</span>
                                <input type="checkbox" name="section_2_enabled" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20" <?php echo $section_2_enabled ? 'checked' : ''; ?>>
                            </label>

                            <button type="submit" class="w-full px-6 py-4 bg-[#0a192f] hover:bg-slate-800 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-slate-200 transition-all active:scale-95">Update Schema</button>
                        </form>
                    </div>

                    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 animate-in" style="animation-delay: 0.08s">
                        <h2 class="text-lg font-black text-[#0a192f] mb-4">Registration form</h2>
                        <p class="text-slate-500 text-xs font-bold uppercase tracking-widest mb-6 leading-relaxed">Create, edit, or retire named registration form entries (operational registry).</p>

                        <?php if ($edit_reg_form): ?>
                            <form method="post" class="space-y-4 mb-6 p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                                <input type="hidden" name="reg_form_update" value="1">
                                <input type="hidden" name="reg_form_id" value="<?php echo (int)$edit_reg_form['id']; ?>">
                                <p class="text-[10px] font-black uppercase tracking-widest text-[#005af5]">Editing</p>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Name</label>
                                    <input type="text" name="reg_form_name" required value="<?php echo htmlspecialchars($edit_reg_form['name']); ?>" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Description</label>
                                    <textarea name="reg_form_description" rows="2" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none resize-y"><?php echo htmlspecialchars((string)($edit_reg_form['description'] ?? '')); ?></textarea>
                                </div>
                                <label class="flex items-center justify-between p-3 bg-white border border-slate-100 rounded-xl cursor-pointer">
                                    <span class="text-xs font-bold text-slate-600">Active</span>
                                    <input type="checkbox" name="reg_form_active" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600" <?php echo !empty($edit_reg_form['is_active']) ? 'checked' : ''; ?>>
                                </label>
                                <div class="flex gap-2">
                                    <button type="submit" class="flex-1 px-4 py-3 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest">Save</button>
                                    <a href="it_joining_form.php" class="px-4 py-3 bg-white border border-slate-200 text-slate-600 rounded-xl text-[10px] font-black uppercase tracking-widest text-center hover:bg-slate-50">Cancel</a>
                                </div>
                            </form>
                        <?php else: ?>
                            <form method="post" class="space-y-4 mb-6">
                                <input type="hidden" name="reg_form_create" value="1">
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">New form name</label>
                                    <input type="text" name="new_reg_form_name" placeholder="e.g. Athlete intake — Q2" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] placeholder:text-slate-300 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Description <span class="text-slate-300 font-normal normal-case">(optional)</span></label>
                                    <textarea name="new_reg_form_description" rows="2" placeholder="Internal notes for staff" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-700 placeholder:text-slate-300 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none resize-y"></textarea>
                                </div>
                                <button type="submit" class="w-full px-6 py-3 bg-[#005af5] hover:bg-blue-700 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-blue-200/50 transition-all active:scale-95">Add registration form</button>
                            </form>
                        <?php endif; ?>

                        <div class="border-t border-slate-100 pt-6">
                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Registry</p>
                            <?php if ($registration_forms_list && $registration_forms_list->num_rows > 0): ?>
                                <ul class="space-y-3 max-h-64 overflow-y-auto pr-1 custom-scrollbar">
                                    <?php while ($rf = $registration_forms_list->fetch_assoc()): ?>
                                        <li class="p-4 bg-slate-50 border border-slate-100 rounded-2xl flex flex-col gap-2">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <span class="text-sm font-black text-[#0a192f] block truncate"><?php echo htmlspecialchars($rf['name']); ?></span>
                                                    <?php if (!empty($rf['description'])): ?>
                                                        <span class="text-xs text-slate-500 mt-1 line-clamp-2"><?php echo htmlspecialchars($rf['description']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="shrink-0 px-2 py-0.5 rounded-lg text-[9px] font-black uppercase tracking-wider <?php echo !empty($rf['is_active']) ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-500'; ?>">
                                                    <?php echo !empty($rf['is_active']) ? 'Active' : 'Off'; ?>
                                                </span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                                <a href="it_joining_form.php?edit_reg_form=<?php echo (int)$rf['id']; ?>" class="text-[10px] font-black uppercase tracking-widest text-blue-600 hover:text-blue-800">Edit</a>
                                                <form method="post" class="inline" onsubmit="return confirm('Delete this registration form entry?');">
                                                    <input type="hidden" name="reg_form_delete" value="1">
                                                    <input type="hidden" name="reg_form_delete_id" value="<?php echo (int)$rf['id']; ?>">
                                                    <button type="submit" class="text-[10px] font-black uppercase tracking-widest text-red-500 hover:text-red-700 bg-transparent border-0 cursor-pointer p-0">Delete</button>
                                                </form>
                                            </div>
                                        </li>
                                    <?php endwhile; ?>
                                </ul>
                            <?php else: ?>
                                <p class="text-sm font-bold text-slate-400 text-center py-6">No registration forms yet. Add one above.</p>
                            <?php endif; ?>
                        </div>

                        <div class="mt-6 pt-6 border-t border-slate-100">
                            <p class="text-xs text-slate-500 leading-relaxed mb-3">Public athlete / visitor registration lives at <strong class="text-[#0a192f]">register.html</strong>.</p>
                            <a href="register.html" target="_blank" rel="noopener noreferrer" class="inline-block w-full text-center px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-[#0a192f] rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Open registration page &rarr;</a>
                        </div>
                    </div>

                    <div class="bg-blue-600 rounded-3xl p-8 text-white shadow-xl shadow-blue-200/50 animate-in" style="animation-delay: 0.1s">
                        <div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center text-xl mb-4">🔗</div>
                        <h3 class="font-black text-sm uppercase tracking-widest mb-2">Public Gateway</h3>
                        <p class="text-xs text-blue-100 leading-relaxed mb-6 font-bold">Candidates can access the self-service joining form via the public portal link.</p>
                        <a href="joining_information_form.php" target="_blank" class="inline-block px-5 py-2.5 bg-white text-blue-600 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all hover:bg-blue-50">View Gateway &rarr;</a>
                    </div>
                </div>

                <!-- Submissions Table (Right) -->
                <div class="lg:col-span-8 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in" style="animation-delay: 0.2s">
                    <div class="p-8 border-b border-slate-100">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                            <div>
                                <h2 class="text-lg font-black text-[#0a192f]">Registry Submissions</h2>
                                <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Full-service lifecycle logs • Managed entries</p>
                            </div>
                            <?php if ($submission_count > 0): ?>
                                <label class="w-full sm:max-w-xs shrink-0">
                                    <span class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Search</span>
                                    <input type="search" id="registry-submissions-search" autocomplete="off" placeholder="Name, role, department…" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] placeholder:text-slate-400 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white">
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Candidate Manifest</th>
                                    <th class="p-5">Unit / Division</th>
                                    <th class="p-5 text-center">Dispatch Stamp</th>
                                    <th class="p-5 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($submissions_list && $submissions_list->num_rows > 0): ?>
                                    <?php while ($row = $submissions_list->fetch_assoc()): ?>
                                        <tr class="submission-registry-row hover:bg-slate-50/50 transition-colors">
                                            <td class="p-5">
                                                <div class="flex flex-col">
                                                    <span class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars($row['full_name']); ?></span>
                                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['position_job_title'] ?? 'N/A'); ?></span>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                    <?php echo htmlspecialchars($row['department'] ?: 'SYSTEMS'); ?>
                                                </span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <div class="flex flex-col items-center">
                                                    <span class="text-xs font-bold text-slate-600"><?php echo date('M j, Y', strtotime($row['created_at'])); ?></span>
                                                    <span class="text-[9px] text-slate-400 font-bold mt-0.5">Joined: <?php echo $row['joining_date'] ? date('M j', strtotime($row['joining_date'])) : 'Pending'; ?></span>
                                                </div>
                                            </td>
                                            <td class="p-5 text-right">
                                                <div class="flex flex-col items-end gap-2">
                                                    <?php if (!empty($row['onboarded_at'])): ?>
                                                        <span class="inline-flex px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-widest bg-emerald-100 text-emerald-800 border border-emerald-200">Onboarded</span>
                                                    <?php else: ?>
                                                        <button type="button" class="onboard-open-btn px-4 py-2 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm"
                                                            data-onboard-id="<?php echo (int)$row['id']; ?>"
                                                            data-candidate-name="<?php echo htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                            Onboard
                                                        </button>
                                                    <?php endif; ?>
                                                    <a href="it_joining_form_view.php?id=<?php echo (int)$row['id']; ?>" target="_blank" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm">Audit View</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                    <tr id="registry-submissions-no-match" class="hidden">
                                        <td colspan="4" class="p-10 text-center text-sm font-bold text-slate-400">No submissions match your search.</td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="p-20 text-center">
                                            <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-200 border border-slate-100">
                                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                            </div>
                                            <p class="text-sm font-bold text-slate-400">Registry is currently empty.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Onboard candidate: send credentials email (info@) -->
    <div id="onboard-modal" class="fixed inset-0 z-[60] hidden" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" data-onboard-dismiss></div>
        <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
            <div class="pointer-events-auto w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-100 overflow-hidden animate-in">
                <div class="p-6 border-b border-slate-100 bg-slate-50/80">
                    <h3 class="text-lg font-black text-[#0a192f]">Onboard candidate</h3>
                    <p id="onboard-modal-subtitle" class="text-xs text-slate-500 mt-1 font-semibold"></p>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-2">Credentials email is sent from info@ilitmysport.com</p>
                </div>
                <form id="onboard-form" class="p-6 space-y-4">
                    <input type="hidden" name="id" id="onboard_submission_id" value="">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Username</label>
                        <input type="text" name="username" id="onboard_username" required autocomplete="username" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Password</label>
                        <input type="password" name="password" id="onboard_password" required autocomplete="new-password" class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-1">Role</label>
                        <select name="role" id="onboard_role" required class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white"
                            title="Must match a role on the login page (Admin/Frontdesk covers Admin, Staff, Frontdesk, Department Head)">
                            <option value="Staff">Staff → Admin/Frontdesk login</option>
                            <option value="IT Support">IT Support</option>
                            <option value="Admin">Admin</option>
                            <option value="Specialist">Specialist</option>
                            <option value="Frontdesk">Frontdesk → Admin/Frontdesk login</option>
                            <option value="Department Head">Department Head → Admin/Frontdesk login</option>
                            <option value="Athlete">Athlete</option>
                            <option value="Visitor">Visitor</option>
                        </select>
                    </div>
                    <p id="onboard-form-error" class="text-sm font-bold text-red-600 hidden"></p>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" id="onboard-send-btn" class="flex-1 px-4 py-3 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Send</button>
                        <button type="button" class="px-4 py-3 bg-white border border-slate-200 text-slate-600 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-slate-50" data-onboard-dismiss>Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var modal = document.getElementById('onboard-modal');
        var form = document.getElementById('onboard-form');
        var subtitle = document.getElementById('onboard-modal-subtitle');
        var sid = document.getElementById('onboard_submission_id');
        var errEl = document.getElementById('onboard-form-error');
        var sendBtn = document.getElementById('onboard-send-btn');

        function openModal(id, name) {
            form.reset();
            sid.value = String(id);
            subtitle.textContent = name ? name : 'Submission #' + id;
            errEl.classList.add('hidden');
            errEl.textContent = '';
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeModal() {
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        document.querySelectorAll('.onboard-open-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(parseInt(btn.getAttribute('data-onboard-id'), 10), btn.getAttribute('data-candidate-name') || '');
            });
        });

        var dismissers = modal.querySelectorAll('[data-onboard-dismiss]');
        dismissers.forEach(function (el) { el.addEventListener('click', closeModal); });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            errEl.classList.add('hidden');
            errEl.textContent = '';
            var fd = new FormData(form);
            sendBtn.disabled = true;
            fetch('api_send_staff_credentials_email.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    sendBtn.disabled = false;
                    if (data.ok) {
                        if (data.warning && data.message) {
                            window.alert(data.message);
                        }
                        window.location.reload();
                        return;
                    }
                    errEl.textContent = data.error || 'Could not send email.';
                    errEl.classList.remove('hidden');
                })
                .catch(function () {
                    sendBtn.disabled = false;
                    errEl.textContent = 'Network error. Please try again.';
                    errEl.classList.remove('hidden');
                });
        });
    })();

    (function () {
        var input = document.getElementById('registry-submissions-search');
        if (!input) return;
        var rows = document.querySelectorAll('tr.submission-registry-row');
        var noMatch = document.getElementById('registry-submissions-no-match');
        function filterRegistry() {
            var q = (input.value || '').toLowerCase().trim();
            var visible = 0;
            rows.forEach(function (tr) {
                var text = (tr.textContent || '').toLowerCase();
                var show = !q || text.indexOf(q) !== -1;
                tr.classList.toggle('hidden', !show);
                if (show) visible++;
            });
            if (noMatch) {
                noMatch.classList.toggle('hidden', !(visible === 0 && q !== ''));
            }
        }
        input.addEventListener('input', filterRegistry);
    })();
    </script>
</body>
</html>
<?php $conn->close(); ?>
