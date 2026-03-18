<?php
require_once __DIR__ . '/includes/session_init.php';

$allowed_role = ($_SESSION['role'] ?? '') === 'Super Admin' || ($_SESSION['role'] ?? '') === 'IT Support';
if (!isset($_SESSION['is_logged_in']) || !$allowed_role) {
    header('Location: login.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['send_intern_pre_eval'])) {
    header('Location: it_dashboard.php');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: it_dashboard.php?email_error=1');
    exit;
}

require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

$stmt = $conn->prepare("SELECT id, full_name, email FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern' AND email IS NOT NULL AND TRIM(email) != ''");
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();

$subject = 'Action Required: Complete Your Internship Pre-Evaluation - Centre for Sports Science';
$base_html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">    <style>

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
</head><body style="font-family: sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; position:relative;" class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
 relative

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

<div style="margin-bottom: 24px;">
<p style="margin: 0 0 8px 0; font-size: 18px; font-weight: bold;">⚡ Centre for Sports Science</p>
</div>
<p>Dear [Intern Name],</p>
<p>This is a friendly reminder to complete your mandatory Pre-Evaluation Assessment for your upcoming internship at the Centre for Sports Science.</p>
<p>This evaluation helps us understand your baseline knowledge so we can tailor the internship experience to your needs.</p>
<p><strong>Action Required:</strong><br>Please log in to your Intern Dashboard to access and submit the assessment.</p>
<p style="margin: 16px 0;">🟨 <strong>Dashboard Link:</strong> <a href="https://ilitmysport.com/login.html">https://ilitmysport.com/login.html</a></p>
<p style="color: #666; font-size: 14px;">Note: If you have already completed and submitted your pre-evaluation, please ignore this message.</p>
<p>If you have any trouble logging in or accessing the evaluation, please reach out to your internship coordinator.</p>
<p>Best Regards,<br>The CSS Team</p>
<p style="margin-top: 32px; font-size: 12px; color: #888;">© 2026 Centre for Sports Science. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>
</body></html>';

$sent = 0;
$failed = 0;
while ($row = $res->fetch_assoc()) {
    $to = trim($row['email'] ?? '');
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) continue;
    $name = trim($row['full_name'] ?? 'Intern');
    $body = str_replace('[Intern Name]', htmlspecialchars($name), $base_html);
    if (send_ilitmysport_mail($to, $subject, $body, 'info', [])) {
        $sent++;
    } else {
        $failed++;
    }
}

$conn->close();

$params = [];
if ($sent > 0) $params['emails_sent'] = $sent;
if ($failed > 0) $params['emails_failed'] = $failed;
if ($sent === 0 && $failed === 0) $params['no_interns'] = 1;
$qs = $params ? '?' . http_build_query($params) : '';
header('Location: it_dashboard.php' . $qs);
exit;




