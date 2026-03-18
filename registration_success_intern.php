<?php
require_once __DIR__ . '/includes/session_init.php';

$show = $_SESSION['intern_show_credentials'] ?? false;
$unique_id = $_SESSION['intern_unique_id'] ?? '';
$password = $_SESSION['intern_password'] ?? '';

if ($show && $unique_id && $password) {
    unset($_SESSION['intern_show_credentials'], $_SESSION['intern_unique_id'], $_SESSION['intern_password']);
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
    <title>Registration Successful - Intern | Centre for Sports Science</title>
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

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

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
        <div class="space-y-3">
            <a href="login.html" class="block w-full py-3 px-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl transition">Go to Login</a>
            <a href="index.html" class="block w-full py-3 px-4 border border-gray-300 text-gray-700 font-medium rounded-xl hover:bg-gray-50 transition">Back to Home</a>
        </div>
    </div>
</body>
</html>

