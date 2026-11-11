<?php
// 1. Load PHPMailer directly from your public_html folder
$phpmailer_dir = dirname(__DIR__) . '/PHPMailer';
if (file_exists($phpmailer_dir . '/Exception.php')) {
    require_once $phpmailer_dir . '/Exception.php';
    require_once $phpmailer_dir . '/PHPMailer.php';
    require_once $phpmailer_dir . '/SMTP.php';
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send email from ILitMySport addresses using the config file.
 */
function send_ilitmysport_mail($to_email, $subject, $body_html, $from_type = 'registrations', $options = []) {
    $to_email = trim($to_email);
    if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // 2. Load your custom Config File
    $config_path = dirname(__DIR__) . '/config/email_config.php';
    if (!file_exists($config_path)) {
        error_log("Email config file missing at: $config_path");
        return false;
    }
    $config = include $config_path;

    // 3. Determine which account to send from (registrations, info, or reports)
    $from_email = $config['from_addresses'][$from_type] ?? $config['from_addresses']['info'];
    $from_name  = $config['from_names'][$from_type] ?? $config['from_names']['info'];
    
    $smtp_user = $config['smtp_credentials'][$from_type]['user'] ?? $config['smtp_user'];
    $smtp_pass = $config['smtp_credentials'][$from_type]['pass'] ?? $config['smtp_pass'];

    if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        error_log("PHPMailer classes not found! Check if PHPMailer folder is in public_html.");
        return false;
    }

    $mail = new PHPMailer(true);
    try {
        // 4. SMTP Settings
        $use_smtp = isset($config['use_smtp']) ? (bool)$config['use_smtp'] : true;
        if ($use_smtp) {
            $mail->isSMTP();
            $mail->Host       = $config['smtp_host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $smtp_user;
            $mail->Password   = $smtp_pass;
            $mail->SMTPSecure = ($config['smtp_secure'] === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = (int)$config['smtp_port'];

            // Disable strict SSL verification to prevent issues with self-signed / domain mismatch certs
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];
        } else {
            $mail->isMail();
        }

        // 5. Recipients
        $mail->setFrom($from_email, $from_name);
        $mail->addAddress($to_email);

        if (!empty($options['reply_to'])) {
            $mail->addReplyTo($options['reply_to']);
        }

        // 6. Content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body    = $body_html;

        if (!empty($options['attachment_path']) && is_file($options['attachment_path'])) {
            $attach_name = isset($options['attachment_name']) && $options['attachment_name'] !== ''
                ? $options['attachment_name']
                : basename($options['attachment_path']);
            $mail->addAttachment($options['attachment_path'], $attach_name);
        }

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log("Mail error to $to_email via SMTP: " . $e->getMessage() . " (Info: {$mail->ErrorInfo})");
        // Fallback to local mail() if SMTP fails
        if (isset($config['use_smtp']) && $config['use_smtp']) {
            try {
                error_log("Attempting fallback to local PHP mail() for $to_email");
                $mail->isMail();
                $mail->send();
                return true;
            } catch (\Throwable $ex) {
                error_log("Mail error to $to_email via fallback PHP mail(): " . $ex->getMessage() . " (Info: {$mail->ErrorInfo})");
                return false;
            }
        }
        return false;
    }
}

/**
 * Build HTML body for the CSS Welcome Email
 */
function build_registration_success_body($full_name, $category, $phone, $date, $intern_username = null, $intern_password = null) {
    $name = htmlspecialchars($full_name);
    $cat = htmlspecialchars($category);
    $ph = htmlspecialchars($phone);
    $dt = htmlspecialchars($date);

    $html = '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: "Segoe UI", Arial, sans-serif; background-color: #f4f4f5; margin: 0; padding: 0; color: #374151; }
            .email-wrapper { max-width: 600px; margin: 30px auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
            .header { background-color: #1e40af; color: #ffffff; padding: 30px 20px; text-align: center; }
            .header h1 { margin: 0; font-size: 24px; letter-spacing: 1px; }
            .content { padding: 30px; }
            .greeting { font-size: 18px; font-weight: bold; color: #111827; margin-bottom: 15px; }
            .details-card { background-color: #f8fafc; border-left: 4px solid #3b82f6; padding: 20px; border-radius: 8px; margin: 25px 0; }
            .details-card p { margin: 8px 0; font-size: 15px; }
            .label { font-weight: bold; color: #4b5563; }
            .highlight { color: #1d4ed8; font-weight: bold; }
            .next-steps { background-color: #eff6ff; padding: 15px; border-radius: 8px; margin-top: 25px; font-size: 14px; }
            .footer { background-color: #1f2937; color: #9ca3af; text-align: center; padding: 20px; font-size: 12px; line-height: 1.5; }
        </style>
    </head>
    <body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

        <div class="email-wrapper">
            <div class="header">
                <h1>⚡ Sports Science Engine</h1>
            </div>
            <div class="content">
                <div class="greeting">Dear ' . $name . ',</div>
                <p>Welcome to the Sports Science Engine! We are thrilled to have you with us. Your registration has been successfully recorded in our system.</p>
                <div class="details-card">
                    <p><span class="label">Category:</span> <span class="highlight">' . $cat . '</span></p>
                    <p><span class="label">Phone Number:</span> ' . $ph . '</p>
                    <p><span class="label">Registered On:</span> ' . $dt . '</p>
                </div>';

    // Inject Intern Credentials dynamically if they exist
    if (strtolower($cat) === 'intern' && $intern_username && $intern_password) {
        $html .= '<div style="background-color: #fffbeb; border: 1px solid #fde68a; padding: 15px; border-radius: 8px; margin-top: 20px;">
                    <strong style="color: #b45309;">🎓 Your Intern Portal Credentials</strong><br>
                    <p style="margin: 8px 0 0 0;"><strong>Username:</strong> ' . htmlspecialchars($intern_username) . '</p>
                    <p style="margin: 4px 0 0 0;"><strong>Password:</strong> ' . htmlspecialchars($intern_password) . '</p>
                    <p style="font-size: 12px; color: #92400e; margin-top: 8px;">Please keep these safe to access your Intern Dashboard.</p>
                  </div>';
    }

    $html .= '  <div class="next-steps">
                    <strong>What\'s Next?</strong><br>
                    Please proceed to the Front Desk or wait for your designated specialist/counsellor to call you in for your initial assessment.
                </div>
                <p style="margin-top: 30px;">Train Harder. Think Stronger. Perform Smarter.</p>
                <p>Best Regards,<br><strong>The CSS Team</strong></p>
            </div>
            <div class="footer">
                <p>&copy; ' . date('Y') . ' Sports Science Engine. All rights reserved.</p>
                <p>This is an automated message, please do not reply directly to this email.</p>
            </div>
        </div>
    </body>
    </html>';

    return $html;
}

/**
 * Build HTML for Athlete Registration Welcome Email (with credentials).
 * Subject: Welcome to Sports Science Engine! Your Account is Ready ⚡
 * From: registrations@ilitmysport.com
 */
function build_athlete_welcome_email_body($full_name, $username, $password, $login_url = 'https://ilitmysport.com/login.html') {
    $name = htmlspecialchars($full_name);
    $user = htmlspecialchars($username);
    $pass = htmlspecialchars($password);
    $url = htmlspecialchars($login_url);
    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; background-color: #f4f4f5; margin: 0; padding: 0; color: #374151; }
        .email-wrapper { max-width: 600px; margin: 30px auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .header { background-color: #1e40af; color: #ffffff; padding: 30px 20px; text-align: center; }
        .header h1 { margin: 0; font-size: 24px; letter-spacing: 1px; }
        .content { padding: 30px; }
        .greeting { font-size: 18px; font-weight: bold; color: #111827; margin-bottom: 15px; }
        .details-card { background-color: #fef3c7; border-left: 4px solid #f59e0b; padding: 20px; border-radius: 8px; margin: 25px 0; }
        .details-card p { margin: 8px 0; font-size: 15px; }
        .label { font-weight: bold; color: #4b5563; }
        .action-box { background-color: #eff6ff; padding: 15px; border-radius: 8px; margin-top: 25px; font-size: 14px; border: 1px solid #3b82f6; }
        .footer { background-color: #1f2937; color: #9ca3af; text-align: center; padding: 20px; font-size: 12px; line-height: 1.5; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <div class="email-wrapper">
        <div class="header">
            <h1>⚡ Sports Science Engine</h1>
        </div>
        <div class="content">
            <div class="greeting">Dear ' . $name . ',</div>
            <p>Welcome to the Sports Science Engine (CSS)! Your athlete profile has been successfully created in our system.</p>
            <p>You can now access your personal Athlete Dashboard to book sessions, view your packages, and track your performance and rehabilitation progress.</p>
            <div class="details-card">
                <p><strong>Your Login Credentials:</strong></p>
                <p><span class="label">Username:</span> ' . $user . '</p>
                <p><span class="label">Password:</span> ' . $pass . '</p>
            </div>
            <p>For your security, we highly recommend changing this temporary password immediately after your first login.</p>
            <div class="action-box">
                <strong>🟨 Action Required:</strong><br>
                Dashboard Link: <a href="' . $url . '" style="color:#1d4ed8;">' . $url . '</a>
            </div>
            <p style="margin-top: 30px;">We look forward to helping you train smarter, recover stronger, and perform at your peak!</p>
            <p>Best Regards,<br><strong>The CSS Team</strong></p>
        </div>
        <div class="footer">
            <p>&copy; ' . date('Y') . ' Sports Science Engine. All rights reserved.</p>
            <p>This is an automated message, please do not reply directly to this email.</p>
        </div>
    </div>
</body>
</html>';
}

/**
 * Build HTML for Coach/Trainer notification: "Your Athlete [name] has registered at CSS"
 * From: registrations@ilitmysport.com
 */
function build_coach_athlete_notification_body($coach_name, $athlete_name, $sport, $reg_date) {
    $cname = htmlspecialchars($coach_name ?: 'Coach');
    $aname = htmlspecialchars($athlete_name);
    $sport = htmlspecialchars($sport);
    $date = htmlspecialchars($reg_date);
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#1f2937;line-height:1.6;">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
'
        . '<p style="font-size:1.1em;font-weight:bold;color:#1e40af;">&#9889; Sports Science Engine</p>'
        . '<p>Dear ' . $cname . ' (Coach),</p>'
        . '<p>We are pleased to inform you that your athlete, ' . $aname . ', has successfully registered at the Sports Science Engine (CSS) for sports science support and assessment.</p>'
        . '<p style="margin-top:1.25em;"><strong>&#9619; Athlete Details</strong><br>'
        . 'Athlete Name: ' . $aname . '<br>Sport: ' . $sport . '<br>Registered On: ' . $date . '</p>'
        . '<p>As their designated coach/trainer, we want to keep you informed. Depending on their chosen package, our specialists will be working on their performance, biomechanics, or rehabilitation.</p>'
        . '<p>We look forward to collaborating with you to maximize your athlete\'s potential.</p>'
        . '<p style="margin-top:1.25em;font-weight:600;">Train Harder. Think Stronger. Perform Smarter.</p>'
        . '<p>Best Regards,<br>The CSS Team</p>'
        . '<p style="margin-top:2em;font-size:0.85em;color:#6b7280;">&copy; ' . date('Y') . ' Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>'
        . '</body></html>';
}

/**
 * Build HTML for Intern's College Coordinator notification
 * From: registrations@ilitmysport.com
 */
function build_coordinator_intern_notification_body($coord_name, $intern_name, $college, $course_type, $reg_date) {
    $coord = htmlspecialchars($coord_name ?: 'Coordinator');
    $intern = htmlspecialchars($intern_name);
    $col = htmlspecialchars($college);
    $course = htmlspecialchars($course_type);
    $date = htmlspecialchars($reg_date);
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#1f2937;line-height:1.6;">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
'
        . '<p style="font-size:1.1em;font-weight:bold;color:#1e40af;">&#9889; Sports Science Engine</p>'
        . '<p>Dear ' . $coord . ',</p>'
        . '<p>This is an automated notification to inform you that your student, ' . $intern . ', has successfully registered for the practical Internship Program at the Sports Science Engine (CSS).</p>'
        . '<p style="margin-top:1.25em;"><strong>&#9619; Intern Details</strong><br>'
        . 'Intern Name: ' . $intern . '<br>College/University: ' . $col . '<br>Course Type: ' . $course . '<br>Registered On: ' . $date . '</p>'
        . '<p>We have successfully recorded their details and acknowledge their college affiliation. We look forward to hosting them and providing a high-quality, hands-on learning experience in sports science and rehabilitation.</p>'
        . '<p>Best Regards,<br>The CSS Team</p>'
        . '<p style="margin-top:2em;font-size:0.85em;color:#6b7280;">&copy; ' . date('Y') . ' Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>'
        . '</body></html>';
}

/**
 * Build HTML for Portal Credentials email (from info@ilitmysport.com).
 * Sent once per person when front desk completes payment.
 * $role_label: "Athlete", "Intern", "Visitor", etc. (Assigned Role in body)
 * $dashboard_intro: optional short sentence about what they can do (default for Athlete)
 */
function build_portal_credentials_body($full_name, $role_label, $login_url = 'https://ilitmysport.com/login.html', $dashboard_intro = null, $password_plain = 'qwerty123') {
    $name = htmlspecialchars($full_name);
    $role = htmlspecialchars($role_label);
    $url = htmlspecialchars($login_url);
    if ($dashboard_intro === null || $dashboard_intro === '') {
        if (stripos($role_label, 'Athlete') !== false) {
            $dashboard_intro = 'Through your dashboard, you will be able to access your sports science assessment reports, track your biomechanical and physical progress, and review the training or rehab plans assigned by your specialists.';
        } elseif (stripos($role_label, 'Intern') !== false) {
            $dashboard_intro = 'Through your dashboard, you will be able to access internship schedules, submit attendance, upload documents, and view evaluations from the Sports Science Engine.';
        } else {
            $dashboard_intro = 'Through your dashboard, you will be able to access your visit details and any reports or communications from the Sports Science Engine.';
        }
    }
    $intro = htmlspecialchars($dashboard_intro);
    $pwd_disp = htmlspecialchars((string) $password_plain);

    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#1f2937;line-height:1.6;background:#f9fafb;">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
'
        . '<div style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.06);">'
        . '<div style="background:#1e40af;color:#fff;padding:24px;text-align:center;"><span style="font-size:1.2em;">&#9889;</span> <strong style="font-size:1.1em;">Sports Science Engine</strong></div>'
        . '<div style="padding:24px;">'
        . '<p>Dear ' . $name . ',</p>'
        . '<p>Welcome to your personal CSS ' . $role . ' Portal! Your account has been successfully generated.</p>'
        . '<p>' . $intro . '</p>'
        . '<p>Please find your secure login credentials below:</p>'
        . '<div style="background:#fef3c7;border:1px solid #f59e0b;border-radius:8px;padding:16px;margin:16px 0;">'
        . '<p style="margin:0 0 8px 0;font-weight:bold;">&#128310; Portal Access Details</p>'
        . '<p style="margin:4px 0;">Dashboard Link: <a href="' . $url . '" style="color:#1d4ed8;">' . $url . '</a></p>'
        . '<p style="margin:4px 0;">Username: <strong>{{USERNAME}}</strong></p>'
        . '<p style="margin:4px 0;">Password: <strong>' . $pwd_disp . '</strong></p>'
        . '<p style="margin:4px 0;">Assigned Role: <strong>' . $role . '</strong></p>'
        . '</div>'
        . '<p style="margin-top:16px;"><strong>&#9888;&#65039; Security Notice:</strong> For your security, please do not share these credentials with anyone. We highly recommend changing your password immediately after your first login by navigating to the &quot;My Profile&quot; section.</p>'
        . '<p><strong>Need Help?</strong><br>If you have any trouble logging in or finding your reports, please reply to this email or speak with the Front Desk during your next visit.</p>'
        . '<p style="margin-top:24px;">Train Harder. Think Stronger. Perform Smarter.</p>'
        . '<p>Best Regards,<br><strong>CSS IT Support</strong></p>'
        . '</div>'
        . '<div style="background:#1f2937;color:#9ca3af;text-align:center;padding:16px;font-size:12px;">'
        . '<p style="margin:0;">&copy; ' . date('Y') . ' Sports Science Engine. All rights reserved.</p>'
        . '<p style="margin:8px 0 0 0;">This is an automated message, please do not reply directly to this email.</p>'
        . '</div></div></body></html>';
}

/**
 * Send portal credentials email (from info@). Replace {{USERNAME}} in body with $username (e.g. registrant email).
 */
function send_portal_credentials_mail($to_email, $subject, $body_html_with_placeholder, $username) {
    $body = str_replace('{{USERNAME}}', htmlspecialchars($username), $body_html_with_placeholder);
    return send_ilitmysport_mail($to_email, $subject, $body, 'info', []);
}

/**
 * Convenience function for sending reports
 */
function send_report_to_user($to_email, $subject, $body_html, $attachment_path = '') {
    $opts = [];
    if ($attachment_path !== '' && is_file($attachment_path)) {
        $opts['attachment_path'] = $attachment_path;
    }
    return send_ilitmysport_mail($to_email, $subject, $body_html, 'reports', $opts);
}

/**
 * Build HTML for Internship Completion Certificate email
 * Congratulates the intern on completing the 4-week practical internship at CSS.
 */
function build_internship_certificate_email_body($full_name, $college) {
    $name = htmlspecialchars($full_name);
    $col = htmlspecialchars($college ?: 'your institution');
    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); margin: 0; padding: 0; color: #e2e8f0; min-height: 100vh; }
        .wrapper { max-width: 600px; margin: 0 auto; padding: 40px 20px; }
        .card { background: rgba(30, 41, 59, 0.95); border-radius: 16px; overflow: hidden; border: 1px solid rgba(71, 85, 105, 0.5); box-shadow: 0 25px 50px -12px rgba(0,0,0,0.4); }
        .header { background: linear-gradient(135deg, #d97706 0%, #b45309 100%); color: #fff; padding: 32px 24px; text-align: center; }
        .header h1 { margin: 0; font-size: 22px; letter-spacing: 0.5px; }
        .header .sub { margin-top: 8px; font-size: 13px; opacity: 0.95; }
        .content { padding: 32px 24px; line-height: 1.7; }
        .greeting { font-size: 18px; font-weight: 700; color: #fcd34d; margin-bottom: 16px; }
        .highlight { background: rgba(251, 191, 36, 0.15); border-left: 4px solid #f59e0b; padding: 16px 20px; border-radius: 8px; margin: 24px 0; }
        .cert-note { font-size: 14px; color: #94a3b8; margin-top: 24px; padding: 16px; background: rgba(15, 23, 42, 0.6); border-radius: 8px; }
        .footer { text-align: center; padding: 24px; font-size: 12px; color: #64748b; border-top: 1px solid rgba(71, 85, 105, 0.5); }
        .signature { margin-top: 28px; font-weight: 600; color: #fcd34d; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <div class="wrapper">
        <div class="card">
            <div class="header">
                <h1>⚡ Sports Science Engine</h1>
                <p class="sub">Internship Completion Certificate</p>
            </div>
            <div class="content">
                <div class="greeting">Dear ' . $name . ',</div>
                <p>Congratulations! We are pleased to inform you that you have successfully completed the <strong>4-week practical internship</strong> at the Sports Science Engine (CSS).</p>
                <div class="highlight">
                    <p style="margin:0;">You have demonstrated commitment and participation throughout the programme. This certificate acknowledges your completion of the internship from <strong>' . $col . '</strong> and your engagement with our sports science and rehabilitation practices.</p>
                </div>
                <p>We hope this experience has been valuable for your professional growth. Your digital certificate is attached to this email (or you may receive a separate email with the certificate link from the Front Desk).</p>
                <p>We wish you the very best in your sports science career and look forward to seeing you excel in the field.</p>
                <div class="cert-note">If you do not see an attachment, please contact the Front Desk to collect your certificate or receive a download link.</div>
                <p class="signature">Train Harder. Think Stronger. Perform Smarter.</p>
                <p><strong>The CSS Team</strong></p>
            </div>
            <div class="footer">
                <p>&copy; ' . date('Y') . ' Sports Science Engine. All rights reserved.</p>
                <p>This is an automated message. For certificate or queries, please contact the Front Desk.</p>
            </div>
        </div>
    </div>
</body>
</html>';
}

/**
 * Build subject + HTML for "Joining Information Form received" — sent from registrations@ilitmysport.com
 * $row: joining_date, full_name, email, position_job_title, department (from joining_form_submissions or equivalent).
 *
 * @return array{subject: string, body_html: string}
 */
function build_joining_form_confirmation_email($row) {
    $employee_name = trim($row['full_name'] ?? '') !== '' ? $row['full_name'] : 'Team Member';
    $position = trim($row['position_job_title'] ?? '') !== '' ? $row['position_job_title'] : '—';
    $department = trim($row['department'] ?? '') !== '' ? $row['department'] : '—';
    $joining_date = $row['joining_date'] ?? '';
    if ($joining_date !== '' && $joining_date !== null && $joining_date !== '0000-00-00') {
        $ts = strtotime((string)$joining_date);
        $joining_date_display = $ts ? date('F j, Y', $ts) : $joining_date;
    } else {
        $joining_date_display = '—';
    }

    $subject = 'Welcome to CSS! Joining Form Received 🎉';

    $body_html = '<p>Dear ' . htmlspecialchars($employee_name) . ',</p>'
        . '<p>Welcome to the Team! We have successfully received your Joining Information Form. Thank you for completing your onboarding paperwork promptly.</p>'
        . '<p><strong>YOUR ROLE SUMMARY:</strong></p>'
        . '<ul>'
        . '<li><strong>Position:</strong> ' . htmlspecialchars($position) . '</li>'
        . '<li><strong>Department:</strong> ' . htmlspecialchars($department) . '</li>'
        . '<li><strong>Joining Date:</strong> ' . htmlspecialchars($joining_date_display) . '</li>'
        . '</ul>'
        . '<p><strong>WHAT HAPPENS NEXT?</strong> Our IT Team is currently reviewing your submitted details.<br>'
        . 'If everything is in order, you will receive further instructions regarding your username and password to access your respective dashboards.</p>'
        . '<p>We are thrilled to have you join the CSS family and look forward to working with you!</p>'
        . '<p>Best Regards,<br><strong>IT Department</strong><br>Sports Science Engine</p>'
        . '<hr style="border:none;border-top:1px solid #ccc;margin:1.5em 0">'
        . '<p style="font-size:11px;color:#666">© ' . date('Y') . ' Sports Science Engine. All rights reserved.<br>Gate No 8, Sree Kanteerava Stadium, Bengaluru.<br>This is an automated confirmation. Please do not reply directly to this email.</p>';

    return ['subject' => $subject, 'body_html' => $body_html];
}

/**
 * Send joining-form receipt email (registrations@ only). Returns false if no valid email.
 */
function send_joining_form_submission_confirmation_email($row) {
    $to_email = trim($row['email'] ?? '');
    if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $parts = build_joining_form_confirmation_email($row);
    return send_ilitmysport_mail($to_email, $parts['subject'], $parts['body_html'], 'registrations', []);
}
?>
