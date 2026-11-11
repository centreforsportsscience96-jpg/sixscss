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

function esc_pdf_text(string $s): string {
    $s = str_replace("\\", "\\\\", $s);
    $s = str_replace("(", "\\(", $s);
    $s = str_replace(")", "\\)", $s);
    return $s;
}

function number_to_words_rupees(float $number): string {
    $number = round((float)$number, 2);
    $n = (int)floor($number);
    if ($n === 0) return 'ZERO RUPEES ONLY';
    $ones = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN',
        'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
    $tens = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];
    $to_words_2 = function($x) use ($ones, $tens) {
        if ($x < 20) return $ones[$x];
        return trim($tens[(int)($x / 10)] . ' ' . $ones[$x % 10]);
    };
    $to_words_3 = function($x) use ($ones, $to_words_2) {
        if ($x < 100) return $to_words_2($x);
        return trim($ones[(int)($x / 100)] . ' HUNDRED ' . (($x % 100) ? $to_words_2($x % 100) : ''));
    };
    $parts = [];
    if ($n >= 100000) {
        $parts[] = $to_words_3((int)($n / 100000)) . ' LAKH';
        $n %= 100000;
    }
    if ($n >= 1000) {
        $parts[] = $to_words_2((int)($n / 1000)) . ' THOUSAND';
        $n %= 1000;
    }
    if ($n > 0) $parts[] = $to_words_3($n);
    return trim(implode(' ', $parts)) . ' RUPEES ONLY';
}

function make_grid_pdf(string $title, array $info, array $items, array $company): string {
    $pdf_ops = [];
    $esc = 'esc_pdf_text';
    $is_intern = stripos($title, 'INTERNSHIP') !== false;
    $hsn = $is_intern ? '9992' : '9993';
    
    // Header Box & Title
    $pdf_ops[] = "0.8 w 10 780 575 40 re S"; 
    $pdf_ops[] = "BT /F1 14 Tf 180 806 Td (" . $esc($title) . ") Tj ET";
    
    // Company & Invoice Info Area
    $pdf_ops[] = "10 680 575 100 re S";
    $pdf_ops[] = "350 680 m 350 780 l S"; // Vertical divider
    
    // Company Info (Left) - Logo space if exists
    $logo_obj = null;
    $logo_data = '';
    $lw = 0; $lh = 0;
    if (!empty($company['logo_path']) && file_exists(__DIR__ . '/' . $company['logo_path'])) {
        $lpath = __DIR__ . '/' . $company['logo_path'];
        $sz = @getimagesize($lpath);
        if ($sz && $sz[2] === 2) { // Only handle JPEGs
            $lw = $sz[0]; $lh = $sz[1];
            $logo_data = file_get_contents($lpath);
            $img_w = 60; 
            $img_h = ($lh / $lw) * $img_w;
            // Draw logo: 15, 710 to 15+img_w, 710+img_h
            $pdf_ops[] = "q $img_w 0 0 $img_h 20 710 cm /Logo Do Q";
            $text_x = 90;
        } else {
            $text_x = 20;
        }
    } else {
        $text_x = 20;
    }
    
    // Clean company address if email is embedded (fixes user entry mistake)
    if (!empty($company['address']) && preg_match('/Email\s*:\s*([^\s]+@[^\s]+)/i', $company['address'], $m)) {
        if (empty($company['email'])) {
            $company['email'] = trim($m[1]);
        }
        $company['address'] = trim(preg_replace('/Email\s*:\s*[^\s]+@[^\s]+/i', '', $company['address']));
    }
    
    $pdf_ops[] = "BT /F1 10 Tf $text_x 765 Td (" . $esc($company['name']) . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf $text_x 753 Td (" . $esc($company['subtitle'] ?? '') . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf $text_x 741 Td (" . $esc($company['address'] ?? '') . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf $text_x 729 Td (Email: " . $esc($company['email'] ?? '') . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf $text_x 717 Td (Phone: " . $esc($company['phone'] ?? '') . ") Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf $text_x 705 Td (GSTIN: " . $esc($company['gstin'] ?? '') . ") Tj ET";
    
    // Invoice Info (Right)
    $pdf_ops[] = "BT /F1 10 Tf 360 762 Td (Invoice No.) Tj ET"; $pdf_ops[] = "BT /F1 10 Tf 430 762 Td (" . $esc($info['invoice_no']) . ") Tj ET";
    $pdf_ops[] = "350 750 m 585 750 l S";
    $pdf_ops[] = "BT /F1 10 Tf 360 735 Td (Dated) Tj ET"; $pdf_ops[] = "BT /F1 10 Tf 430 735 Td (" . $esc($info['date']) . ") Tj ET";
    $pdf_ops[] = "350 720 m 585 720 l S";
    $pdf_ops[] = "BT /F1 10 Tf 360 700 Td (Mode) Tj ET"; $pdf_ops[] = "BT /F2 10 Tf 430 700 Td (" . $esc($info['mode']) . ") Tj ET";
    
    // Billed To Section
    $pdf_ops[] = "10 630 575 50 re S";
    $pdf_ops[] = "BT /F2 8 Tf 15 670 Td (Billed to:) Tj ET";
    $pdf_ops[] = "BT /F1 12 Tf 15 655 Td (" . $esc($info['billed_name']) . ") Tj ET";
    $pdf_ops[] = "BT /F2 9 Tf 15 640 Td (" . $esc($info['billed_address']) . ") Tj ET";
    
    // Main Table Box
    $pdf_ops[] = "10 350 575 280 re S"; 
    $pdf_ops[] = "10 605 m 585 605 l S"; // Thickened below header
    $pdf_ops[] = "BT /F1 9 Tf 15 615 Td (SI) Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 50 615 Td (Description of Services) Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 350 615 Td (HSN/SAC) Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 415 615 Td (Qty) Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 455 615 Td (Rate) Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 495 615 Td (per) Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 540 615 Td (Amount) Tj ET";
    
    // Table Verticals
    $pdf_ops[] = "40 370 m 40 630 l S";
    $pdf_ops[] = "340 370 m 340 630 l S";
    $pdf_ops[] = "410 370 m 410 630 l S";
    $pdf_ops[] = "450 370 m 450 630 l S";
    $pdf_ops[] = "490 370 m 490 630 l S";
    $pdf_ops[] = "530 370 m 530 630 l S";
    
    $curr_y = 590; $idx = 1;
    foreach ($items as $item) {
        $pdf_ops[] = "BT /F2 9 Tf 15 " . $curr_y . " Td (" . $idx++ . ") Tj ET";
        $pdf_ops[] = "BT /F1 9 Tf 50 " . $curr_y . " Td (" . $esc($item['description']) . ") Tj ET";
        $pdf_ops[] = "BT /F2 9 Tf 350 " . $curr_y . " Td ($hsn) Tj ET";
        $pdf_ops[] = "BT /F2 9 Tf 420 " . $curr_y . " Td (1) Tj ET";
        $pdf_ops[] = "BT /F2 9 Tf 455 " . $curr_y . " Td (" . number_format($item['amount'], 2) . ") Tj ET";
        $pdf_ops[] = "BT /F2 9 Tf 495 " . $curr_y . " Td (Nos) Tj ET";
        $pdf_ops[] = "BT /F1 9 Tf 540 " . $curr_y . " Td (" . number_format($item['amount'], 2) . ") Tj ET";
        $curr_y -= 15;
    }
    
    // Totals line inside table
    $pdf_ops[] = "10 370 m 585 370 l S";
    $pdf_ops[] = "BT /F1 10 Tf 495 356 Td (Total) Tj ET";
    $pdf_ops[] = "BT /F1 11 Tf 540 356 Td (" . number_format($info['total'], 2) . ") Tj ET";
    
    // Calculate total gross
    $total_gross = $info['total'] + $info['cgst'] + $info['sgst'];
    
    // Amount Word Box
    $pdf_ops[] = "10 325 575 25 re S";
    $pdf_ops[] = "BT /F2 8 Tf 15 340 Td (Amount Chargeable (in words):) Tj ET";
    $pdf_ops[] = "BT /F1 10 Tf 15 330 Td (" . $esc(number_to_words_rupees($total_gross)) . ") Tj ET";
    
    // HSN Breakdown
    $pdf_ops[] = "10 255 575 70 re S";
    $pdf_ops[] = "10 305 m 585 305 l S"; 
    $pdf_ops[] = "BT /F1 8 Tf 15 312 Td (HSN/SAC) Tj ET";
    $pdf_ops[] = "BT /F1 8 Tf 120 312 Td (Taxable Value) Tj ET";
    $pdf_ops[] = "BT /F1 8 Tf 260 312 Td (GST Rate) Tj ET";
    $pdf_ops[] = "BT /F1 8 Tf 400 312 Td (Total Tax) Tj ET";
    $tgst = number_format($info['gst_rate'], 0) . '%';
    $pdf_ops[] = "BT /F2 9 Tf 15 285 Td ($hsn) Tj ET";
    $pdf_ops[] = "BT /F2 9 Tf 120 285 Td (" . number_format($info['total'], 2) . ") Tj ET";
    $pdf_ops[] = "BT /F2 9 Tf 260 285 Td ($tgst) Tj ET";
    $pdf_ops[] = "BT /F2 9 Tf 400 285 Td (" . number_format($info['cgst'] + $info['sgst'], 2) . ") Tj ET";

    // Grand Total Box
    $pdf_ops[] = "10 230 575 25 re S";
    $pdf_ops[] = "BT /F1 10 Tf 450 238 Td (Grand Total) Tj ET";
    $pdf_ops[] = "BT /F1 11 Tf 540 238 Td (" . number_format($total_gross, 2) . ") Tj ET";
    
    // Declaration & Bank
    $pdf_ops[] = "10 155 575 75 re S";
    $pdf_ops[] = "310 155 m 310 230 l S";
    $pdf_ops[] = "BT /F1 8 Tf 15 215 Td (Declaration:) Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 15 205 Td (We declare that this invoice shows the actual price) Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 15 195 Td (of the services described and that all particulars) Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 15 185 Td (are true and correct.) Tj ET";
    
    $pdf_ops[] = "BT /F1 8 Tf 320 215 Td (Company's Bank Details:) Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 320 205 Td (Bank Holder: " . $esc($company['bank_holder']) . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 320 195 Td (Bank: " . $esc($company['bank_name']) . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 320 185 Td (A/c No: " . $esc($company['bank_acc']) . ") Tj ET";
    $pdf_ops[] = "BT /F2 8 Tf 320 175 Td (IFSC: " . $esc($company['bank_ifsc']) . ") Tj ET";
    
    // Signatory
    $pdf_ops[] = "10 80 575 75 re S";
    $pdf_ops[] = "BT /F1 9 Tf 320 140 Td (for " . $esc($company['name']) . ") Tj ET";
    $pdf_ops[] = "BT /F1 9 Tf 435 95 Td (Authorised Signatory) Tj ET";
    
    $stream = implode("\n", $pdf_ops);
    $len = strlen($stream);
    
    $pdf = "%PDF-1.4\n"; $offsets = [];
    $offsets[] = strlen($pdf); $pdf .= "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n";
    $offsets[] = strlen($pdf); $pdf .= "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n";
    $res = "<< /Font << /F1 4 0 R /F2 5 0 R >>";
    if ($logo_data) $res .= " /XObject << /Logo 6 0 R >>";
    $res .= " >>";
    $offsets[] = strlen($pdf); $pdf .= "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources $res /Contents " . ($logo_data ? "7" : "6") . " 0 R >> endobj\n";
    $offsets[] = strlen($pdf); $pdf .= "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj\n";
    $offsets[] = strlen($pdf); $pdf .= "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n";
    if ($logo_data) {
        $l_len = strlen($logo_data);
        $offsets[] = strlen($pdf); $pdf .= "6 0 obj << /Type /XObject /Subtype /Image /Width $lw /Height $lh /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length $l_len >> stream\n" . $logo_data . "\nendstream\nendobj\n";
        $offsets[] = strlen($pdf); $pdf .= "7 0 obj << /Length {$len} >> stream\n" . $stream . "\nendstream\nendobj\n";
    } else {
        $offsets[] = strlen($pdf); $pdf .= "6 0 obj << /Length {$len} >> stream\n" . $stream . "\nendstream\nendobj\n";
    }
    
    $xref_pos = strlen($pdf);
    $count = count($offsets) + 1;
    $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
    foreach ($offsets as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
    $pdf .= "trailer << /Size $count /Root 1 0 R >>\nstartxref\n{$xref_pos}\n%%EOF";
    return $pdf;
}

try {
    $registration_id = (int)($_POST['registration_id'] ?? 0);
    $invoice_id_param = trim((string)($_POST['invoice_id'] ?? ''));
    if ($registration_id <= 0 && $invoice_id_param === '') {
        throw new Exception('Invalid registration or invoice id.');
    }

    $conn = billing_db_connect();
    ensure_billing_schema($conn);

    $has_email_col = false;
    $col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'email'");
    if ($col && $col->num_rows > 0) $has_email_col = true;

    if ($invoice_id_param !== '') {
        $st = $conn->prepare("SELECT p.invoice_id, p.is_mail_sent, r.full_name, r.category, p.amount_paid, p.payment_mode,
                                     r.address, r.city, r.state, r.postal_code" . ($has_email_col ? ", r.email" : ", '' AS email") . ", r.id AS registration_id
                              FROM payment_history p
                              INNER JOIN registrations r ON r.id = p.registration_id
                              WHERE p.invoice_id = ? LIMIT 1");
        $st->bind_param("s", $invoice_id_param);
    } else {
        $st = $conn->prepare("SELECT p.invoice_id, p.is_mail_sent, r.full_name, r.category, p.amount_paid, p.payment_mode,
                                     r.address, r.city, r.state, r.postal_code" . ($has_email_col ? ", r.email" : ", '' AS email") . ", r.id AS registration_id
                              FROM payment_history p
                              INNER JOIN registrations r ON r.id = p.registration_id
                              WHERE r.id = ? ORDER BY p.payment_date DESC LIMIT 1");
        $st->bind_param("i", $registration_id);
    }

    if (!$st) throw new Exception('No generated invoice found.');
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $st->close();
    if (!$row) throw new Exception('No generated invoice found.');
    if ($registration_id <= 0) {
        $registration_id = (int)$row['registration_id'];
    }
    $force = !empty($_POST['force']);
    if (!$force && (int)($row['is_mail_sent'] ?? 0) === 1) throw new Exception('Mail already sent.');
    $to = trim((string)($row['email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) throw new Exception('Receiver email is missing/invalid in registration.');

    $display_invoice_id = (string)$row['invoice_id'];
    
    // Fetch line items for the PDF
    $line_items = [];
    $lst = $conn->prepare("SELECT il.description, il.amount, il.invoice_pk FROM invoice_lines il 
                           INNER JOIN invoices i ON i.id = il.invoice_pk 
                           WHERE i.invoice_id = ?");
    if ($lst) {
        $lst->bind_param("s", $display_invoice_id);
        $lst->execute();
        $lres = $lst->get_result();
        while ($lrow = $lres->fetch_assoc()) {
            $cur_d = (string)($lrow['description'] ?? '');
            $inv_ctx = [
                'invoice_id' => $display_invoice_id,
                'athlete_id' => (int)($row['registration_id'] ?? 0),
                'category' => (string)($row['category'] ?? '')
            ];
            $real_d = resolve_real_invoice_description($conn, $inv_ctx, $cur_d, (float)($lrow['amount'] ?? 0));
            if ($real_d !== $cur_d) {
                $lrow['description'] = $real_d;
                $pk = (int)($lrow['invoice_pk'] ?? 0);
                if ($pk > 0) {
                    $st_upd = $conn->prepare("UPDATE invoice_lines SET description = ? WHERE invoice_pk = ? AND description = ?");
                    if ($st_upd) {
                        $st_upd->bind_param("sis", $real_d, $pk, $cur_d);
                        $st_upd->execute();
                        $st_upd->close();
                    }
                }
            }
            $line_items[] = ['description' => $lrow['description'], 'amount' => $lrow['amount']];
        }
        $lst->close();
    }

    $invoice_id = $display_invoice_id;
    $amount = (float)str_replace(',', '', (string)($row['amount_paid'] ?? '0'));
    $mode = trim((string)($row['payment_mode'] ?? 'Online payment'));
    $name = (string)($row['full_name'] ?? 'Valued Customer');
    
    $addr = implode(', ', array_filter([$row['address'] ?? '', $row['city'] ?? '', $row['state'] ?? '']));
    if (!empty($row['postal_code'])) $addr .= ' - ' . $row['postal_code'];

    // Fetch active invoice template config
    $tpl_q = $conn->query("SELECT template_name, template_config FROM invoice_templates ORDER BY is_active DESC, updated_at DESC, id DESC LIMIT 2");
    $comp = [
        'name' => 'CENTRE FOR SPORTS SCIENCE',
        'subtitle' => 'Sports Business Solutions Pvt. Ltd.',
        'address' => 'Sri Kanteerava Outdoor Stadium, Bangalore',
        'gstin' => '29AAAAA0000A1Z5',
        'bank_holder' => 'Six Sports & Business Solutions INC',
        'bank_name' => 'Canara Bank',
        'bank_acc' => '0284201007444',
        'bank_ifsc' => 'CNRB0000444'
    ];
    $is_intern = stripos((string)($row['category'] ?? ''), 'intern') !== false;
    while ($tpl_q && ($tr = $tpl_q->fetch_assoc())) {
        $tn = strtolower($tr['template_name']);
        if (($is_intern && strpos($tn, 'intern') !== false) || (!$is_intern && strpos($tn, 'intern') === false)) {
            $cfg = json_decode($tr['template_config'], true);
            if ($cfg) {
                if (!empty($cfg['company_name'])) $comp['name'] = $cfg['company_name'];
                if (!empty($cfg['company_subtitle'])) $comp['subtitle'] = $cfg['company_subtitle'];
                if (!empty($cfg['company_address'])) $comp['address'] = $cfg['company_address'];
                if (!empty($cfg['company_email'])) $comp['email'] = $cfg['company_email'];
                if (!empty($cfg['company_phone'])) $comp['phone'] = $cfg['company_phone'];
                if (!empty($cfg['company_gstin'])) $comp['gstin'] = $cfg['company_gstin'];
                if (!empty($cfg['logo_path'])) $comp['logo_path'] = $cfg['logo_path'];
                if (!empty($cfg['bank_accounts'][0])) {
                    $ba = $cfg['bank_accounts'][0];
                    if (!empty($ba['holder'])) $comp['bank_holder'] = $ba['holder'];
                    if (!empty($ba['bank'])) $comp['bank_name'] = $ba['bank'];
                    if (!empty($ba['account_no'])) $comp['bank_acc'] = $ba['account_no'];
                    if (!empty($ba['branch_ifsc'])) $comp['bank_ifsc'] = $ba['branch_ifsc'];
                }
            }
            break;
        }
    }

    // Fetch the invoice record to get tax breakdown
    $inv_rec = null;
    $st_inv = $conn->prepare("SELECT cgst_amount, sgst_amount, gst_rate FROM invoices WHERE invoice_id = ? LIMIT 1");
    if ($st_inv) {
        $st_inv->bind_param("s", $invoice_id);
        $st_inv->execute();
        $inv_rec = $st_inv->get_result()->fetch_assoc();
        $st_inv->close();
    }
    
    $cgst_val = (float)($inv_rec['cgst_amount'] ?? 0);
    $sgst_val = (float)($inv_rec['sgst_amount'] ?? 0);
    $gst_rate_val = (float)($inv_rec['gst_rate'] ?? ($is_intern ? 18 : 10));

    $pdf_info = [
        'invoice_no' => $invoice_id,
        'date' => date('Y-m-d'),
        'mode' => $mode,
        'billed_name' => $name,
        'billed_address' => $addr,
        'total' => $amount,
        'cgst' => $cgst_val,
        'sgst' => $sgst_val,
        'gst_rate' => $gst_rate_val
    ];
    $cat_label = $is_intern ? ' (INTERNSHIP PROGRAM)' : '';
    $pdf = make_grid_pdf("TAX INVOICE" . $cat_label, $pdf_info, $line_items, $comp);
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invoice-' . preg_replace('/[^A-Za-z0-9\-]/', '', $invoice_id) . '.pdf';
    file_put_contents($tmp, $pdf);

    $subject = 'Your Invoice from ILitMySport - ' . $invoice_id;
    
    $logo_html = '';
    if (!empty($comp['logo_path'])) {
        $logo_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/" . $comp['logo_path'];
        $logo_html = '<img src="' . htmlspecialchars($logo_url) . '" style="max-height: 70px; max-width: 150px; margin-right: 15px; float: left;">';
    }

    $items_html = '';
    $idx = 1;
    foreach ($line_items as $item) {
        $items_html .= '
        <tr style="font-size: 11px;">
            <td style="padding: 10px; border-right: 1px solid #000; text-align: center;">' . $idx++ . '</td>
            <td style="padding: 10px; border-right: 1px solid #000;"><strong>' . htmlspecialchars($item['description']) . '</strong></td>
            <td style="padding: 10px; border-right: 1px solid #000; text-align: center;">' . $hsn . '</td>
            <td style="padding: 10px; border-right: 1px solid #000; text-align: center;">1</td>
            <td style="padding: 10px; border-right: 1px solid #000; text-align: right;">' . number_format($item['amount'], 2) . '</td>
            <td style="padding: 10px; border-right: 1px solid #000; text-align: center;">Nos</td>
            <td style="padding: 10px; text-align: right; font-weight: bold;">' . number_format($item['amount'], 2) . '</td>
        </tr>';
    }
    
    $body = '
    <div style="font-family: Arial, sans-serif; color: #000; max-width: 800px; margin: 0 auto; border: 1px solid #000; background: #fff;">
        <div style="text-align: center; font-weight: bold; border-bottom: 1px solid #000; padding: 10px 0; background-color: #f8f9fa; font-size: 16px;">
            TAX INVOICE ' . $cat_label . '
        </div>
        <table style="width: 100%; border-collapse: collapse; border-bottom: 1px solid #000;">
            <tr>
                <td style="width: 50%; padding: 15px; border-right: 1px solid #000; vertical-align: top;">
                    ' . $logo_html . '
                    <div style="overflow: hidden;">
                        <h2 style="margin: 0; font-size: 18px;">' . htmlspecialchars($comp['name']) . '</h2>
                        <p style="margin: 3px 0; font-size: 12px; font-weight: bold;">' . htmlspecialchars($comp['subtitle'] ?? '') . '</p>
                        <p style="margin: 3px 0; font-size: 11px;">' . htmlspecialchars($comp['address'] ?? '') . '</p>
                        <p style="margin: 3px 0; font-size: 11px;">Email: ' . htmlspecialchars($comp['email'] ?? '') . '</p>
                        <p style="margin: 3px 0; font-size: 11px;">Phone: ' . htmlspecialchars($comp['phone'] ?? '') . '</p>
                        <p style="margin: 10px 0 0; font-weight: bold; font-size: 11px;">GSTIN: ' . htmlspecialchars($comp['gstin']) . '</p>
                    </div>
                </td>
                <td style="width: 50%; vertical-align: top;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="padding: 10px; border-right: 1px solid #000; border-bottom: 1px solid #000; width: 50%;"><span style="font-size: 10px; font-weight: bold; color: #666;">Invoice No.</span><br><strong>' . htmlspecialchars($invoice_id) . '</strong></td>
                            <td style="padding: 10px; border-bottom: 1px solid #000; width: 50%;"><span style="font-size: 10px; font-weight: bold; color: #666;">Dated</span><br><strong>' . date("d-M-Y") . '</strong></td>
                        </tr>
                        <tr>
                            <td style="padding: 10px; border-right: 1px solid #000;"><span style="font-size: 10px; font-weight: bold; color: #666;">Mode</span><br>' . htmlspecialchars($mode) . '</td>
                            <td style="padding: 10px;"><span style="font-size: 10px; font-weight: bold; color: #666;">Reference</span><br>N/A</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
        <div style="padding: 15px; border-bottom: 1px solid #000;">
            <span style="font-size: 11px; font-weight: bold; color: #666;">Billed to:</span>
            <div style="font-size: 15px; font-weight: bold; margin-top: 5px;">' . htmlspecialchars($name) . '</div>
            <div style="font-size: 12px; margin-top: 3px;">' . htmlspecialchars($addr) . '</div>
        </div>
        <table style="width: 100%; border-collapse: collapse; border-bottom: 1px solid #000;">
            <thead style="background: #f8f9fa;">
                <tr style="font-size: 11px; font-weight: bold; border-bottom: 1px solid #000;">
                    <th style="padding: 10px; border-right: 1px solid #000;">Sl No.</th>
                    <th style="padding: 10px; border-right: 1px solid #000; text-align: left; width: 40%;">Description of Services</th>
                    <th style="padding: 10px; border-right: 1px solid #000;">HSN/SAC</th>
                    <th style="padding: 10px; border-right: 1px solid #000;">Qty</th>
                    <th style="padding: 10px; border-right: 1px solid #000; text-align: right;">Rate</th>
                    <th style="padding: 10px; border-right: 1px solid #000;">per</th>
                    <th style="padding: 10px; text-align: right;">Amount</th>
                </tr>
            </thead>
            <tbody>
                ' . $items_html . '
                <tr style="height: 100px;">
                    <td style="border-right: 1px solid #000;"></td><td style="border-right: 1px solid #000;"></td><td style="border-right: 1px solid #000;"></td><td style="border-right: 1px solid #000;"></td><td style="border-right: 1px solid #000;"></td><td style="border-right: 1px solid #000;"></td><td></td>
                </tr>
                <tr style="font-weight: bold; font-size: 14px; border-top: 1px solid #000;">
                    <td colspan="6" style="padding: 10px; border-right: 1px solid #000; text-align: right;">Total</td>
                    <td style="padding: 10px; text-align: right;">Rs. ' . number_format($amount, 2) . '</td>
                </tr>
            </tbody>
        </table>
        <div style="padding: 15px; border-bottom: 1px solid #000;">
            <span style="font-size: 11px; font-weight: bold; color: #666;">Amount Chargeable (in words):</span>
            <div style="font-size: 13px; font-weight: bold; text-transform: uppercase;">' . number_to_words_rupees($amount) . '</div>
        </div>
        <table style="width: 100%; border-collapse: collapse; border-bottom: 1px solid #000; font-size: 10px;">
            <tr style="background: #f8f9fa; font-weight: bold; border-bottom: 1px solid #000;">
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">HSN/SAC</td>
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">Taxable Value</td>
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">GST Rate</td>
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">Total Tax Amount</td>
            </tr>
            <tr>
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">' . $hsn . '</td>
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">' . number_format($amount, 2) . '</td>
                <td style="padding: 8px; border-right: 1px solid #000; text-align: center;">' . number_format($gst_rate_val, 0) . '%</td>
                <td style="padding: 8px; text-align: center; font-weight: bold;">' . number_format($cgst_val + $sgst_val, 2) . '</td>
            </tr>
        </table>
        <div style="padding: 15px; border-bottom: 1px solid #000;">
            <span style="font-size: 11px; font-weight: bold; color: #666;">Tax Amount (in words):</span>
            <div style="font-size: 11px; font-weight: bold;">' . number_to_words_rupees($cgst_val + $sgst_val) . '</div>
        </div>
        <div style="padding: 15px; border-bottom: 1px solid #000; text-align: right; font-size: 16px; font-weight: bold;">
            Grand Total: Rs. ' . number_format($amount + $cgst_val + $sgst_val, 2) . '
        </div>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 50%; padding: 15px; border-right: 1px solid #000; vertical-align: top;">
                    <p style="font-size: 11px; font-weight: bold; text-decoration: underline; margin-bottom: 5px; margin-top: 0;">Declaration</p>
                    <p style="font-size: 10px; color: #555; margin: 0;">We declare that this invoice shows the actual price of the services described and that all particulars are true and correct.</p>
                </td>
                <td style="width: 50%; padding: 15px; vertical-align: top;">
                    <p style="font-size: 11px; font-weight: bold; text-decoration: underline; margin-bottom: 5px; margin-top: 0;">Bank Details</p>
                    <div style="font-size: 11px;">
                        A/c Holder: <strong>' . htmlspecialchars($comp['bank_holder']) . '</strong><br>
                        Bank: <strong>' . htmlspecialchars($comp['bank_name']) . '</strong><br>
                        A/c No: <strong>' . htmlspecialchars($comp['bank_acc']) . '</strong><br>
                        IFSC: <strong>' . htmlspecialchars($comp['bank_ifsc']) . '</strong>
                    </div>
                </td>
            </tr>
        </table>
        <div style="padding: 20px; text-align: right;">
            <p style="font-size: 12px; font-weight: bold; margin-bottom: 40px; margin-top: 0;">for ' . htmlspecialchars($comp['name']) . '</p>
            <p style="font-size: 12px; font-weight: bold; margin-bottom: 0;">Authorised Signatory</p>
        </div>
    </div>';

    $sent = send_ilitmysport_mail($to, $subject, $body, 'info', ['attachment_path' => $tmp]);
    if (is_file($tmp)) @unlink($tmp);
    if (!$sent) throw new Exception('Could not send email. Please retry.');

    $now = date('Y-m-d H:i:s');
    if ($invoice_id_param !== '') {
        $us = $conn->prepare("UPDATE payment_history SET is_mail_sent = 1, mailed_at = ? WHERE invoice_id = ?");
        if ($us) {
            $us->bind_param("ss", $now, $invoice_id_param);
            $us->execute();
            $us->close();
        }
    } else {
        $us = $conn->prepare("UPDATE payment_history SET is_mail_sent = 1, mailed_at = ? WHERE registration_id = ?");
        if ($us) {
            $us->bind_param("si", $now, $registration_id);
            $us->execute();
            $us->close();
        }
    }
    $us_legacy = $conn->prepare("UPDATE completed_bill_invoice_status SET is_mail_sent = 1, mailed_at = ? WHERE registration_id = ?");
    if ($us_legacy) {
        $us_legacy->bind_param("si", $now, $registration_id);
        $us_legacy->execute();
        $us_legacy->close();
    }
    $conn->close();
    echo json_encode(['ok' => true, 'message' => 'Invoice mail sent successfully.']);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) $conn->close();
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}

