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
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen p-6 relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <div class="max-w-4xl mx-auto">
        <div class="mb-6 flex items-center justify-between">
            <a href="it_joining_form.php" class="text-slate-400 hover:text-white">← Back to Joining Form</a>
        </div>
        <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden">
            <div class="p-6 border-b border-slate-700">
                <h1 class="text-xl font-bold text-white">Joining Form #<?php echo (int)$row['id']; ?></h1>
                <p class="text-slate-400 text-sm mt-1"><?php echo esc($row['full_name']); ?> · Submitted <?php echo date('M j, Y g:i A', strtotime($row['created_at'])); ?></p>
            </div>
            <div class="p-6 space-y-6 text-sm">
                <section>
                    <h2 class="text-slate-400 font-bold uppercase tracking-wider mb-2">Personal details</h2>
                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <dt class="text-slate-500">Full name</dt><dd class="text-white"><?php echo esc($row['full_name']); ?></dd>
                        <dt class="text-slate-500">Joining date</dt><dd class="text-white"><?php echo esc($row['joining_date']); ?></dd>
                        <dt class="text-slate-500">Date of birth</dt><dd class="text-white"><?php echo esc($row['dob']); ?></dd>
                        <dt class="text-slate-500">Gender</dt><dd class="text-white"><?php echo esc($row['gender']); ?></dd>
                        <dt class="text-slate-500">Contact</dt><dd class="text-white"><?php echo esc($row['contact_number']); ?></dd>
                        <dt class="text-slate-500">Email</dt><dd class="text-white"><?php echo esc($row['email']); ?></dd>
                        <dt class="text-slate-500">Permanent address</dt><dd class="text-white"><?php echo esc($row['permanent_address_line1']); ?><?php echo $row['permanent_address_line2'] ? '<br>' . esc($row['permanent_address_line2']) : ''; ?><?php if (!empty($row['permanent_postal_code']) || !empty($row['permanent_city'])) { echo '<br>' . esc($row['permanent_postal_code'] ?? '') . ' ' . esc($row['permanent_city'] ?? '') . ', ' . esc($row['permanent_state'] ?? '') . ' ' . esc($row['permanent_country'] ?? ''); } ?></dd>
                        <dt class="text-slate-500">Present address</dt><dd class="text-white"><?php echo esc($row['present_address_line1']); ?><?php echo $row['present_address_line2'] ? '<br>' . esc($row['present_address_line2']) : ''; ?><?php if (!empty($row['present_postal_code']) || !empty($row['present_city'])) { echo '<br>' . esc($row['present_postal_code'] ?? '') . ' ' . esc($row['present_city'] ?? '') . ', ' . esc($row['present_state'] ?? '') . ' ' . esc($row['present_country'] ?? ''); } ?></dd>
                    </dl>
                </section>
                <section>
                    <h2 class="text-slate-400 font-bold uppercase tracking-wider mb-2">Employment</h2>
                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <dt class="text-slate-500">Position / Job title</dt><dd class="text-white"><?php echo esc($row['position_job_title']); ?></dd>
                        <dt class="text-slate-500">Type of employment</dt><dd class="text-white"><?php echo esc($row['employment_type']); ?></dd>
                        <dt class="text-slate-500">Department</dt><dd class="text-white"><?php echo esc($row['department'] ?? ''); ?></dd>
                    </dl>
                </section>
                <section>
                    <h2 class="text-slate-400 font-bold uppercase tracking-wider mb-2">Documents submitted</h2>
                    <p class="text-white"><?php echo esc($row['documents_submitted']); ?></p>
                </section>
                <section>
                    <h2 class="text-slate-400 font-bold uppercase tracking-wider mb-2">Bank details</h2>
                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <dt class="text-slate-500">Bank name</dt><dd class="text-white"><?php echo esc($row['bank_name']); ?></dd>
                        <dt class="text-slate-500">Account holder</dt><dd class="text-white"><?php echo esc($row['account_holder_name']); ?></dd>
                        <dt class="text-slate-500">Account number</dt><dd class="text-white"><?php echo esc($row['account_number']); ?></dd>
                        <dt class="text-slate-500">IFSC code</dt><dd class="text-white"><?php echo esc($row['ifsc_code']); ?></dd>
                    </dl>
                </section>
                <section>
                    <h2 class="text-slate-400 font-bold uppercase tracking-wider mb-2">Declaration</h2>
                    <dl class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <dt class="text-slate-500">Employee signature date</dt><dd class="text-white"><?php echo esc($row['employee_signature_date']); ?></dd>
                        <dt class="text-slate-500">HR representative</dt><dd class="text-white"><?php echo esc($row['hr_representative_name']); ?></dd>
                        <dt class="text-slate-500">HR signature date</dt><dd class="text-white"><?php echo esc($row['hr_signature_date']); ?></dd>
                    </dl>
                </section>
            </div>
        </div>
    </div>
</body>
</html>

