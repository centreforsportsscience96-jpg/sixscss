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
        $mail->isSMTP();
        $mail->Host       = $config['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = $smtp_pass;
        $mail->SMTPSecure = ($config['smtp_secure'] === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)$config['smtp_port'];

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
            $mail->addAttachment($options['attachment_path']);
        }

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mail error to $to_email: {$mail->ErrorInfo}");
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
    <body>
        <div class="email-wrapper">
            <div class="header">
                <h1>⚡ Centre for Sports Science</h1>
            </div>
            <div class="content">
                <div class="greeting">Dear ' . $name . ',</div>
                <p>Welcome to the Centre for Sports Science! We are thrilled to have you with us. Your registration has been successfully recorded in our system.</p>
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
                <p>&copy; ' . date('Y') . ' Centre for Sports Science. All rights reserved.</p>
                <p>This is an automated message, please do not reply directly to this email.</p>
            </div>
        </div>
    </body>
    </html>';

    return $html;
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
?>