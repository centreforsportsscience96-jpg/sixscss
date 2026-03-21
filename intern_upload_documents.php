<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header("Location: intern_attendance.php");
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
$registration = null;
$success_msg = '';
$error_msg = '';

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

if ($reg_id > 0) {
    $stmt = $conn->prepare("SELECT noc_path, noc_brought FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $row = $res->fetch_assoc()) $registration = $row;
    $stmt->close();
}

// Handle NOC upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['noc_document']) && $reg_id > 0) {
    $file = $_FILES['noc_document'];
    $max_size = 50 * 1024; // 50 KB
    $allowed_types = ['image/jpeg', 'image/jpg', 'application/pdf'];
    $allowed_ext = ['jpg', 'jpeg', 'pdf'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'Please select a file to upload.';
    } elseif (($file['size'] ?? 0) > $max_size) {
        $error_msg = 'File must be 50 KB or less.';
    } else {
        $mime = $file['type'] ?? '';
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($mime, $allowed_types, true) || !in_array($ext, $allowed_ext, true)) {
            $error_msg = 'Only JPEG and PDF files are allowed.';
        } else {
            $upload_dir = __DIR__ . '/uploads/interns/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $save_ext = ($mime === 'application/pdf') ? 'pdf' : 'jpg';
            $filename = $reg_id . '_noc.' . $save_ext;
            $path = $upload_dir . $filename;
            if (move_uploaded_file($file['tmp_name'], $path)) {
                $noc_path_rel = 'uploads/interns/' . $filename;
                $upd = $conn->prepare("UPDATE registrations SET noc_path = ? WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
                $upd->bind_param("si", $noc_path_rel, $reg_id);
                if ($upd->execute()) {
                    $success_msg = 'NOC document uploaded successfully. It is visible to Front Desk and Specialists.';
                    $registration = array_merge($registration ?? [], ['noc_path' => $noc_path_rel, 'noc_brought' => $registration['noc_brought'] ?? 0]);
                } else {
                    $error_msg = 'Upload saved but database update failed.';
                }
                $upd->close();
            } else {
                $error_msg = 'Could not save the file. Please try again.';
            }
        }
    }
}

// Read current state after possible update
if ($reg_id > 0) {
    $stmt = $conn->prepare("SELECT noc_path, noc_brought FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $row = $res->fetch_assoc()) $registration = $row;
    $stmt->close();
}

$conn->close();

$has_noc = !empty($registration['noc_path']);
$noc_brought = !empty($registration['noc_brought']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Upload Documents | Intern</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Sports Science Engine
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📋 My Attendance</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Internship Program</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-b border-white/50 p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div class="flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <span class="font-bold">Sports Science Engine</span>
            </div>
            <a href="intern_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-[#0a192f]">Upload Documents</h1>
                <p class="text-slate-500 text-sm mt-1">Upload your NOC document. It is stored in your registration and visible to Front Desk and Specialists.</p>
            </div>

            <?php if ($success_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-600/50 text-green-300 rounded-xl text-sm"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-600/50 text-red-300 rounded-xl text-sm"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 space-y-6">
                <div>
                    <h2 class="text-lg font-bold border-b border-white/50 pb-2 mb-4">NOC Document</h2>
                    <p class="text-slate-500 text-sm mb-4">JPEG or PDF, max 50 KB. This document is stored in your registration and visible to Front Desk and Specialists.</p>

                    <?php if ($has_noc): ?>
                    <div class="mb-4 p-4 bg-gray-900/50 rounded-lg flex items-center justify-between">
                        <span class="text-green-400">Current file: <?php echo htmlspecialchars(basename($registration['noc_path'])); ?></span>
                        <a href="<?php echo htmlspecialchars($registration['noc_path']); ?>" target="_blank" class="text-blue-400 hover:underline text-sm">View</a>
                    </div>
                    <p class="text-slate-500 text-xs mb-4">Upload a new file to replace the existing one.</p>
                    <?php elseif ($noc_brought): ?>
                    <p class="text-slate-500 text-sm mb-4">You acknowledged bringing the NOC at registration. You can upload a copy below for records.</p>
                    <?php endif; ?>

                    <form method="post" enctype="multipart/form-data" class="space-y-4">
                        <div>
                            <label class="block text-sm text-slate-500 mb-2">Choose file (JPEG or PDF, max 50 KB)</label>
                            <input type="file" name="noc_document" accept=".jpeg,.jpg,.pdf,image/jpeg,application/pdf" required class="w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-yellow-600/30 file:text-yellow-400 file:font-medium">
                        </div>
                        <button type="submit" class="bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-bold px-6 py-3 rounded-lg transition">Upload NOC</button>
                    </form>
                </div>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>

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

