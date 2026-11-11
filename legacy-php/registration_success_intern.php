<?php
require_once __DIR__ . '/includes/session_init.php';

$show = $_SESSION['intern_show_credentials'] ?? false;
$unique_id = $_SESSION['intern_unique_id'] ?? '';
$password = $_SESSION['intern_password'] ?? '';
$mentor_allocation = $_SESSION['mentor_auto_allocation'] ?? null;

if ($show && $unique_id && $password) {
    unset($_SESSION['intern_show_credentials'], $_SESSION['intern_unique_id'], $_SESSION['intern_password']);
}

// Clear allocation info from session
if ($mentor_allocation) {
    unset($_SESSION['mentor_auto_allocation']);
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
    <title>Registration Successful - Intern | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>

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
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen flex items-center justify-center p-4 relative overflow-hidden">
    <div class="max-w-md w-full bg-white rounded-2xl shadow-lg p-8 text-center">
        <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <span class="text-4xl">✓</span>
        </div>
        <h1 class="text-2xl font-bold text-gray-800 mb-2">Registration Successful</h1>
        <p class="text-gray-600 mb-6">Your intern registration has been submitted. Use the credentials below to log in and access your Intern Dashboard.</p>
        <?php if ($show && $unique_id && $password): ?>
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 text-left">
            <p class="text-sm font-medium text-amber-800 mb-1">Unique ID</p>
            <p class="text-lg font-mono font-bold text-gray-900 mb-3"><?php echo htmlspecialchars($unique_id); ?></p>
            <p class="text-sm font-medium text-amber-800 mb-1">Password</p>
            <p class="text-lg font-mono font-bold text-gray-900"><?php echo htmlspecialchars($password); ?></p>
            <p class="text-xs text-amber-700 mt-2">Save these credentials. Use role <strong>Interns</strong> on the login page.</p>
        </div>
        <?php endif; ?>
        
        <?php if ($mentor_allocation && is_array($mentor_allocation)): ?>
            <?php if ($mentor_allocation['success'] ?? false): ?>
            <div class="bg-green-50 border border-green-200 rounded-xl p-4 mb-6 text-left">
                <p class="text-sm font-medium text-green-800 mb-2">✓ Mentor Auto-Assigned</p>
                <p class="text-base font-semibold text-gray-900"><?php echo htmlspecialchars($mentor_allocation['mentor_name'] ?? 'Assigned Mentor'); ?></p>
                <p class="text-xs text-green-700 mt-2">Your mentor has been automatically assigned for all 4 weeks based on registration order.</p>
            </div>
            <?php else: ?>
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-6 text-left">
                <p class="text-sm font-medium text-blue-800 mb-1">ℹ Mentor Assignment</p>
                <p class="text-xs text-blue-700"><?php echo htmlspecialchars($mentor_allocation['message'] ?? 'Mentor will be assigned by your coordinator.'); ?></p>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="space-y-3">
            <a href="login.html" class="block w-full py-3 px-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl transition">Go to Login</a>
            <a href="index.html" class="block w-full py-3 px-4 border border-gray-300 text-gray-700 font-medium rounded-xl hover:bg-gray-50 transition">Back to Home</a>
        </div>
    </div>
</body>
</html>

