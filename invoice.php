<?php
/**
 * Tax Invoice – single script output.
 * Input: GET or POST (or keys from a DB row). Output: full HTML invoice, print-ready.
 */
header('Content-Type: text/html; charset=utf-8');

$config = is_file(__DIR__ . '/invoice_config.php') ? include __DIR__ . '/invoice_config.php' : [];
$config = is_array($config) ? $config : [];
require_once __DIR__ . '/includes/invoice_number_to_words.php';

// Input from request (or from DB row when keys match)
$invoice_no         = trim((string)($_REQUEST['invoice_no'] ?? ''));
$invoice_date       = trim((string)($_REQUEST['invoice_date'] ?? date('Y-m-d')));
$patient_name       = trim((string)($_REQUEST['patient_name'] ?? ''));
$patient_address    = trim((string)($_REQUEST['patient_address'] ?? ''));
$patient_city       = trim((string)($_REQUEST['patient_city'] ?? ''));
$amount             = isset($_REQUEST['amount']) ? (float)$_REQUEST['amount'] : 0;
$description        = trim((string)($_REQUEST['description'] ?? 'Physiotherapy / Strength & Conditioning Sessions'));
$hsn_sac            = trim((string)($_REQUEST['hsn_sac'] ?? '9993'));
$cgst_rate          = isset($_REQUEST['cgst_rate']) ? (float)$_REQUEST['cgst_rate'] : 5;
$sgst_rate          = isset($_REQUEST['sgst_rate']) ? (float)$_REQUEST['sgst_rate'] : 5;
$payment_mode       = trim((string)($_REQUEST['payment_mode'] ?? 'Auto-Paid'));
$utr                = trim((string)($_REQUEST['utr'] ?? ''));
$company_bank_details = trim((string)($_REQUEST['company_bank_details'] ?? ($config['default_bank_details'] ?? '')));
$patient_type       = strtoupper(trim((string)($_REQUEST['patient_type'] ?? '')));
$patient_id         = trim((string)($_REQUEST['patient_id'] ?? '')); // optional, e.g. CSS20264NA9UU0

$is_referral = ($patient_type === 'REFERRAL');

if ($is_referral) {
    $taxable = 0;
    $cgst_amt = 0;
    $sgst_amt = 0;
    $grand_total = 0;
    $amount_in_words = 'N/A';
    $tax_in_words = 'N/A';
} else {
    $taxable = round($amount, 2);
    $cgst_amt = round($amount * ($cgst_rate / 100), 2);
    $sgst_amt = round($amount * ($sgst_rate / 100), 2);
    $grand_total = round($taxable + $cgst_amt + $sgst_amt, 2);
    $amount_in_words = invoice_number_to_words($grand_total);
    $tax_in_words = invoice_number_to_words($cgst_amt + $sgst_amt);
}

// Payment mode display: if UPI/Online and UTR provided, append (...last5)
$payment_display = $payment_mode;
if ($utr !== '' && preg_match('/^(UPI|Online|ONLINE)$/i', $payment_mode)) {
    $last5 = strlen($utr) >= 5 ? substr($utr, -5) : $utr;
    $payment_display = $payment_mode . ' (...' . $last5 . ')';
}

// Escape all output
function inv_esc($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
$company_title   = inv_esc($config['company_title'] ?? 'CENTRE FOR SPORTS SCIENCE');
$company_subtitle= inv_esc($config['company_subtitle'] ?? 'Sports Business Solutions Pvt. Ltd.');
$address         = inv_esc($config['address'] ?? 'Sri Kanteerava Outdoor Stadium, Bangalore');
$phone           = inv_esc($config['phone'] ?? '+91 97311 28396');
$gst_no          = inv_esc($config['gst_no'] ?? '');
$logo_url        = trim((string)($config['logo_url'] ?? ''));
$declaration     = inv_esc($config['declaration'] ?? 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.');
$footer_for      = inv_esc($config['footer_for'] ?? 'CENTRE FOR SPORTS SCIENCE');
$footer_signatory= inv_esc($config['footer_signatory'] ?? 'Authorised Signatory');

$invoice_no      = inv_esc($invoice_no);
$invoice_date    = inv_esc($invoice_date);
$patient_name    = inv_esc($patient_name);
$patient_address = inv_esc($patient_address);
$patient_city    = inv_esc($patient_city);
$description     = inv_esc($description);
$hsn_sac         = inv_esc($hsn_sac);
$payment_display = inv_esc($payment_display);
$company_bank_details = inv_esc($company_bank_details);
$patient_id      = inv_esc($patient_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Tax Invoice <?php echo $invoice_no; ?></title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; font-size: 12px; line-height: 1.4; color: #111; margin: 0; padding: 12px; background: #fff; }
        .invoice-wrap { max-width: 210mm; margin: 0 auto; }
        .no-print { margin-top: 16px; }
        @media print {
            body { padding: 0; background: #fff; }
            .no-print { display: none !important; }
        }
        h1 { text-align: center; font-size: 18px; margin: 0 0 12px 0; }
        .header-row { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; gap: 16px; }
        .company-block { flex: 1; }
        .company-block .title { font-weight: bold; font-size: 14px; margin: 0 0 4px 0; }
        .company-block .subtitle { margin: 0 0 2px 0; }
        .company-block .line { margin: 0 0 2px 0; }
        .invoice-meta { text-align: right; }
        .invoice-meta table { border-collapse: collapse; }
        .invoice-meta td { padding: 2px 0 2px 8px; vertical-align: top; }
        .invoice-meta .label { font-weight: bold; white-space: nowrap; }
        .billed-to { border: 1px solid #000; padding: 8px; margin-bottom: 12px; }
        .billed-to .heading { font-weight: bold; margin-bottom: 4px; }
        table.invoice-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.invoice-table th, table.invoice-table td { border: 1px solid #000; padding: 6px 8px; text-align: left; }
        table.invoice-table th { font-weight: bold; background: #f5f5f5; }
        table.invoice-table .num { text-align: right; }
        table.invoice-table .total-row { font-weight: bold; }
        .words { margin-bottom: 8px; }
        .words strong { text-transform: uppercase; }
        .bank-block { margin-top: 12px; white-space: pre-line; }
        .bank-block .heading { font-weight: bold; margin-bottom: 4px; }
        .declaration { margin-top: 12px; }
        .declaration .heading { font-weight: bold; margin-bottom: 4px; }
        .computer-gen { margin-top: 8px; font-size: 11px; }
        .footer-sig { margin-top: 16px; text-align: right; }
        .logo { max-height: 48px; max-width: 160px; margin-bottom: 4px; }
    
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
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <div class="invoice-wrap">
        <h1>TAX INVOICE</h1>

        <div class="header-row">
            <div class="company-block">
                <?php if ($logo_url !== ''): ?>
                <img src="<?php echo inv_esc($logo_url); ?>" alt="" class="logo">
                <?php endif; ?>
                <div class="title"><?php echo $company_title; ?></div>
                <div class="subtitle"><?php echo $company_subtitle; ?></div>
                <div class="line"><?php echo $address; ?></div>
                <div class="line">Phone: <?php echo $phone; ?></div>
                <?php if ($gst_no !== ''): ?>
                <div class="line">GST No.: <?php echo $gst_no; ?></div>
                <?php endif; ?>
            </div>
            <div class="invoice-meta">
                <table>
                    <tr><td class="label">Invoice No.</td><td><?php echo $invoice_no; ?></td></tr>
                    <tr><td class="label">Dated</td><td><?php echo $invoice_date; ?></td></tr>
                    <tr><td class="label">Delivery Note</td><td></td></tr>
                    <tr><td class="label">Mode/Terms of Payment</td><td><?php echo $payment_display; ?></td></tr>
                    <tr><td class="label">Reference No.</td><td><?php echo $invoice_no; ?></td></tr>
                    <tr><td class="label">Other References</td><td></td></tr>
                </table>
            </div>
        </div>

        <div class="billed-to">
            <div class="heading">Billed to</div>
            <div><?php echo $patient_name; ?></div>
            <?php if ($patient_id !== ''): ?>
            <div>Patient ID: <?php echo $patient_id; ?></div>
            <?php endif; ?>
            <?php if ($patient_address !== ''): ?>
            <div><?php echo $patient_address; ?></div>
            <?php endif; ?>
            <?php if ($patient_city !== ''): ?>
            <div><?php echo $patient_city; ?></div>
            <?php endif; ?>
        </div>

        <table class="invoice-table">
            <thead>
                <tr>
                    <th>Sl No.</th>
                    <th>Description of Services</th>
                    <th>HSN/SAC</th>
                    <th class="num">Quantity</th>
                    <th class="num">Rate</th>
                    <th>per</th>
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>1</td>
                    <td><?php echo $description; ?></td>
                    <td><?php echo $hsn_sac; ?></td>
                    <td class="num">1</td>
                    <td class="num"><?php echo number_format($taxable, 2); ?></td>
                    <td>Session</td>
                    <td class="num"><?php echo number_format($taxable, 2); ?></td>
                </tr>
                <tr>
                    <td colspan="2">CGST @ <?php echo number_format($cgst_rate, 0); ?>%</td>
                    <td colspan="3"><?php echo number_format($cgst_rate, 0); ?>%</td>
                    <td class="num"><?php echo number_format($cgst_amt, 2); ?></td>
                </tr>
                <tr>
                    <td colspan="2">SGST @ <?php echo number_format($sgst_rate, 0); ?>%</td>
                    <td colspan="3"><?php echo number_format($sgst_rate, 0); ?>%</td>
                    <td class="num"><?php echo number_format($sgst_amt, 2); ?></td>
                </tr>
                <tr class="total-row">
                    <td colspan="6" class="num">Total</td>
                    <td class="num">₹<?php echo number_format($grand_total, 2); ?></td>
                </tr>
            </tbody>
        </table>

        <div class="words">Amount Chargeable (in words): <strong><?php echo $amount_in_words; ?></strong></div>

        <table class="invoice-table">
            <thead>
                <tr>
                    <th>HSN/SAC</th>
                    <th class="num">Taxable Value</th>
                    <th>CGST Rate</th>
                    <th class="num">CGST Amount</th>
                    <th>SGST Rate</th>
                    <th class="num">SGST Amount</th>
                    <th class="num">Total Tax Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?php echo $hsn_sac; ?></td>
                    <td class="num">₹<?php echo number_format($taxable, 2); ?></td>
                    <td><?php echo number_format($cgst_rate, 0); ?>%</td>
                    <td class="num">₹<?php echo number_format($cgst_amt, 2); ?></td>
                    <td><?php echo number_format($sgst_rate, 0); ?>%</td>
                    <td class="num">₹<?php echo number_format($sgst_amt, 2); ?></td>
                    <td class="num">₹<?php echo number_format($cgst_amt + $sgst_amt, 2); ?></td>
                </tr>
                <tr class="total-row">
                    <td colspan="2">Total</td>
                    <td class="num">₹<?php echo number_format($taxable, 2); ?></td>
                    <td></td>
                    <td class="num">₹<?php echo number_format($cgst_amt, 2); ?></td>
                    <td></td>
                    <td class="num">₹<?php echo number_format($sgst_amt, 2); ?></td>
                    <td class="num">₹<?php echo number_format($cgst_amt + $sgst_amt, 2); ?></td>
                </tr>
            </tbody>
        </table>

        <div class="words">Tax Amount (In words): <strong><?php echo $tax_in_words; ?></strong></div>

        <div class="declaration">
            <div class="heading">Declaration</div>
            <div><?php echo $declaration; ?></div>
        </div>
        <div class="computer-gen">This is a Computer Generated Invoice.</div>

        <?php if ($company_bank_details !== ''): ?>
        <div class="bank-block">
            <div class="heading">Company's Bank Details</div>
            <div><?php echo $company_bank_details; ?></div>
        </div>
        <?php endif; ?>

        <div class="footer-sig">
            for <?php echo $footer_for; ?><br>
            <?php echo $footer_signatory; ?>
        </div>

        <div class="no-print">
            <button type="button" onclick="window.print();">Print / Save as PDF</button>
        </div>
    </div>
</body>
</html>

