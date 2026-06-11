<?php
require_once __DIR__ . '/includes/session_init.php';

if (empty($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$role = (string)($_SESSION['role'] ?? '');
$effective_role = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : $role;
$user_id = (int)($_SESSION['user_id'] ?? 0);
$message = '';
$message_ok = false;

if ($user_id <= 0) {
    header('Location: login.html');
    exit;
}

function change_password_dashboard_url($role) {
    if ($role === 'IT Support') return 'it_main_dashboard.php';
    if ($role === 'Super Admin') return 'super_admin_dashboard.php';
    if ($role === 'Director') return 'director_dashboard.php';
    if ($role === 'Admin') return 'admin_dashboard.php';
    if ($role === 'Centre Head') return 'centre_head_dashboard.php';
    if ($role === 'Specialist') return 'specialist_dashboard.php';
    if ($role === 'Athlete' || $role === 'Visitor') return 'athlete_dashboard.php';
    if ($role === 'Interns') return 'intern_dashboard.php';
    if ($role === 'Super User') return 'super_user_dashboard.php';
    return 'my_profile.php';
}

$dashboard_url = change_password_dashboard_url($effective_role ?: $role);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if ($current === '') {
        $message = 'Current password is required.';
    } elseif ($new === '' || strlen($new) < 6) {
        $message = 'New password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $message = 'New password and confirmation do not match.';
    } else {
        $conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
        if ($conn->connect_error) {
            $message = 'Database error.';
        } else {
            $stmt = $conn->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            if (!$stmt) {
                $message = 'Database error.';
            } else {
                $stmt->bind_param('i', $user_id);
                $stmt->execute();
                $stmt->bind_result($current_hash);
                $has_user = $stmt->fetch();
                $stmt->close();

                if (!$has_user || !password_verify($current, (string)$current_hash)) {
                    $message = 'Current password is incorrect.';
                } else {
                    $new_hash = password_hash($new, PASSWORD_DEFAULT);
                    $upd = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                    if (!$upd) {
                        $message = 'Database error.';
                    } else {
                        $upd->bind_param('si', $new_hash, $user_id);
                        $message_ok = $upd->execute();
                        $upd->close();
                        $message = $message_ok
                            ? 'Password changed successfully. Please use your new password on next login.'
                            : 'Failed to update password.';
                        if ($message_ok && session_status() === PHP_SESSION_ACTIVE) {
                            session_regenerate_id(true);
                            $_SESSION['_sess_last_regen'] = time();
                        }
                    }
                }
            }
            $conn->close();
        }
    }
}

$nav_active = 'profile';
$it_nav_active = 'profile';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f8fafc; }
    </style>
</head>
<body class="text-[#0a192f] antialiased flex min-h-screen overflow-hidden">
    <?php
    if ($effective_role === 'IT Support') {
        include __DIR__ . '/includes/it_sidebar.php';
    } elseif ($effective_role === 'Super Admin') {
        include __DIR__ . '/includes/super_admin_sidebar.php';
    } elseif ($effective_role === 'Director') {
        include __DIR__ . '/includes/director_sidebar.php';
    } elseif (function_exists('rbac_user_is_specialist_equivalent') && rbac_user_is_specialist_equivalent($effective_role)) {
        include __DIR__ . '/includes/specialist_sidebar.php';
    } else {
        include __DIR__ . '/includes/admin_sidebar.php';
    }
    ?>

    <main class="flex-1 overflow-y-auto p-6 lg:p-10">
        <div class="max-w-2xl mx-auto">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight">Change Password</h1>
                    <p class="text-sm text-slate-500 mt-1">Update the password for your current login.</p>
                </div>
                <a href="my_profile.php" class="px-5 py-2.5 rounded-xl bg-white border border-slate-200 text-blue-600 font-bold text-sm shadow-sm hover:bg-blue-50 transition">Back to Profile</a>
            </div>

            <?php if ($message !== ''): ?>
                <div class="mb-5 p-4 rounded-xl text-sm border <?php echo $message_ok ? 'bg-green-50 text-green-700 border-green-200' : 'bg-red-50 text-red-700 border-red-200'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="post" action="change_my_password.php" class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6 space-y-5">
                <div>
                    <label for="current_password" class="block text-sm font-bold text-slate-600 mb-1">Current Password</label>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password" required class="w-full px-4 py-3 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] focus:ring-2 focus:ring-blue-100 focus:border-blue-500 outline-none">
                </div>
                <div>
                    <label for="new_password" class="block text-sm font-bold text-slate-600 mb-1">New Password</label>
                    <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="6" required class="w-full px-4 py-3 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] focus:ring-2 focus:ring-blue-100 focus:border-blue-500 outline-none">
                </div>
                <div>
                    <label for="confirm_password" class="block text-sm font-bold text-slate-600 mb-1">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="6" required class="w-full px-4 py-3 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] focus:ring-2 focus:ring-blue-100 focus:border-blue-500 outline-none">
                </div>
                <div class="flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between pt-2">
                    <button type="submit" class="px-6 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 transition">Update Password</button>
                    <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="text-sm font-bold text-slate-500 hover:text-blue-600">Back to Workspace</a>
                </div>
            </form>
        </div>
    </main>
</body>
</html>
