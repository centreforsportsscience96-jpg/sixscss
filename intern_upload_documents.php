<?php
session_start();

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
    $cr_idcard = $conn->query("SHOW COLUMNS FROM registrations LIKE 'id_card_path'");
    if ($cr_idcard && $cr_idcard->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN id_card_path VARCHAR(500) NULL DEFAULT NULL");
    }
    $stmt = $conn->prepare("SELECT noc_path, noc_brought, id_card_path FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $row = $res->fetch_assoc()) $registration = $row;
    $stmt->close();
}

// Handle ID card upload (2nd uploaded image)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['id_card_document']) && $reg_id > 0) {
    $file = $_FILES['id_card_document'];
    $max_size = 2 * 1024 * 1024; // 2 MB
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png'];
    $allowed_ext = ['jpg', 'jpeg', 'png'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'Please select an image for the ID card.';
    } elseif (($file['size'] ?? 0) > $max_size) {
        $error_msg = 'ID card image must be 2 MB or less.';
    } else {
        $mime = $file['type'] ?? '';
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($mime, $allowed_types, true) || !in_array($ext, $allowed_ext, true)) {
            $error_msg = 'Only JPEG and PNG images are allowed for the ID card.';
        } else {
            $upload_dir = __DIR__ . '/uploads/interns/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $save_ext = ($mime === 'image/png') ? 'png' : 'jpg';
            $filename = $reg_id . '_id_card.' . $save_ext;
            $path = $upload_dir . $filename;
            if (move_uploaded_file($file['tmp_name'], $path)) {
                $id_card_path_rel = 'uploads/interns/' . $filename;
                $upd = $conn->prepare("UPDATE registrations SET id_card_path = ? WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
                $upd->bind_param("si", $id_card_path_rel, $reg_id);
                if ($upd->execute()) {
                    $success_msg = 'ID card image uploaded successfully. You can download it from your Dashboard.';
                    $registration = array_merge($registration ?? [], ['id_card_path' => $id_card_path_rel]);
                } else {
                    $error_msg = 'Upload saved but database update failed.';
                }
                $upd->close();
            } else {
                $error_msg = 'Could not save the ID card file. Please try again.';
            }
        }
    }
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
    $stmt = $conn->prepare("SELECT noc_path, noc_brought, id_card_path FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $row = $res->fetch_assoc()) $registration = $row;
    $stmt->close();
}

$conn->close();

$has_noc = !empty($registration['noc_path']);
$noc_brought = !empty($registration['noc_brought']);
$has_id_card = !empty($registration['id_card_path']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Documents | Intern</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="intern_rules.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📜 Rules &amp; Regulations</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Internship Program</a>
            <a href="intern_upload_documents.php" class="block px-4 py-3 bg-yellow-600/20 border border-yellow-500/50 text-yellow-400 rounded-lg font-medium transition">📄 Upload Documents</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-4 flex justify-between items-center">
            <div class="flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <span class="font-bold">Centre for Sports Science</span>
            </div>
            <a href="intern_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-white">Upload Documents</h1>
                <p class="text-gray-400 text-sm mt-1">Upload your NOC and ID card image. The ID card is the second upload and can be downloaded from your Dashboard.</p>
            </div>

            <?php if ($success_msg): ?>
            <div class="mb-4 p-4 bg-green-900/30 border border-green-600/50 text-green-300 rounded-xl text-sm"><?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
            <div class="mb-4 p-4 bg-red-900/30 border border-red-600/50 text-red-300 rounded-xl text-sm"><?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 space-y-6">
                <div>
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-4">NOC Document</h2>
                    <p class="text-gray-400 text-sm mb-4">JPEG or PDF, max 50 KB. This document is stored in your registration and visible to Front Desk and Specialists.</p>

                    <?php if ($has_noc): ?>
                    <div class="mb-4 p-4 bg-gray-900/50 rounded-lg flex items-center justify-between">
                        <span class="text-green-400">Current file: <?php echo htmlspecialchars(basename($registration['noc_path'])); ?></span>
                        <a href="<?php echo htmlspecialchars($registration['noc_path']); ?>" target="_blank" class="text-blue-400 hover:underline text-sm">View</a>
                    </div>
                    <p class="text-gray-500 text-xs mb-4">Upload a new file to replace the existing one.</p>
                    <?php elseif ($noc_brought): ?>
                    <p class="text-gray-400 text-sm mb-4">You acknowledged bringing the NOC at registration. You can upload a copy below for records.</p>
                    <?php endif; ?>

                    <form method="post" enctype="multipart/form-data" class="space-y-4">
                        <div>
                            <label class="block text-sm text-gray-400 mb-2">Choose file (JPEG or PDF, max 50 KB)</label>
                            <input type="file" name="noc_document" accept=".jpeg,.jpg,.pdf,image/jpeg,application/pdf" required class="w-full text-sm text-gray-400 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-yellow-600/30 file:text-yellow-400 file:font-medium">
                        </div>
                        <button type="submit" class="bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-bold px-6 py-3 rounded-lg transition">Upload NOC</button>
                    </form>
                </div>

                <div class="border-t border-gray-700 pt-6 mt-6">
                    <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-4">ID Card Image</h2>
                    <p class="text-gray-400 text-sm mb-4">Upload your intern ID card image (JPEG or PNG, max 2 MB). This will appear on your Dashboard with a download option and is valid for 30 days from registration.</p>

                    <?php if (!empty($has_id_card)): ?>
                    <div class="mb-4 p-4 bg-gray-900/50 rounded-lg flex items-center justify-between">
                        <span class="text-green-400">Current ID card: <?php echo htmlspecialchars(basename($registration['id_card_path'])); ?></span>
                        <a href="<?php echo htmlspecialchars($registration['id_card_path']); ?>" download class="text-yellow-400 hover:underline text-sm font-medium">Download</a>
                    </div>
                    <p class="text-gray-500 text-xs mb-4">Upload a new image to replace the existing one.</p>
                    <?php endif; ?>

                    <form method="post" enctype="multipart/form-data" class="space-y-4">
                        <input type="hidden" name="id_card_upload" value="1">
                        <div>
                            <label class="block text-sm text-gray-400 mb-2">Choose ID card image (JPEG or PNG, max 2 MB)</label>
                            <input type="file" name="id_card_document" accept=".jpeg,.jpg,.png,image/jpeg,image/png" required class="w-full text-sm text-gray-400 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-yellow-600/30 file:text-yellow-400 file:font-medium">
                        </div>
                        <button type="submit" class="bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-bold px-6 py-3 rounded-lg transition">Upload ID Card</button>
                    </form>
                </div>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
</body>
</html>
