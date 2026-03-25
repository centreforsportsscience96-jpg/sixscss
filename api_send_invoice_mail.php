<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';
require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

function esc_pdf_text($s) {
    $s = str_replace("\\", "\\\\", $s);
    $s = str_replace("(", "\\(", $s);
    $s = str_replace(")", "\\)", $s);
    return $s;
}

function make_simple_invoice_pdf($title, $lines) {
    $y = 800;
    $content = "BT\n/F1 14 Tf\n50 {$y} Td (" . esc_pdf_text($title) . ") Tj\n";
    $y -= 24;
    $content .= "/F1 10 Tf\n";
    foreach ($lines as $ln) {
        $content .= "50 {$y} Td (" . esc_pdf_text($ln) . ") Tj\n";
        $y -= 14;
        if ($y < 60) break;
    }
    $content .= "ET\n";
    $len = strlen($content);
    $pdf = "%PDF-1.4\n";
    $ofs = [];
    $ofs[] = strlen($pdf); $pdf .= "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n";
    $ofs[] = strlen($pdf); $pdf .= "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n";
    $ofs[] = strlen($pdf); $pdf .= "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >> endobj\n";
    $ofs[] = strlen($pdf); $pdf .= "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n";
    $ofs[] = strlen($pdf); $pdf .= "5 0 obj << /Length {$len} >> stream\n{$content}endstream endobj\n";
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($ofs as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
    $pdf .= "trailer << /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    return $pdf;
}

try {
    $registration_id = (int)($_POST['registration_id'] ?? 0);
    if ($registration_id <= 0) throw new Exception('Invalid registration id.');

    $conn = billing_db_connect();
    ensure_billing_schema($conn);

    $has_email_col = false;
    $col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'email'");
    if ($col && $col->num_rows > 0) $has_email_col = true;

    $st = $conn->prepare("SELECT c.invoice_id, c.is_mail_sent, r.full_name, r.amount_paid, r.payment_mode" . ($has_email_col ? ", r.email" : ", '' AS email") . "
                          FROM completed_bill_invoice_status c
                          INNER JOIN registrations r ON r.id = c.registration_id
                          WHERE c.registration_id = ? LIMIT 1");
    if (!$st) throw new Exception('No generated invoice found for this person.');
    $st->bind_param("i", $registration_id);
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $st->close();
    if (!$row) throw new Exception('No generated invoice found for this person.');
    if ((int)($row['is_mail_sent'] ?? 0) === 1) throw new Exception('Mail already sent.');
    $to = trim((string)($row['email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) throw new Exception('Receiver email is missing/invalid in registration.');

    $invoice_id = (string)$row['invoice_id'];
    $amount = (float)str_replace(',', '', (string)($row['amount_paid'] ?? '0'));
    $mode = trim((string)($row['payment_mode'] ?? 'Online payment'));
    $name = (string)($row['full_name'] ?? 'Valued Customer');

    $pdf_lines = [
        "Invoice No: " . $invoice_id,
        "Date: " . date('Y-m-d'),
        "Name: " . $name,
        "Payment Mode: " . $mode,
        "Amount Paid: Rs. " . number_format($amount, 2),
        "Thank you for choosing ILitMySport.",
    ];
    $pdf = make_simple_invoice_pdf("ILitMySport Tax Invoice", $pdf_lines);
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invoice-' . preg_replace('/[^A-Za-z0-9\-]/', '', $invoice_id) . '.pdf';
    file_put_contents($tmp, $pdf);

    $subject = 'Your Invoice from ILitMySport - ' . $invoice_id;
    $body = '<p>Dear ' . htmlspecialchars($name) . ',</p>'
          . '<p>Thank you for your payment. Please find your invoice attached to this email.</p>'
          . '<p><strong>Invoice No:</strong> ' . htmlspecialchars($invoice_id) . '<br>'
          . '<strong>Amount:</strong> Rs. ' . number_format($amount, 2) . '<br>'
          . '<strong>Payment Mode:</strong> ' . htmlspecialchars($mode) . '</p>'
          . '<p>If you have any questions, please reply to this email or contact our front desk.</p>'
          . '<p>Regards,<br>ILitMySport Team</p>';

    $sent = send_ilitmysport_mail($to, $subject, $body, 'info', ['attachment_path' => $tmp]);
    if (is_file($tmp)) @unlink($tmp);
    if (!$sent) throw new Exception('Could not send email. Please retry.');

    $now = date('Y-m-d H:i:s');
    $us = $conn->prepare("UPDATE completed_bill_invoice_status SET is_mail_sent = 1, mailed_at = ? WHERE registration_id = ?");
    if ($us) {
        $us->bind_param("si", $now, $registration_id);
        $us->execute();
        $us->close();
    }
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Invoice mail sent successfully.']);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) $conn->close();
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}

