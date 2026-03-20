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

$submissions_list = $conn->query("SELECT id, full_name, joining_date, position_job_title, department, created_at FROM joining_form_submissions ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Joining Form Control - IT Admin | I Lit My Sport</title>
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
                    <h1 class="text-2xl font-black text-[#0a192f]">Joining Form Hub</h1>
                    <p class="text-slate-500 text-sm mt-1">Managed onboarding schemas and candidate submissions.</p>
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

                    <div class="bg-blue-600 rounded-3xl p-8 text-white shadow-xl shadow-blue-200/50 animate-in" style="animation-delay: 0.1s">
                        <div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center text-xl mb-4">🔗</div>
                        <h3 class="font-black text-sm uppercase tracking-widest mb-2">Public Gateway</h3>
                        <p class="text-xs text-blue-100 leading-relaxed mb-6 font-bold">Candidates can access the self-service joining form via the public portal link.</p>
                        <a href="joining_form.html" target="_blank" class="inline-block px-5 py-2.5 bg-white text-blue-600 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all hover:bg-blue-50">View Gateway &rarr;</a>
                    </div>
                </div>

                <!-- Submissions Table (Right) -->
                <div class="lg:col-span-8 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in" style="animation-delay: 0.2s">
                    <div class="p-8 border-b border-slate-100">
                        <h2 class="text-lg font-black text-[#0a192f]">Registry Submissions</h2>
                        <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Full-service lifecycle logs • Managed entries</p>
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
                                        <tr class="hover:bg-slate-50/50 transition-colors">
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
                                                <a href="joining_form_view_print.php?id=<?php echo $row['id']; ?>" target="_blank" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm">Audit View</a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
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
</body>
</html>
<?php $conn->close(); ?>
