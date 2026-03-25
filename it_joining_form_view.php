<?php
require_once __DIR__ . '/includes/session_init.php';

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    header('Location: login.html');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: it_joining_form.php');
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

$stmt = $conn->prepare("SELECT * FROM joining_form_submissions WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();
$conn->close();

if (!$row) {
    header('Location: it_joining_form.php');
    exit;
}

function esc($v) { return $v !== null && $v !== '' ? htmlspecialchars($v) : '—'; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Joining Form #<?php echo (int)$row['id']; ?> – IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; }
    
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
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen p-6 relative flex flex-col items-center">
    <div class="max-w-4xl w-full">
        <div class="mb-8 flex items-center justify-between">
            <a href="it_joining_form.php" class="px-5 py-2.5 bg-white/80 hover:bg-white text-slate-600 border border-slate-200 rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">
                &larr; Back to Registry
            </a>
            <div class="text-right">
                <h1 class="text-2xl font-black text-[#0a192f]">Audit View [<?php echo (int)($row['id'] ?? 0); ?>]</h1>
                <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Staff Access Entry • Registry Verified</p>
            </div>
        </div>

        <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
            <div class="p-10 border-b border-slate-100 bg-slate-50/30">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 bg-[#0a192f] rounded-2xl flex items-center justify-center text-white shadow-lg">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    </div>
                    <div>
                        <h2 class="text-xl font-black text-[#0a192f] leading-tight"><?php echo esc($row['full_name']); ?></h2>
                        <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">SUBMITTED: <?php echo date('M j, Y • g:i A', strtotime($row['created_at'])); ?></p>
                    </div>
                </div>
            </div>

            <div class="p-10 space-y-12">
                <!-- Section: Personal Details -->
                <section>
                    <div class="flex items-center gap-3 mb-6">
                        <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                        <h3 class="text-[10px] font-black text-blue-600 uppercase tracking-[0.2em]">Personal Constraints</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-12 gap-y-6">
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Full Name</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['full_name']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Joining Schedule</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['joining_date']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Birth Certification</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['dob']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Gender Orientation</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['gender']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Contact Protocol</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['contact_number']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Electronic Host (Email)</p>
                            <p class="text-sm font-bold text-[#0a192f] lowercase"><?php echo esc($row['email']); ?></p>
                        </div>
                        <div class="space-y-1 md:col-span-2">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Blood Group</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['blood_group'] ?? ''); ?></p>
                        </div>
                    </div>
                    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-x-12 gap-y-6 pt-6 border-t border-slate-100">
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Permanent Residency</p>
                            <p class="text-xs font-medium text-slate-600 leading-relaxed"><?php echo esc($row['permanent_address_line1']); ?><?php echo $row['permanent_address_line2'] ? '<br>' . esc($row['permanent_address_line2']) : ''; ?><?php if (!empty($row['permanent_postal_code']) || !empty($row['permanent_city'])) { echo '<br>' . esc($row['permanent_postal_code'] ?? '') . ' ' . esc($row['permanent_city'] ?? '') . ', ' . esc($row['permanent_state'] ?? '') . ' ' . esc($row['permanent_country'] ?? ''); } ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Present Residency</p>
                            <p class="text-xs font-medium text-slate-600 leading-relaxed"><?php echo esc($row['present_address_line1']); ?><?php echo $row['present_address_line2'] ? '<br>' . esc($row['present_address_line2']) : ''; ?><?php if (!empty($row['present_postal_code']) || !empty($row['present_city'])) { echo '<br>' . esc($row['present_postal_code'] ?? '') . ' ' . esc($row['present_city'] ?? '') . ', ' . esc($row['present_state'] ?? '') . ' ' . esc($row['present_country'] ?? ''); } ?></p>
                        </div>
                    </div>
                </section>

                <!-- Section: Employment -->
                <section>
                    <div class="flex items-center gap-3 mb-6">
                        <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                        <h3 class="text-[10px] font-black text-blue-600 uppercase tracking-[0.2em]">Operational Constraints</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="p-6 bg-slate-50 border border-slate-100 rounded-2xl">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Designation</p>
                            <p class="text-xs font-bold text-[#0a192f] tracking-tight"><?php echo esc($row['position_job_title']); ?></p>
                        </div>
                        <div class="p-6 bg-slate-50 border border-slate-100 rounded-2xl">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Audit Class</p>
                            <p class="text-xs font-bold text-[#0a192f] tracking-tight"><?php echo esc($row['employment_type']); ?></p>
                        </div>
                        <div class="p-6 bg-slate-50 border border-slate-100 rounded-2xl">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Operational Unit</p>
                            <p class="text-xs font-bold text-[#0a192f] tracking-tight"><?php echo esc($row['department'] ?? 'GEN'); ?></p>
                        </div>
                    </div>
                </section>

                <!-- Section: Bank & Finance -->
                <section>
                    <div class="flex items-center gap-3 mb-6">
                        <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                        <h3 class="text-[10px] font-black text-blue-600 uppercase tracking-[0.2em]">Financial Protocols</h3>
                    </div>
                    <div class="p-8 bg-blue-50/50 border border-blue-100 rounded-3xl grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-blue-400 uppercase tracking-widest">Institute (Bank)</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['bank_name']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-blue-400 uppercase tracking-widest">Host Identity (Holder)</p>
                            <p class="text-sm font-bold text-[#0a192f]"><?php echo esc($row['account_holder_name']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-blue-400 uppercase tracking-widest">Protocol Address (A/C No)</p>
                            <p class="text-sm font-mono font-bold text-[#0a192f]"><?php echo esc($row['account_number']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-blue-400 uppercase tracking-widest">Routing Key (IFSC)</p>
                            <p class="text-sm font-mono font-bold text-[#0a192f]"><?php echo esc($row['ifsc_code']); ?></p>
                        </div>
                    </div>
                </section>

                <!-- Documents -->
                <section>
                    <div class="flex items-center gap-3 mb-6">
                        <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                        <h3 class="text-[10px] font-black text-blue-600 uppercase tracking-[0.2em]">Submitted Manifest</h3>
                    </div>
                    <div class="p-6 bg-slate-50 border border-slate-100 rounded-2xl">
                        <p class="text-xs font-medium text-slate-600 leading-relaxed"><?php echo esc($row['documents_submitted']); ?></p>
                    </div>
                </section>

                <!-- Declaration -->
                <section class="pb-6">
                    <div class="flex items-center gap-3 mb-6">
                        <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                        <h3 class="text-[10px] font-black text-blue-600 uppercase tracking-[0.2em]">Verification Log</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Entity Signature</p>
                            <p class="text-xs font-bold text-[#0a192f]"><?php echo esc($row['employee_signature_date']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Auditor Name</p>
                            <p class="text-xs font-bold text-[#0a192f]"><?php echo esc($row['hr_representative_name']); ?></p>
                        </div>
                        <div class="space-y-1">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Auditor Signature</p>
                            <p class="text-xs font-bold text-[#0a192f]"><?php echo esc($row['hr_signature_date']); ?></p>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <p class="text-center text-slate-400 text-[10px] font-black uppercase tracking-[0.3em] mt-12 mb-8">End of Diagnostic Audit Record</p>
    </div>
</body>
</html>

